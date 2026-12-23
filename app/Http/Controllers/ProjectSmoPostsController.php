<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectSmoPost;
use App\Models\SmoContentType;
use App\Services\ProjectSmoCalendarService;
use App\Services\ProjectSmoWorkflowService;
use App\Models\SmoStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProjectSmoPostsController extends Controller
{
    public function index(Request $request, Project $project, ProjectSmoCalendarService $calendar)
    {
        $this->authorizeView($request, $project);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'platform_id' => ['nullable', 'integer', 'min:1'],
            'content_type_id' => ['nullable', 'integer', 'min:1'],
            'timeline_id' => ['nullable', 'integer', 'min:1'],
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from_date') ? ['after_or_equal:from_date'] : [])],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'workflow_status' => ['nullable','string','max:60'],
            'allocation_type' => ['nullable',Rule::in(['regular','additional'])],
            'billing_type' => ['nullable',Rule::in(['paid','unpaid'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        // A prepared_at value means content was saved. Empty calendar
        // placeholders are intentionally excluded, including inactive ones.
        $query = $calendar->posts($project)->whereNotNull('prepared_at');

        $configurations = $calendar->sources($project);
        $platforms = $configurations->pluck('platform')->filter()->unique('id')->sortBy('name')->values();
        $configuredTypeIds = $configurations->pluck('smo_content_type_id')->unique()->values();
        $usedActualTypes = (clone $query)->whereNotNull('actual_content_type_id')->select('actual_content_type_id');

        $contentTypes = SmoContentType::query()
            ->where(fn ($q) => $q->whereIn('id', $configuredTypeIds)->orWhereIn('id', $usedActualTypes))
            ->orderBy('name')->get();

        $postContentTypes = SmoContentType::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $configuredTypeIds)->orWhereIn('id', $usedActualTypes))
            ->orderBy('name')->get();

        $timelines = $project->projectTimelines()->orderByDesc('start_date')->get();
        $activeTimeline = $calendar->activeTimeline($project);
        $period = $calendar->timelinePeriod($activeTimeline);
        $canWrite = $calendar->canWritePosts($request->user(), $project);
        $enabled = $calendar->enabled($project);

        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('title', 'like', '%'.$search.'%')
                ->orWhere('description', 'like', '%'.$search.'%'));
        }

        $query->when(!empty($filters['platform_id']), fn ($q) => $calendar->filterPlatform($q,(int)$filters['platform_id']))->when(!empty($filters['content_type_id']), fn ($q) => $q->where(function ($q) use ($filters) {
            $q->where('actual_content_type_id', $filters['content_type_id'])
                ->orWhere(fn ($legacy) => $legacy->whereNull('actual_content_type_id')
                    ->whereHas('configuration', fn ($c) => $c->where('smo_content_type_id', $filters['content_type_id'])));
        }))->when(!empty($filters['timeline_id']), fn ($q) => $q->where('project_timeline_id', $filters['timeline_id']))
            ->when(!empty($filters['from_date']), fn ($q) => $q->where('scheduled_date', '>=', $filters['from_date']))
            ->when(!empty($filters['to_date']), fn ($q) => $q->where('scheduled_date', '<=', $filters['to_date']))
            ->when(!empty($filters['status']), fn ($q) => $q->where('is_active', $filters['status'] === 'active'))
            ->when(!empty($filters['workflow_status']), fn ($q) => $q->whereHas('status',fn ($s) => $s->where('code',$filters['workflow_status'])))
            ->when(!empty($filters['allocation_type']),fn ($q) => $q->where('allocation_type',$filters['allocation_type']))
            ->when(!empty($filters['billing_type']),fn ($q) => $q->where('billing_type',$filters['billing_type']));

        $query->with(['configuration.platform', 'configuration.contentType', 'additionalRequirement.platform', 'additionalRequirement.contentType', 'status', 'timeline', 'allocatedContentType',
            'actualContentType', 'attachments', 'creator'])->orderByDesc('scheduled_date')->orderByDesc('id');

        $posts = $query->paginate(15, ['*'], 'page', (int) ($filters['page'] ?? 1));
        // If the last row on a later page was deleted, show the last remaining page.
        if ($posts->currentPage() > $posts->lastPage()) {
            $posts = $query->paginate(15, ['*'], 'page', $posts->lastPage());
        }

        $workflow = app(ProjectSmoWorkflowService::class);
        $canApprove = $workflow->canApprove($request->user(),$project);
        $canManage = $calendar->canManageConfiguration($request->user(),$project) && $enabled;
        $statuses = SmoStatus::query()->orderBy('sort_order')->orderBy('name')->get();

        return view('projects.partials.tabs.smo.posts', compact(
            'project', 'posts', 'platforms', 'contentTypes', 'postContentTypes', 'timelines',
            'filters', 'activeTimeline', 'period', 'canWrite', 'enabled','workflow','canApprove','canManage','statuses'
        ));
    }

    public function destroy(Request $request, Project $project, ProjectSmoPost $post, ProjectSmoCalendarService $calendar)
    {
        $this->authorizeView($request, $project);
        // Same authorization as calendar post editing; no need to grant assigned
        // posting users broad project.edit / project_smo.manage_configurations.
        abort_unless($calendar->canWritePosts($request->user(), $project), 403);

        DB::transaction(function () use ($request, $project, $post, $calendar) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            abort_unless($calendar->canWritePosts($request->user(), $project), 403);

            // Scope to project BEFORE modifying; never trust route binding alone.
            $post = $calendar->posts($project)->lockForUpdate()->findOrFail($post->id);
            $post->load(['configuration.platform','configuration.contentType','additionalRequirement.platform','additionalRequirement.contentType','status','actualContentType']);
            $configuration = $post->source();
            $workflow = app(ProjectSmoWorkflowService::class);
            $timeline = $calendar->activeTimeline($project);

            if (!$timeline || !$calendar->timelinePeriod($timeline)
                || (int) $post->project_timeline_id !== (int) $timeline->id
                || !$configuration || !$configuration->is_active || !$configuration->platform?->is_active
                || !$configuration->contentType?->is_active) {
                throw ValidationException::withMessages([
                    'post' => 'Only posts in an active timeline with an active configuration can be deleted. Historical posts are read-only.',
                ]);
            }

            if (!$post->prepared_at) {
                throw ValidationException::withMessages([
                    'post' => 'This post has already been removed or is only a planned allocation. Refresh the Posts tab.',
                ]);
            }

            if (!$workflow->mayDelete($post,true,(int)$timeline->id)) {
                throw ValidationException::withMessages(['post'=>'Only Planned, Content Created, Changes Requested or Rejected posts can be deleted. Change the status first if permitted.']);
            }
            $title = $post->title;
            $files = $post->attachments()->get(['id', 'disk', 'path']);
            $post->attachments()->delete();

            // Delete the prepared content, not the recurrence slot.
            // Preserve its original allocated date, configuration, timeline and type.
            $post->fill([
                'title' => null,
                'description' => null,
                'prepared_at' => null,
                'created_by' => null,
                'updated_by' => $request->user()->id,
                'actual_content_type_id' => $post->allocated_content_type_id ?? $configuration->smo_content_type_id,
                'scheduled_date' => $post->allocated_date->toDateString(),
                'is_active' => true,
            ])->save();
            $workflow->setStatus($project,$post,'planned','delete_content','Saved content removed; allocation retained.',$request->user(),$title);

            DB::afterCommit(function () use ($files) {
                foreach ($files as $file) {
                    try {
                        if (!Storage::disk($file->disk)->delete($file->path)) {
                            report(new \RuntimeException('SMO attachment cleanup failed for attachment ID '.$file->id));
                        }
                    } catch (Throwable $exception) {
                        // The DB commit already succeeded. Record cleanup failures
                        // without falsely reporting that the post was not deleted.
                        report($exception);
                    }
                }
            });
        }, 1);

        return response()->json([
            'message' => 'Post deleted. Its original calendar allocation is available for new content.',
        ]);
    }

    private function authorizeView(Request $request, Project $project): void
    {
        abort_if($project->trashed(), 404);
        abort_unless($request->user()->can('view', $project)
            && $request->user()->can('project_smo.view'), 403);
    }
}
