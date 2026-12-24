<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectSmoPostRequest;
use App\Models\Project;
use App\Models\ProjectSmoPost;
use App\Models\ProjectSmoPostAttachment;
use App\Models\SmoContentType;
use App\Models\SmoPlatform;
use App\Services\ProjectSmoCalendarService;
use App\Services\ProjectSmoWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProjectSmoCalendarController extends Controller
{
    public function index(Request $request, Project $project, ProjectSmoCalendarService $calendar)
    {
        $this->authorizeView($request, $project);

        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'platform_id' => ['nullable', 'integer', 'min:1'],
            'content_type_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $month = $calendar->month($project, $filters['month'] ?? null);
        $weeks = $calendar->weeks($month);
        $first = $weeks[0][0];
        $last = $weeks[count($weeks) - 1][6];
        $configurations = $calendar->sources($project);
        $platforms = $configurations->pluck('platform')->filter()->unique('id')->sortBy('name')->values();
        $configuredTypeIds = $configurations->pluck('smo_content_type_id')->unique()->values();
        $usedActualTypes = $calendar->posts($project)->select('actual_content_type_id')->whereNotNull('actual_content_type_id');
        // Include inactive historical actual types so historical posts remain filterable.
        $contentTypes = SmoContentType::query()->where(function ($q) use ($configuredTypeIds, $usedActualTypes) {
            $q->whereIn('id', $configuredTypeIds)->orWhereIn('id', $usedActualTypes);
        })->orderBy('name')->get();
        $postContentTypes = SmoContentType::query()->where(function ($q) use ($configuredTypeIds, $usedActualTypes) {
            $q->where('is_active', true)->orWhereIn('id', $configuredTypeIds)->orWhereIn('id', $usedActualTypes);
        })->orderBy('name')->get();
        $activeTimeline = $calendar->activeTimeline($project);
        $period = $calendar->timelinePeriod($activeTimeline);
        $enabled = $calendar->enabled($project);
        $canWrite = $calendar->canWritePosts($request->user(), $project);
        $canSync = $calendar->canManageConfiguration($request->user(), $project);
        $workflow = app(ProjectSmoWorkflowService::class);
        $allocationPlatforms = SmoPlatform::query()->where('is_active',true)->orderBy('name')->get();
        $allocationTypes = SmoContentType::query()->where('is_active',true)->orderBy('name')->get();

        $posts = $calendar->posts($project)
            ->whereBetween('scheduled_date', [$first->toDateString(), $last->toDateString()])
            ->when(!empty($filters['platform_id']), fn ($q) => $calendar->filterPlatform($q, (int)$filters['platform_id']))
            ->when(!empty($filters['content_type_id']), fn ($q) => $q->where(function ($q) use ($filters) {
                $q->where('actual_content_type_id', $filters['content_type_id'])
                    ->orWhere(fn ($legacy) => $legacy->whereNull('actual_content_type_id')
                        ->whereHas('configuration', fn ($c) => $c->where('smo_content_type_id', $filters['content_type_id'])));
            }))
            ->with(['configuration.platform', 'configuration.contentType', 'additionalRequirement.platform', 'additionalRequirement.contentType', 'status', 'timeline', 'allocatedContentType', 'actualContentType', 'attachments'])
            ->orderBy('scheduled_date')->orderBy('project_smo_content_configuration_id')->get();

        $days = $posts->groupBy(fn (ProjectSmoPost $post) => $post->scheduled_date->toDateString());
        $monthlyPosts = $posts->filter(fn (ProjectSmoPost $post) => $post->scheduled_date->format('Y-m') === $month->format('Y-m'));
        $today = $calendar->today();

        return view('projects.partials.tabs.smo.calendar', compact(
            'project', 'month', 'weeks', 'platforms', 'contentTypes', 'postContentTypes', 'filters', 'period', 'activeTimeline',
            'enabled', 'canWrite', 'canSync', 'days', 'monthlyPosts', 'today', 'configurations', 'workflow', 'allocationPlatforms', 'allocationTypes'
        ));
    }

    public function sync(Request $request, Project $project, ProjectSmoCalendarService $calendar)
    {
        $this->authorizeView($request, $project);
        abort_unless($calendar->canManageConfiguration($request->user(), $project), 403);

        $count = DB::transaction(function () use ($project, $calendar) {
            $lockedProject = Project::query()->lockForUpdate()->findOrFail($project->id);
            return $calendar->syncProject($lockedProject);
        });

        return response()->json(['message' => $count
            ? "$count new posting allocations created successfully."
            : 'Calendar synchronized. Existing posts were preserved.']);
    }

    public function update(ProjectSmoPostRequest $request, Project $project, ProjectSmoPost $post, ProjectSmoCalendarService $calendar)
    {
        $data = $request->validated();
        $newFiles = [];
        $removedFiles = [];

        try {
            DB::transaction(function () use ($request, $project, $post, $calendar, $data, &$newFiles, &$removedFiles) {
                $project = Project::query()->lockForUpdate()->findOrFail($project->id);
                abort_unless($calendar->canWritePosts($request->user(), $project), 403);
                $post = $calendar->posts($project)->lockForUpdate()->findOrFail($post->id);
                $post->load(['configuration.platform','configuration.contentType','additionalRequirement.platform','additionalRequirement.contentType','status']);
                $configuration = $post->source();
                $workflow = app(ProjectSmoWorkflowService::class);
                $workflow->ensureVersion($post,(int)$data['workflow_version']);

                if (!$configuration || !$configuration->is_active || !$configuration->platform?->is_active || !$configuration->contentType?->is_active) {
                    throw ValidationException::withMessages(['title' => 'This posting allocation belongs to an inactive configuration or master.']);
                }

                $timeline = $calendar->activeTimeline($project);
                $period = $calendar->timelinePeriod($timeline);
                if (!$timeline || (int) $post->project_timeline_id !== (int) $timeline->id || !$period) {
                    throw ValidationException::withMessages(['scheduled_date' => 'Only posts belonging to the current active timeline can be edited. Earlier or unassigned allocations are read-only.']);
                }
                if (!$workflow->mayEdit($post,true,(int)$timeline->id)) {
                    throw ValidationException::withMessages(['post'=>'Published and cancelled posts are read-only.']);
                }
                if ($data['scheduled_date'] < $period[0]->toDateString() || $data['scheduled_date'] > $period[1]->toDateString()) {
                    throw ValidationException::withMessages(['scheduled_date' => 'The scheduled posting date must be within the active timeline period.']);
                }

                $actualType = SmoContentType::query()->find($data['actual_content_type_id']);
                $existingType = (int) ($post->actual_content_type_id ?? $configuration->smo_content_type_id);
                if (!$actualType || (!$actualType->is_active && (int) $actualType->id !== $existingType)) {
                    throw ValidationException::withMessages(['actual_content_type_id' => 'Select an active content type. An inactive existing type can only be retained.']);
                }

                $removeIds = $data['remove_attachment_ids'] ?? [];
                $removing = $post->attachments()->whereIn('id', $removeIds)->get();
                if ($removing->count() !== count($removeIds)) {
                    throw ValidationException::withMessages(['attachments' => 'One or more selected attachments could not be found. Refresh and try again.']);
                }

                $files = $request->file('attachments', []);
                if ($post->attachments()->count() - $removing->count() + count($files) > 20) {
                    throw ValidationException::withMessages(['attachments' => 'A post can contain a maximum of 20 attachments.']);
                }

                $post->fill([
                    'actual_content_type_id' => $actualType->id,
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'scheduled_date' => $data['scheduled_date'],
                    'is_active' => $data['is_active'],
                    'prepared_at' => $post->prepared_at ?? now(),
                    'created_by' => $post->created_by ?? $request->user()->id,
                    'updated_by' => $request->user()->id,
                ]);
                $post->save();
                $workflow->afterContentSave($project,$post,false,$request->user());

                foreach ($files as $file) {
                    $path = $file->store('project-smo/'.$project->id.'/'.$post->id, 'local');
                    if (!$path) {
                        throw ValidationException::withMessages(['attachments' => 'Unable to store an attachment. Please try again.']);
                    }
                    $newFiles[] = $path;

                    $post->attachments()->create([
                        'disk' => 'local',
                        'path' => $path,
                        'original_name' => Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 240, ''),
                        'mime_type' => $file->getMimeType(),
                        'size' => $file->getSize(),
                    ]);
                }

                foreach ($removing as $attachment) {
                    $removedFiles[] = [$attachment->disk, $attachment->path];
                    $attachment->delete();
                }
            }, 1); // File writes must not be automatically replayed on transaction retry.
        } catch (Throwable $error) {
            foreach ($newFiles as $path) {
                try {
                    Storage::disk('local')->delete($path);
                } catch (Throwable $cleanupError) {
                    report($cleanupError);
                }
            }
            throw $error;
        }

        // Delete removed bytes only after the database transaction committed.
        foreach ($removedFiles as [$disk, $path]) {
            try {
                Storage::disk($disk)->delete($path);
            } catch (Throwable $cleanupError) {
                report($cleanupError);
            }
        }

        return response()->json([
            'message' => 'Post details saved successfully.',
            'month' => substr($data['scheduled_date'], 0, 7),
        ]);
    }

    public function attachment(Request $request, Project $project, ProjectSmoPost $post, ProjectSmoPostAttachment $attachment, ProjectSmoCalendarService $calendar)
    {
        $this->authorizeView($request, $project);
        abort_unless($calendar->posts($project)->whereKey($post->id)->exists(), 404);
        abort_unless((int) $attachment->project_smo_post_id === (int) $post->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404, 'The attachment is no longer available.');

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeView(Request $request, Project $project): void
    {
        abort_if($project->trashed(), 404);
        abort_unless($request->user()->can('project_smo.view') && $request->user()->can('view', $project), 403);
    }
}
