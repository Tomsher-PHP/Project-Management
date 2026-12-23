<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectSmoContentConfiguration;
use App\Models\ProjectSmoPost;
use App\Models\SmoStatus;
use App\Models\ProjectSmoAdditionalRequirement;
use App\Models\ProjectSmoRequirementHistory;
use App\Models\ProjectTimeline;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectSmoCalendarService
{
    public function __construct(private ProjectSmoScheduleService $schedule)
    {
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::today('Asia/Dubai');
    }

    public static function activeStatus(): string
    {
        $status = defined(ProjectTimeline::class.'::STATUS_ACTIVE')
            ? constant(ProjectTimeline::class.'::STATUS_ACTIVE')
            : 'active';

        return $status instanceof \BackedEnum ? (string) $status->value : (string) $status;
    }

    /** Use the timeline status, not today's date; the active timeline may be in the future. */
    public function activeTimeline(Project $project): ?ProjectTimeline
    {
        $timelines = $project->projectTimelines()
            ->where('status', self::activeStatus())
            ->limit(2)
            ->get();

        // Never arbitrarily pick one if the project contains multiple active timelines.
        return $timelines->count() === 1 ? $timelines->first() : null;
    }

    public function timelinePeriod(?ProjectTimeline $timeline): ?array
    {
        if (!$timeline || !$timeline->start_date || !$timeline->end_date) {
            return null;
        }

        $start = CarbonImmutable::parse(substr((string)$timeline->start_date,0,10), 'Asia/Dubai')->startOfDay();
        $end = CarbonImmutable::parse(substr((string)$timeline->end_date,0,10), 'Asia/Dubai')->startOfDay();

        return $start->lte($end) ? [$start, $end] : null;
    }

    public function period(Project $project): ?array
    {
        return $this->timelinePeriod($this->activeTimeline($project));
    }

    public function requireActiveTimeline(Project $project): array
    {
        $timeline = $this->activeTimeline($project);
        $period = $this->timelinePeriod($timeline);

        if (!$period) {
            throw ValidationException::withMessages([
                'configurations' => 'Activate exactly one project timeline with valid start and end dates before generating SMO posting allocations.',
            ]);
        }

        if ($period[0]->startOfMonth()->addMonthsNoOverflow(120)->lte($period[1]->startOfMonth())) {
            throw ValidationException::withMessages([
                'configurations' => 'The active timeline must not exceed 120 calendar months for automatic SMO allocation.',
            ]);
        }

        return [$timeline, $period[0], $period[1]];
    }

    public function requirePeriod(Project $project): array
    {
        [, $start, $end] = $this->requireActiveTimeline($project);
        return [$start, $end];
    }

    public function enabled(Project $project): bool
    {
        return $project->smoSetting()->where('is_enabled', true)->exists();
    }

    public function canManageConfiguration(User $user, Project $project): bool
    {
        return !$project->trashed()
            && $user->can('project_smo.view')
            && $user->can('project_smo.manage_configurations')
            && $user->can('project.edit')
            && $user->can('update', $project);
    }

    public function canWritePosts(User $user, Project $project): bool
    {
        if ($project->trashed() || !$user->can('view', $project) || !$user->can('project_smo.view')) {
            return false;
        }

        $setting = $project->smoSetting()->where('is_enabled', true)->first();

        return $setting && ($this->canManageConfiguration($user, $project)
            || $setting->postingUsers()->where('users.id', $user->id)->exists());
    }

    public function posts(Project $project): Builder
    {
        return ProjectSmoPost::query()->where(fn ($q) => $q
            ->whereHas('configuration', fn ($c) => $c->where('project_id', $project->id))
            ->orWhereHas('additionalRequirement', fn ($c) => $c->where('project_id', $project->id)));
    }

    public function sources(Project $project)
    {
        return $project->smoContentConfigurations()->with(['platform','contentType'])->get()->toBase()
            ->concat(ProjectSmoAdditionalRequirement::query()->where('project_id',$project->id)
                ->with(['platform','contentType'])->get());
    }

    public function filterPlatform(Builder $query, int $id): Builder
    {
        return $query->where(fn ($q) => $q->whereHas('configuration',fn ($c) => $c->where('smo_platform_id',$id))
            ->orWhereHas('additionalRequirement',fn ($c) => $c->where('smo_platform_id',$id)));
    }

    /** Full month rules produce allocation dates, truncated only at project boundaries. */
    public function allocationDates(ProjectSmoContentConfiguration $configuration, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $dates = [];

        for ($month = $start->startOfMonth(); $month->lte($end); $month = $month->addMonthNoOverflow()) {
            foreach ($this->schedule->datesForMonth($configuration, $month->year, $month->month) as $value) {
                $day = CarbonImmutable::parse($value, 'Asia/Dubai')->startOfDay();
                if ($day->betweenIncluded($start, $end)) {
                    $dates[] = $day->toDateString();
                }
            }
        }

        return array_values(array_unique($dates));
    }

    /**
     * All writers must hold the project row lock inside a transaction.
     * Initial generation in a new timeline includes its entire period.
     * Only blank, unmodified present/future slots of the ACTIVE timeline
     * may be removed or have their configured/actual type revised.
     */
    public function syncConfiguration(Project $project, ProjectSmoContentConfiguration $configuration): int
    {
        abort_unless((int) $configuration->project_id === (int) $project->id, 404);

        if ($configuration->is_active) {
            [$timeline, $start, $end] = $this->requireActiveTimeline($project);
            $desired = array_fill_keys($this->allocationDates($configuration, $start, $end), true);
        } else {
            $timeline = $this->activeTimeline($project);
            if (!$timeline) return 0;
            $desired = [];
        }

        // The existing unique key remains configuration + original allocated date.
        // An overlapping timeline therefore cannot duplicate or overwrite a prior post.
        $existing = $configuration->posts()->get([
            'id', 'project_timeline_id', 'allocated_content_type_id', 'actual_content_type_id', 'smo_status_id',
            'allocated_date', 'scheduled_date', 'prepared_at', 'title', 'description', 'is_active',
        ])->keyBy(fn (ProjectSmoPost $post) => $post->allocated_date->toDateString());

        $timelineId = (int) $timeline->id;
        $today = $this->today()->toDateString();
        $withinTimeline = $existing->filter(fn (ProjectSmoPost $post) => (int) $post->project_timeline_id === $timelineId);
        $firstGeneration = $withinTimeline->isEmpty();
        $plannedStatusId = SmoStatus::idFor('planned');
        $isFutureBlank = static fn (ProjectSmoPost $post, $date) => $date >= $today
            && $post->allocated_date->equalTo($post->scheduled_date)
            && $post->prepared_at === null && $post->title === null && $post->description === null
            && $post->is_active && (int) $post->smo_status_id === $plannedStatusId
            && (int) $post->allocated_content_type_id === (int) $post->actual_content_type_id;

        $obsoleteIds = $withinTimeline
            ->filter(fn (ProjectSmoPost $post, $date) => !isset($desired[$date]) && $isFutureBlank($post, $date))
            ->pluck('id');

        if ($obsoleteIds->isNotEmpty()) {
            $configuration->posts()->whereIn('id', $obsoleteIds)->whereDoesntHave('attachments')->delete();
        }

        // A configuration type change affects only open future placeholders;
        // prepared posts and original types in previous timelines stay untouched.
        $typeId = (int) $configuration->smo_content_type_id;
        $changeTypeIds = $withinTimeline->filter(fn (ProjectSmoPost $post, $date) =>
            isset($desired[$date]) && $isFutureBlank($post, $date)
            && (int) $post->allocated_content_type_id !== $typeId
        )->pluck('id');

        if ($changeTypeIds->isNotEmpty()) {
            $configuration->posts()->whereIn('id', $changeTypeIds)->whereDoesntHave('attachments')->update([
                'allocated_content_type_id' => $typeId,
                'actual_content_type_id' => $typeId,
                'workflow_version' => DB::raw('workflow_version + 1'),
            ]);
        }

        $rows = [];
        $now = now();
        foreach (array_keys($desired) as $date) {
            if ($existing->has($date) || (!$firstGeneration && $date < $today)) {
                continue;
            }

            $rows[] = [
                'project_smo_content_configuration_id' => $configuration->id,
                'smo_status_id' => $plannedStatusId,
                'project_timeline_id' => $timelineId,
                'allocated_content_type_id' => $typeId,
                'actual_content_type_id' => $typeId,
                'allocated_date' => $date,
                'scheduled_date' => $date,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            ProjectSmoPost::query()->insert($chunk);
        }

        return count($rows);
    }

    public function syncProject(Project $project): int
    {
        if (!$this->enabled($project)) {
            throw ValidationException::withMessages(['configurations' => 'Enable SMO Management in Settings first.']);
        }

        [$timeline,$start,$end] = $this->requireActiveTimeline($project);
        $count = 0;
        foreach ($project->smoContentConfigurations()->with(['platform', 'contentType'])->get() as $configuration) {
            if ($configuration->is_active && (!$configuration->platform?->is_active || !$configuration->contentType?->is_active)) {
                continue;
            }
            $count += $this->syncConfiguration($project, $configuration);
        }

        $count += app(ProjectSmoAdditionalRequirementService::class)->syncActiveRequirements($project);
        $after = ['timeline_name'=>$timeline->name,'start_date'=>$start->toDateString(),'end_date'=>$end->toDateString()];
        $before = ProjectSmoRequirementHistory::query()->where('project_id',$project->id)
            ->where('subject_type','timeline')->where('subject_id',$timeline->id)
            ->where('action','timeline_period_synced')->latest('id')->first()?->after_values;
        if ($before !== $after) {
            app(ProjectSmoHistoryService::class)->requirement($project,(int)$timeline->id,'timeline',$timeline->id,
                'timeline_period_synced',$before,$after,'Active timeline period captured during synchronization.',null);
        }
        return $count;
    }

    /** Safe entry point after timeline activation/date changes; no-op for projects without SMO. */
    public function syncActiveTimelineForProject(int $projectId): int
    {
        return DB::transaction(function () use ($projectId) {
            $project = Project::query()->lockForUpdate()->find($projectId);
            if (!$project || $project->trashed() || !$this->enabled($project)
                || !$this->period($project)) {
                return 0;
            }

            return $this->syncProject($project);
        });
    }

    public function month(Project $project, ?string $value): CarbonImmutable
    {
        if ($value) {
            return CarbonImmutable::createFromFormat('!Y-m', $value, 'Asia/Dubai')->startOfMonth();
        }

        $today = $this->today();
        if ($period = $this->period($project)) {
            if ($today->lt($period[0])) return $period[0]->startOfMonth();
            if ($today->gt($period[1])) return $period[1]->startOfMonth();
        }

        return $today->startOfMonth();
    }

    /** @return array<int, array<int, CarbonImmutable>> */
    public function weeks(CarbonImmutable $month): array
    {
        $start = $month->startOfMonth()->startOfWeek(\Carbon\CarbonInterface::MONDAY);
        $end = $month->endOfMonth()->endOfWeek(\Carbon\CarbonInterface::SUNDAY)->startOfDay();
        $days = [];

        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $days[] = $day;
        }

        return array_chunk($days, 7);
    }
}
