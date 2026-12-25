<?php

namespace App\Services;

use App\Models\AgileMilestoneStatus;
use App\Models\AgileSprintStatus;
use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectNote;
use App\Models\ProjectNotificationDefault;
use App\Models\ProjectNotificationPreference;
use App\Models\ProjectSprint;
use App\Models\ProjectStage;
use App\Models\ProjectStageHistory;
use App\Models\ProjectStatus;
use App\Models\ProjectStatusHistory;
use App\Models\ProjectTimeline;
use App\Models\Task;
use App\Models\TaskAssignmentLog;
use App\Models\TaskStatus;
use App\Models\TaskStatusHistory;
use App\Models\TaskTimeLog;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\CustomerPortal\ProjectNotificationService as CustomerProjectNotificationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Activitylog\Models\Activity;
use InvalidArgumentException;

class ProjectServices
{
    protected string $filesystemDisk;

    private const BACKLOG_MILESTONE_NAME = 'Unplanned Work';
    private const BACKLOG_SPRINT_NAME = 'Backlog';
    private const BACKLOG_MILESTONE_DESCRIPTION = 'Contains unplanned tasks waiting to be organized into the proper work area.';
    private const BACKLOG_SPRINT_DESCRIPTION = 'Contains pending tasks waiting to be scheduled into an active sprint.';
    private const PROJECT_TIMELINE_FIELDS = [
        'start_date' => 'Start Date',
        'end_date' => 'End Date',
        'customer_end_date' => 'Customer End Date',
        'estimated_time_seconds' => 'Estimated Time',
        'customer_estimate_seconds' => 'Customer Estimate Time',
    ];

    protected AttachmentService $attachmentService;
    protected NotificationService $notificationService;

    public function __construct(AttachmentService $attachmentService, NotificationService $notificationService)
    {
        $this->attachmentService = $attachmentService;
        $this->notificationService = $notificationService;
        $this->filesystemDisk = env('FILESYSTEM_DISK', 'public');
    }

    public function create(array $data, ?User $actor = null)
    {
        $maxAttempts = 5;
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                $project = DB::transaction(function () use ($data, $actor) {
                    $actor = $actor ?? auth()->user();
                    $actorId = $actor?->id;

                    $data['project_flow'] = $data['project_flow'] ?? 'agile';
                    $data['priority'] = $data['priority'] ?? 'medium';

                    $startDate = $data['start_date'] ?? now(config('constants.timezone'))->toDateString();

                    if (empty($data['end_date'])) {
                        $data['end_date'] = Carbon::parse($startDate)->addDays(30)->toDateString();
                    }

                    // Convert minutes -> seconds if provided as minutes
                    if (! array_key_exists('estimated_time_seconds', $data) && array_key_exists('estimated_time_minutes', $data)) {
                        $data['estimated_time_seconds'] = $data['estimated_time_minutes'] !== null
                            ? (int) $data['estimated_time_minutes'] * 60
                            : null;
                    }
                    if (! array_key_exists('customer_estimate_seconds', $data) && array_key_exists('customer_estimate_minutes', $data)) {
                        $data['customer_estimate_seconds'] = $data['customer_estimate_minutes'] !== null
                            ? (int) $data['customer_estimate_minutes'] * 60
                            : null;
                    }

                    $usesStageTemplate = array_key_exists('stage_template_id', $data)
                        && $data['stage_template_id'] !== null
                        && $data['stage_template_id'] !== '';
                    $skipInitialStageHistory = (bool) ($data['skip_initial_stage_history'] ?? false);

                    $statusId = $data['status_id'] ?? ProjectStatus::active()->where('is_default', true)->value('id');
                    $projectStageId = ($usesStageTemplate || $skipInitialStageHistory)
                        ? null
                        : (array_key_exists('project_stage_id', $data) && $data['project_stage_id'] !== null
                            ? $data['project_stage_id']
                            : ProjectStage::active()->where('is_default', true)->value('id'));

                    $customer = ! empty($data['customer_id']) ? Customer::find($data['customer_id']) : null;

                    $categoryIds = null;
                    if (array_key_exists('project_category_ids', $data)) {
                        $categoryIds = is_array($data['project_category_ids'])
                            ? array_values(array_unique(array_filter(array_map('intval', $data['project_category_ids']))))
                            : null;
                    } elseif (array_key_exists('project_category_id', $data) && $data['project_category_id'] !== null && $data['project_category_id'] !== '') {
                        $categoryIds = [(int) $data['project_category_id']];
                    }

                    // Lock latest project row to serialize project code generation under concurrency
                    Project::withTrashed()->orderByDesc('id')->lockForUpdate()->first();
                    $projectCode = Project::generateProjectCode();

                    $salesPersonId = array_key_exists('sales_person_id', $data) && $data['sales_person_id'] !== null
                        ? (int) $data['sales_person_id']
                        : ($customer ? $customer->sales_person_id : null);

                    $project = Project::create([
                        'project_code' => $projectCode,
                        'name' => $data['name'],
                        'customer_id' => $customer?->id,
                        'project_flow' => $data['project_flow'],
                        'priority' => $data['priority'],
                        'status_id' => $statusId,
                        'project_stage_id' => $projectStageId,
                        'start_date' => $startDate,
                        'end_date' => $data['end_date'],
                        'customer_end_date' => $data['customer_end_date'] ?? null,
                        'estimated_time_seconds' => $data['estimated_time_seconds'] ?? null,
                        'customer_estimate_seconds' => $data['customer_estimate_seconds'] ?? null,
                        'domain' => $data['domain'] ?? null,
                        'sales_person_id' => $salesPersonId,
                        'project_category_ids' => ! empty($categoryIds) ? $categoryIds : null,
                        'default_billable' => $data['default_billable'] ?? 1,
                        'added_by' => $actorId,
                    ]);

                    if (isset($data['project_technology_ids']) && is_array($data['project_technology_ids'])) {
                        $technologyIds = array_values(array_unique(array_filter(array_map('intval', $data['project_technology_ids']))));
                        if (! empty($technologyIds)) {
                            $project->technologies()->sync($technologyIds);
                        }
                    }

                    if (isset($data['service_type_ids']) && is_array($data['service_type_ids'])) {
                        $serviceTypeIds = array_values(array_unique(array_filter(array_map('intval', $data['service_type_ids']))));
                        if (! empty($serviceTypeIds)) {
                            $project->serviceTypes()->sync($serviceTypeIds);
                        }
                    }

                    //status history
                    ProjectStatusHistory::create([
                        'project_id' => $project->id,
                        'status_id' => $project->status_id,
                        'added_by' => $actorId,
                    ]);

                    if ($usesStageTemplate) {
                        app(ProjectStageRoadmapService::class)->allocateTemplate(
                            $project,
                            (int) $data['stage_template_id']
                        );
                    } elseif (! $skipInitialStageHistory) {
                        //stage history
                        ProjectStageHistory::create([
                            'project_id' => $project->id,
                            'stage_id' => $project->project_stage_id,
                            'added_by' => $actorId,
                        ]);
                    }

                    // Generate Original Timeline for the new project
                    $timelineName = isset($data['timeline_name']) && trim((string) $data['timeline_name']) !== ''
                        ? trim((string) $data['timeline_name'])
                        : 'Original Timeline';

                    ProjectTimeline::create([
                        'project_id' => $project->id,
                        'name' => $timelineName,
                        'type' => 'original',
                        'status' => ProjectTimeline::STATUS_ACTIVE,
                        'start_date' => $project->start_date,
                        'end_date' => $project->end_date,
                        'customer_end_date' => $project->customer_end_date,
                        'estimated_time_seconds' => $project->estimated_time_seconds,
                        'customer_estimate_seconds' => $project->customer_estimate_seconds,
                        'sort_order' => 1,
                        'created_by' => $actorId,
                    ]);

                    // Default Project Notification Preferences
                    $this->getNotificationDefaultsForProject($project);

                    $freshProject = $project->fresh();
                    if ($freshProject && ! $freshProject->is_system && $freshProject->is_active && $freshProject->is_public && $freshProject->customer_id) {
                        $expectedCustomerId = (int) $freshProject->customer_id;
                        $this->dispatchCustomerPortalNotification(
                            (int) $freshProject->id,
                            CustomerNotification::TYPE_PROJECT_PUBLISHED,
                            fn(CustomerProjectNotificationService $service) => $service->notifyProjectPublished($freshProject, 'created', $expectedCustomerId)
                        );
                    }

                    return $project;
                });

                try {
                    app(ProjectNotificationService::class)->sendProjectCreatedNotification($project);
                } catch (\Throwable $e) {
                    Log::error('Failed to send project created notification: ' . $e->getMessage(), [
                        'project_id' => $project->id ?? null,
                    ]);
                }

                return $project;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= $maxAttempts) {
                    throw $e;
                }
            }
        }
    }

    public function update(Project $project, array $data, ?User $actor = null, bool $dispatchCustomerNotification = true)
    {
        if ($project->is_system) {
            throw new \Illuminate\Auth\Access\AuthorizationException('System projects cannot be edited.');
        }

        return DB::transaction(function () use ($project, $data, $actor, $dispatchCustomerNotification) {
            $actor = $actor ?? auth()->user();
            $lockedProject = Project::query()->whereKey($project->getKey())->lockForUpdate()->firstOrFail();
            $before = $this->captureAccessibilityState($lockedProject);
            $maxActivityIdBefore = $this->latestProjectActivityId((int) $lockedProject->id) ?? 0;
            $project = $lockedProject;

            // Convert minutes -> seconds
            if (array_key_exists('estimated_time_minutes', $data)) {
                $data['estimated_time_seconds'] = $data['estimated_time_minutes'] !== null
                    ? (int) $data['estimated_time_minutes'] * 60
                    : null;
                unset($data['estimated_time_minutes']);
            }

            if (array_key_exists('customer_estimate_minutes', $data)) {
                $data['customer_estimate_seconds'] = $data['customer_estimate_minutes'] !== null
                    ? (int) $data['customer_estimate_minutes'] * 60
                    : null;
                unset($data['customer_estimate_minutes']);
            }

            if (array_key_exists('default_task_estimate_minutes', $data)) {
                $data['default_task_estimate_seconds'] = $data['default_task_estimate_minutes'] !== null
                    ? (int) $data['default_task_estimate_minutes'] * 60
                    : null;
                unset($data['default_task_estimate_minutes']);
            }

            // Default values
            $data['customer_id'] = $data['customer_id'] ?? null;

            $projectData = [
                'parent_project_id' => $data['parent_project_id'] ?? null,
                'name' => $data['name'],
                'customer_id' => $data['customer_id'],
                'priority' => $data['priority'],
                'domain' => $data['domain'] ?? null,
                'sales_person_id' => $data['sales_person_id'] ?? null,
                'default_billable' => $data['default_billable'],
                'updated_by' => $actor?->id,
            ];

            if (array_key_exists('start_date', $data)) {
                $projectData['start_date'] = $data['start_date'];
            }
            if (array_key_exists('end_date', $data)) {
                $projectData['end_date'] = $data['end_date'];
            }
            if (array_key_exists('estimated_time_seconds', $data)) {
                $projectData['estimated_time_seconds'] = $data['estimated_time_seconds'];
            }
            if (array_key_exists('default_task_estimate_seconds', $data)) {
                $projectData['default_task_estimate_seconds'] = $data['default_task_estimate_seconds'];
            }

            if (array_key_exists('project_category_ids', $data)) {
                $categoryIds = is_array($data['project_category_ids'])
                    ? array_values(array_unique(array_filter(array_map('intval', $data['project_category_ids']))))
                    : null;
                $projectData['project_category_ids'] = ! empty($categoryIds) ? $categoryIds : null;
            } elseif (array_key_exists('project_category_id', $data)) {
                $catId = $data['project_category_id'];
                $projectData['project_category_ids'] = ($catId !== null && $catId !== '') ? [(int) $catId] : null;
            }

            if (array_key_exists('customer_end_date', $data)) {
                $projectData['customer_end_date'] = $data['customer_end_date'];
            }

            if (array_key_exists('customer_estimate_seconds', $data)) {
                $projectData['customer_estimate_seconds'] = $data['customer_estimate_seconds'];
            }

            $originalTimelineValues = $project->only(array_keys(self::PROJECT_TIMELINE_FIELDS));

            // Update project
            $project->fill($projectData);
            $timelineChanges = $this->buildProjectTimelineChanges($project, $originalTimelineValues);
            $project->save();

            // Attach project technologies
            if (isset($data['project_technology_ids'])) {
                $technologyIds = is_array($data['project_technology_ids'])
                    ? array_values(array_unique(array_filter(array_map('intval', $data['project_technology_ids']))))
                    : [];
                $project->technologies()->sync($technologyIds);
            }

            // Attach project service types
            if (array_key_exists('service_type_ids', $data)) {
                $serviceTypeIds = is_array($data['service_type_ids'])
                    ? array_values(array_unique(array_filter(array_map('intval', $data['service_type_ids']))))
                    : [];
                $project->serviceTypes()->sync($serviceTypeIds);
            }

            // Sync original timeline
            $timelineName = array_key_exists('timeline_name', $data) && $data['timeline_name'] !== null
                ? trim((string) $data['timeline_name'])
                : null;
            app(ProjectTimelineService::class)->syncOriginalTimelineFromProject($project, $timelineName);

            $updatedProject = $project->fresh();

            if ($timelineChanges !== [] && $actor) {
                $this->notificationService->notifyProjectTimelineChanged(
                    $updatedProject,
                    $actor,
                    $timelineChanges
                );
            }

            if ($dispatchCustomerNotification && $updatedProject) {
                $after = $this->captureAccessibilityState($updatedProject);
                if ($before !== $after) {
                    $activityId = $this->findPublicationActivityId((int) $updatedProject->id, $maxActivityIdBefore);
                    $this->dispatchCustomerPortalNotification(
                        (int) $updatedProject->id,
                        CustomerNotification::TYPE_PROJECT_PUBLISHED,
                        fn(CustomerProjectNotificationService $service) => $service->notifyForTransition(
                            $updatedProject,
                            $before,
                            $after,
                            $activityId
                        )
                    );
                }
            }

            return $updatedProject; // return updated model
        });
    }

    /**
     * Update an existing project from bulk import data, preserving unspecified fields
     * and maintaining status/stage histories and Original Timeline synchronization.
     */
    public function updateFromImport(Project $project, array $data, ?User $actor = null): Project
    {
        return DB::transaction(function () use ($project, $data, $actor) {
            $actor = $actor ?? auth()->user();
            $before = $this->captureAccessibilityState($project);
            $maxActivityIdBefore = $this->latestProjectActivityId((int) $project->id) ?? 0;

            $mergedData = [
                'parent_project_id' => $project->parent_project_id,
                'name' => $data['name'] ?? $project->name,
                'customer_id' => array_key_exists('customer_id', $data) ? $data['customer_id'] : $project->customer_id,
                'priority' => $data['priority'] ?? $project->priority,
                'domain' => array_key_exists('domain', $data) ? $data['domain'] : $project->domain,
                'sales_person_id' => array_key_exists('sales_person_id', $data) ? $data['sales_person_id'] : $project->sales_person_id,
                'default_billable' => array_key_exists('default_billable', $data) ? $data['default_billable'] : $project->default_billable,
                'project_category_ids' => array_key_exists('project_category_ids', $data) ? $data['project_category_ids'] : ($project->project_category_ids ?? []),
                'start_date' => array_key_exists('start_date', $data) ? $data['start_date'] : $project->start_date?->toDateString(),
                'end_date' => array_key_exists('end_date', $data) ? $data['end_date'] : $project->end_date?->toDateString(),
                'customer_end_date' => array_key_exists('customer_end_date', $data) ? $data['customer_end_date'] : $project->customer_end_date?->toDateString(),
                'estimated_time_seconds' => array_key_exists('estimated_time_seconds', $data) ? $data['estimated_time_seconds'] : $project->estimated_time_seconds,
                'customer_estimate_seconds' => array_key_exists('customer_estimate_seconds', $data) ? $data['customer_estimate_seconds'] : $project->customer_estimate_seconds,
            ];

            if (array_key_exists('project_technology_ids', $data)) {
                $mergedData['project_technology_ids'] = $data['project_technology_ids'];
            }

            if (array_key_exists('service_type_ids', $data)) {
                $mergedData['service_type_ids'] = $data['service_type_ids'];
            }

            if (array_key_exists('timeline_name', $data)) {
                $mergedData['timeline_name'] = $data['timeline_name'];
            }

            $updatedProject = $this->update($project, $mergedData, $actor, false);

            if (array_key_exists('status_id', $data) && $data['status_id'] !== null) {
                $updatedProject = $this->updateStatus(
                    $updatedProject,
                    (int) $data['status_id'],
                    null,
                    'Updated via bulk project import',
                    $actor,
                    false
                );
            }

            if (array_key_exists('project_stage_id', $data) && $data['project_stage_id'] !== null) {
                $updatedProject = $this->updateStage(
                    $updatedProject,
                    (int) $data['project_stage_id'],
                    null,
                    'Updated via bulk project import',
                    $actor
                );
            }

            $after = $this->captureAccessibilityState($updatedProject);
            if ($before !== $after) {
                $activityId = $this->findPublicationActivityId((int) $updatedProject->id, $maxActivityIdBefore);
                $statusHistoryId = (int) $before['status_id'] !== (int) $after['status_id']
                    ? ProjectStatusHistory::query()->where('project_id', $updatedProject->id)->latest('id')->value('id')
                    : null;

                $this->dispatchCustomerPortalNotification(
                    (int) $updatedProject->id,
                    (int) $before['customer_id'] !== (int) $after['customer_id']
                        ? CustomerNotification::TYPE_PROJECT_PUBLISHED
                        : CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
                    fn(CustomerProjectNotificationService $service) => $service->notifyForTransition(
                        $updatedProject,
                        $before,
                        $after,
                        $activityId,
                        $statusHistoryId ? (int) $statusHistoryId : null
                    )
                );
            }

            return $updatedProject;
        });
    }

    public function buildProjectTimelineChanges(Project $project, array $originalTimelineValues): array
    {
        return collect(self::PROJECT_TIMELINE_FIELDS)
            ->filter(fn($label, $field) => $project->isDirty($field))
            ->map(function ($label, $field) use ($project, $originalTimelineValues) {
                return [
                    'field' => $label,
                    'old' => $this->formatProjectTimelineValue($field, $originalTimelineValues[$field] ?? null),
                    'new' => $this->formatProjectTimelineValue($field, $project->getAttribute($field)),
                ];
            })
            ->values()
            ->all();
    }

    private function formatProjectTimelineValue(string $field, mixed $value): string
    {
        if (in_array($field, ['estimated_time_seconds', 'customer_estimate_seconds'], true)) {
            return $value === null ? '--' : formatSecondsToHoursMinutes((int) $value);
        }

        return AppServiceProvider::formatAppDate($value);
    }

    public function updateStatus(Project $project, int $statusId, ?string $statusDate = null, ?string $remarks = null, ?User $actor = null, bool $dispatchCustomerNotification = true): Project
    {
        return DB::transaction(function () use ($project, $statusId, $statusDate, $remarks, $actor, $dispatchCustomerNotification) {
            $actor = $actor ?? auth()->user();
            $before = $this->captureAccessibilityState($project);

            if ((int) $project->status_id !== $statusId) {
                $fromStatusId = $project->status_id;
                $statusNames = ProjectStatus::withTrashed()
                    ->whereIn('id', [$fromStatusId, $statusId])
                    ->pluck('name', 'id');

                $project->update([
                    'status_id' => $statusId,
                    'updated_by' => $actor?->id,
                ]);

                $historyAddedAt = $this->resolveHistoryAddedAt($statusDate);

                $statusHistory = ProjectStatusHistory::create([
                    'project_id' => $project->id,
                    'from_status_id' => $fromStatusId,
                    'status_id' => $statusId,
                    'added_by' => $actor?->id,
                    'added_at' => $historyAddedAt,
                    'remarks' => blank($remarks) ? null : $remarks,
                ]);

                $freshProject = $project->fresh();

                if ($actor) {
                    $this->notificationService->notifyProjectStatusChanged(
                        $freshProject,
                        $actor,
                        $statusNames->get($fromStatusId, 'Unknown'),
                        $statusNames->get($statusId, 'Unknown')
                    );
                }

                if ($dispatchCustomerNotification && $freshProject) {
                    $after = $this->captureAccessibilityState($freshProject);
                    $this->dispatchCustomerPortalNotification(
                        (int) $freshProject->id,
                        CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
                        fn(CustomerProjectNotificationService $service) => $service->notifyForTransition(
                            $freshProject,
                            $before,
                            $after,
                            null,
                            (int) $statusHistory->id
                        )
                    );
                }

                return $freshProject;
            }

            return $project->fresh();
        });
    }

    public function updateStage(Project $project, ?int $projectStageId, ?string $changeDate = null, ?string $remarks = null, ?User $actor = null, bool $dispatchCustomerNotification = true): Project
    {
        return DB::transaction(function () use ($project, $projectStageId, $changeDate, $remarks, $actor, $dispatchCustomerNotification) {
            $actor = $actor ?? auth()->user();

            $lockedProject = Project::query()
                ->whereKey($project->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $roadmapService = app(ProjectStageRoadmapService::class);
            $hasRoadmap = $lockedProject->stageRoadmaps()->exists();

            if ($hasRoadmap) {
                $roadmapService->validateTransition($lockedProject, $projectStageId, $remarks);
            }

            if ((int) ($lockedProject->project_stage_id ?? 0) !== (int) ($projectStageId ?? 0)) {
                $fromStageId = $lockedProject->project_stage_id;

                $stageNames = collect();
                if ($hasRoadmap) {
                    $stageNames = $lockedProject->stageRoadmaps()
                        ->whereIn('project_stage_id', array_filter([$fromStageId, $projectStageId]))
                        ->pluck('stage_name', 'project_stage_id');
                }

                if ($stageNames->isEmpty() || ($fromStageId && ! $stageNames->has($fromStageId)) || ($projectStageId && ! $stageNames->has($projectStageId))) {
                    $masterStageNames = ProjectStage::withTrashed()
                        ->whereIn('id', array_filter([$fromStageId, $projectStageId]))
                        ->pluck('name', 'id');
                    $stageNames = $stageNames->union($masterStageNames);
                }

                $lockedProject->update([
                    'project_stage_id' => $projectStageId,
                    'updated_by' => $actor?->id,
                ]);

                $historyAddedAt = $this->resolveHistoryAddedAt($changeDate);

                $stageHistory = ProjectStageHistory::create([
                    'project_id' => $lockedProject->id,
                    'from_stage_id' => $fromStageId,
                    'stage_id' => $projectStageId,
                    'added_by' => $actor?->id,
                    'added_at' => $historyAddedAt,
                    'remarks' => blank($remarks) ? null : $remarks,
                ]);

                $updatedProject = $lockedProject->fresh();
                $fromName = $fromStageId ? $stageNames->get($fromStageId, 'Unknown') : 'Not Started';
                $toName = $projectStageId ? $stageNames->get($projectStageId, 'Unknown') : 'Not Started';

                if ($actor) {
                    DB::afterCommit(function () use ($updatedProject, $actor, $fromName, $toName) {
                        $this->notificationService->notifyProjectStageChanged(
                            $updatedProject,
                            $actor,
                            $fromName,
                            $toName
                        );
                    });
                }

                if ($dispatchCustomerNotification && $updatedProject) {
                    $this->dispatchCustomerPortalNotification(
                        (int) $updatedProject->id,
                        CustomerNotification::TYPE_PROJECT_STAGE_CHANGED,
                        fn(CustomerProjectNotificationService $service) => $service->notifyProjectStageChanged(
                            $updatedProject,
                            $fromStageId ? (int) $fromStageId : null,
                            $projectStageId !== null ? (int) $projectStageId : null,
                            (string) $fromName,
                            (string) $toName,
                            (int) $stageHistory->id,
                            $updatedProject->customer_id ? (int) $updatedProject->customer_id : null
                        )
                    );
                }
            }

            return $lockedProject->fresh();
        });
    }

    public function getTaskProgress(Project $project): array
    {
        $displayTimeline = $project->display_timeline;

        $taskEstimateQuery = Task::query()
            ->leftJoin('task_statuses', 'task_statuses.id', '=', 'tasks.status_id')
            ->where('tasks.project_id', $project->id)
            ->where('tasks.request_status', Task::REQUEST_APPROVED);

        if ($displayTimeline) {
            $taskEstimateQuery->where('tasks.project_timeline_id', $displayTimeline->id);
        }

        $taskEstimateTotals = $taskEstimateQuery
            ->selectRaw('COALESCE(SUM(tasks.estimated_time_seconds), 0) as total_estimated_seconds')
            ->selectRaw('COALESCE(SUM(CASE WHEN task_statuses.is_completed = 1 THEN tasks.estimated_time_seconds ELSE 0 END), 0) as completed_estimated_seconds')
            ->first();

        $totalEstimatedSeconds = (int) ($taskEstimateTotals?->total_estimated_seconds ?? 0);
        $completedEstimatedSeconds = (int) ($taskEstimateTotals?->completed_estimated_seconds ?? 0);
        $taskCompletionPercentage = $totalEstimatedSeconds > 0
            ? (int) round(($completedEstimatedSeconds / $totalEstimatedSeconds) * 100)
            : 0;

        return [
            'percentage' => min(max($taskCompletionPercentage, 0), 100),
            'completed_hours' => round($completedEstimatedSeconds / 3600, 2),
            'total_hours' => round($totalEstimatedSeconds / 3600, 2),
        ];
    }

    public function getTimelines(Project $project): array
    {
        $project->loadMissing('projectStatus');
        $displayTimeline = $project->display_timeline;

        $startDate = $displayTimeline?->start_date ?? $project->start_date;
        $endDate = $displayTimeline?->end_date ?? $project->end_date;
        $customerEndDate = $displayTimeline?->customer_end_date;

        $isCompleted = $this->isCompletedProjectStatus($project->projectStatus);
        $completionDetails = $isCompleted ? $this->getActualCompletionDetails($project) : null;
        $actualCompletionTimestamp = $completionDetails['date'] ?? null;
        $completionStatusName = $completionDetails['status_name'] ?? null;
        $actualCompletionDate = $actualCompletionTimestamp?->copy()->startOfDay();
        $today = now($this->getTimelineTimezone())->startOfDay();

        $comparisonDate = $isCompleted ? $actualCompletionDate : $today;
        $internalDeadlineExceeded = false;

        if (! $isCompleted && $startDate && $endDate) {
            $start = $startDate->copy()->startOfDay();
            $internalDeadline = $endDate->copy()->startOfDay();

            if ($internalDeadline->greaterThanOrEqualTo($start) && $today->greaterThan($internalDeadline)) {
                $internalDeadlineExceeded = true;
            }
        }

        return [
            'projectTimeline' => $this->buildTimeline(
                'project',
                $startDate,
                $endDate,
                $isCompleted,
                $comparisonDate,
                $actualCompletionDate,
                false,
                $completionStatusName
            ),
            'customerTimeline' => $this->buildTimeline(
                'customer',
                $startDate,
                $customerEndDate,
                $isCompleted,
                $comparisonDate,
                $actualCompletionDate,
                $internalDeadlineExceeded,
                $completionStatusName
            ),
            'task_progress' => $this->getTaskProgress($project),
        ];
    }

    public function isCompletedProjectStatus(?ProjectStatus $status): bool
    {
        return $status?->isCompleted() ?? false;
    }

    public function getActualCompletionDate(Project $project): ?Carbon
    {
        return $this->getActualCompletionDetails($project)['date'] ?? null;
    }

    /**
     * @return array{date: ?Carbon, status_name: ?string}|null
     */
    private function getActualCompletionDetails(Project $project): ?array
    {
        $project->loadMissing('projectStatus');

        if (! $this->isCompletedProjectStatus($project->projectStatus)) {
            return null;
        }

        $histories = $project->statusHistories()
            ->reorder()
            ->orderByDesc('added_at')
            ->orderByDesc('id')
            ->with([
                'status:id,name,type,is_completed',
                'fromStatus:id,type,is_completed',
            ])
            ->get(['id', 'project_id', 'from_status_id', 'status_id', 'added_at']);

        if ($histories->isEmpty()) {
            return null;
        }

        $latestHistory = $histories->first();
        if ((int) $latestHistory->status_id !== (int) $project->status_id) {
            return null;
        }

        foreach ($histories as $history) {
            if (! $this->isCompletedProjectStatus($history->status)) {
                return null;
            }

            if ($history->from_status_id === null) {
                $date = $this->convertStoredTimestampToConfigTimezone($history->added_at);

                return $date ? [
                    'date' => $date,
                    'status_name' => $history->status?->name,
                ] : null;
            }

            if ($history->fromStatus === null) {
                return null;
            }

            if (! $this->isCompletedProjectStatus($history->fromStatus)) {
                $date = $this->convertStoredTimestampToConfigTimezone($history->added_at);

                return $date ? [
                    'date' => $date,
                    'status_name' => $history->status?->name,
                ] : null;
            }
        }

        return null;
    }

    public function uploadFile(Project $project, array $data, $category = null)
    {
        $attachments = [];
        if (!empty($data['project_files'])) {
            $directory = 'project_files/' . $project->project_code;

            foreach ($data['project_files'] as $file) {
                $attachment = $this->attachmentService->upload(
                    $file,
                    $directory,
                    $project,
                    $this->filesystemDisk,
                    'public',
                    false,
                    $category
                );
                if ($attachment) {
                    $attachments[] = $attachment;
                }
            }
        }

        return $attachments;
    }

    public function createNote(Project $project, array $data): ProjectNote
    {
        return DB::transaction(function () use ($project, $data) {
            $note = $project->projectNotes()->create([
                'description' => $data['description'],
                'is_active' => true,
            ]);

            if (!empty($data['attachments'])) {
                $directory = 'project_files/' . $project->project_code . '/notes';

                foreach ($data['attachments'] as $file) {
                    $this->attachmentService->upload(
                        $file,
                        $directory,
                        $note,
                        $this->filesystemDisk,
                        'public',
                        false,
                        Project::CAT_PROJECTNOTE
                    );
                }
            }

            return $note->load(['attachments', 'addedBy']);
        });
    }

    public function updateNote(ProjectNote $note, array $data): ProjectNote
    {
        return DB::transaction(function () use ($note, $data) {
            $project = $note->project;

            $removedAttachmentIds = $data['removed_attachment_ids'] ?? [];
            if (!empty($removedAttachmentIds)) {
                $attachmentsToDelete = $note->attachments()
                    ->whereIn('id', $removedAttachmentIds)
                    ->get();

                if ($attachmentsToDelete->isNotEmpty()) {
                    $this->attachmentService->delete($attachmentsToDelete);
                }
            }

            $newAttachmentsUploaded = false;
            if (!empty($data['attachments'])) {
                $directory = 'project_files/' . $project->project_code . '/notes';

                foreach ($data['attachments'] as $file) {
                    $this->attachmentService->upload(
                        $file,
                        $directory,
                        $note,
                        $this->filesystemDisk,
                        'public',
                        false,
                        Project::CAT_PROJECTNOTE
                    );
                }
                $newAttachmentsUploaded = true;
            }

            $attachmentsChanged = !empty($removedAttachmentIds) || $newAttachmentsUploaded;
            $newDescription = $data['description'] ?? null;
            $descriptionChanged = $note->description !== $newDescription;

            if ($descriptionChanged) {
                $note->description = $newDescription;
                $note->updated_by = auth()->id();
                $note->save();
            } elseif ($attachmentsChanged) {
                $note->updated_by = auth()->id();
                $note->updated_at = now();
                $note->saveQuietly();

                activity('project_notes')
                    ->performedOn($note)
                    ->causedBy(auth()->user())
                    ->withProperties([
                        'parent_type' => Project::class,
                        'parent_id' => $project->id,
                        'labels' => ['description' => 'Description'],
                        'display_attributes' => ['description' => $note->description],
                    ])
                    ->event('updated')
                    ->log('project_notes.updated');
            }

            return $note->load(['attachments', 'addedBy']);
        });
    }

    public function findOrCreateUnplannedWorkMilestone(Project $project): ProjectMilestone
    {
        $this->ensureAgileProject($project);

        return DB::transaction(function () use ($project) {
            Project::query()
                ->whereKey($project->id)
                ->lockForUpdate()
                ->first();

            $projectMilestone = ProjectMilestone::query()
                ->where('project_id', $project->id)
                ->where('is_backlog', true)
                ->orderBy('id')
                ->first();

            if (! $projectMilestone) {
                $projectMilestone = ProjectMilestone::onlyTrashed()
                    ->where('project_id', $project->id)
                    ->where('is_backlog', true)
                    ->orderBy('id')
                    ->first();
            }

            if (! $projectMilestone) {
                return $project->projectMilestones()->create([
                    'name' => self::BACKLOG_MILESTONE_NAME,
                    'description' => self::BACKLOG_MILESTONE_DESCRIPTION,
                    'status_id' => $this->defaultAgileMilestoneStatusId(),
                    'sort_order' => $this->nextProjectMilestoneOrder($project),
                    'is_backlog' => true,
                    'is_system' => true,
                ]);
            }

            if ($projectMilestone->trashed()) {
                $projectMilestone->restore();
                $projectMilestone->sort_order = $this->nextProjectMilestoneOrder($project);
            }

            $projectMilestone->fill([
                'name' => self::BACKLOG_MILESTONE_NAME,
                'description' => self::BACKLOG_MILESTONE_DESCRIPTION,
                'is_backlog' => true,
                'is_system' => true,
            ]);

            if (! $projectMilestone->status_id) {
                $projectMilestone->status_id = $this->defaultAgileMilestoneStatusId();
            }

            if ($projectMilestone->isDirty()) {
                $projectMilestone->save();
            }

            return $projectMilestone->fresh();
        });
    }

    public function findOrCreateBacklogSprint(Project $project, ProjectMilestone $milestone): ProjectSprint
    {
        $this->ensureAgileProject($project);
        $this->ensureProjectMilestoneBelongsToProject($project, $milestone);

        return DB::transaction(function () use ($project, $milestone) {
            Project::query()
                ->whereKey($project->id)
                ->lockForUpdate()
                ->first();

            ProjectMilestone::query()
                ->where('project_id', $project->id)
                ->whereKey($milestone->id)
                ->lockForUpdate()
                ->first();

            $projectSprint = ProjectSprint::query()
                ->where('project_id', $project->id)
                ->where('project_milestone_id', $milestone->id)
                ->where('is_backlog', true)
                ->orderBy('id')
                ->first();

            if (! $projectSprint) {
                $projectSprint = ProjectSprint::onlyTrashed()
                    ->where('project_id', $project->id)
                    ->where('project_milestone_id', $milestone->id)
                    ->where('is_backlog', true)
                    ->orderBy('id')
                    ->first();
            }

            if (! $projectSprint) {
                return $milestone->projectSprints()->create([
                    'project_id' => $project->id,
                    'name' => self::BACKLOG_SPRINT_NAME,
                    'description' => self::BACKLOG_SPRINT_DESCRIPTION,
                    'status_id' => $this->defaultAgileSprintStatusId(),
                    'sort_order' => $this->nextProjectSprintOrder($milestone),
                    'is_backlog' => true,
                    'is_system' => true,
                ]);
            }

            if ($projectSprint->trashed()) {
                $projectSprint->restore();
                $projectSprint->sort_order = $this->nextProjectSprintOrder($milestone);
            }

            $projectSprint->fill([
                'project_id' => $project->id,
                'project_milestone_id' => $milestone->id,
                'name' => self::BACKLOG_SPRINT_NAME,
                'description' => self::BACKLOG_SPRINT_DESCRIPTION,
                'is_backlog' => true,
                'is_system' => true,
            ]);

            if (! $projectSprint->status_id) {
                $projectSprint->status_id = $this->defaultAgileSprintStatusId();
            }

            if ($projectSprint->isDirty()) {
                $projectSprint->save();
            }

            return $projectSprint->fresh();
        });
    }

    public function finalizeTaskPlacement(Project $project, ?int $projectMilestoneId = null, ?int $projectSprintId = null): array
    {
        if ($project->is_linear) {
            return [
                'project_milestone' => null,
                'project_sprint' => null,
                'project_milestone_id' => null,
                'project_sprint_id' => null,
            ];
        }

        if ($projectSprintId) {
            $projectSprint = ProjectSprint::query()
                ->where('project_id', $project->id)
                ->find($projectSprintId);

            if (! $projectSprint) {
                throw new InvalidArgumentException('The selected sprint is invalid.');
            }

            if ($projectMilestoneId && (int) $projectSprint->project_milestone_id !== $projectMilestoneId) {
                throw new InvalidArgumentException('The selected sprint does not belong to the selected milestone.');
            }

            $projectMilestone = ProjectMilestone::query()
                ->where('project_id', $project->id)
                ->find($projectSprint->project_milestone_id);

            if (! $projectMilestone) {
                throw new InvalidArgumentException('The selected milestone is invalid.');
            }

            return [
                'project_milestone' => $projectMilestone,
                'project_sprint' => $projectSprint,
                'project_milestone_id' => $projectMilestone->id,
                'project_sprint_id' => $projectSprint->id,
            ];
        }

        if ($projectMilestoneId) {
            $projectMilestone = ProjectMilestone::query()
                ->where('project_id', $project->id)
                ->find($projectMilestoneId);

            if (! $projectMilestone) {
                throw new InvalidArgumentException('The selected milestone is invalid.');
            }

            $projectSprint = $this->findOrCreateBacklogSprint($project, $projectMilestone);

            return [
                'project_milestone' => $projectMilestone,
                'project_sprint' => $projectSprint,
                'project_milestone_id' => $projectMilestone->id,
                'project_sprint_id' => $projectSprint->id,
            ];
        }

        $projectMilestone = $this->findOrCreateUnplannedWorkMilestone($project);
        $projectSprint = $this->findOrCreateBacklogSprint($project, $projectMilestone);

        return [
            'project_milestone' => $projectMilestone,
            'project_sprint' => $projectSprint,
            'project_milestone_id' => $projectMilestone->id,
            'project_sprint_id' => $projectSprint->id,
        ];
    }

    public function moveTaskToSprint(Project $project, Task $task, ?int $projectSprintId = null, ?int $projectTimelineId = null): Task
    {
        if ((int) $task->project_id !== (int) $project->id) {
            throw new InvalidArgumentException('The provided task does not belong to the given project.');
        }

        $targetTimelineId = $projectTimelineId ?: (int) ($task->project_timeline_id ?? 0);
        $timelineChanged = $targetTimelineId
            && (int) ($task->project_timeline_id ?? 0) !== $targetTimelineId;

        if ($projectTimelineId) {
            $this->resolveEligibleTaskMoveTimeline($project, $projectTimelineId);
        }

        if (! $projectSprintId && ! $timelineChanged) {
            throw new InvalidArgumentException('Please select another timeline or choose a different sprint.');
        }

        if ($projectSprintId && $project->is_linear) {
            throw new InvalidArgumentException('Sprint movement is not available for Linear projects.');
        }

        $projectSprint = null;

        if ($projectSprintId) {
            $projectSprint = ProjectSprint::query()
                ->where('project_id', $project->id)
                ->find($projectSprintId);

            if (! $projectSprint) {
                throw new InvalidArgumentException('The selected sprint is invalid.');
            }

            if ($task->parent_task_id !== null) {
                throw new InvalidArgumentException('Subtasks cannot be moved to another sprint.');
            }

            if ((int) ($task->project_sprint_id ?? 0) === (int) $projectSprint->id) {
                throw new InvalidArgumentException('Please choose a different sprint.');
            }
        }

        DB::transaction(function () use ($project, $task, $projectSprint, $targetTimelineId, $timelineChanged) {
            $updateData = [];

            if ($projectSprint) {
                $updateData = [
                    'project_sprint_id' => $projectSprint->id,
                    'project_milestone_id' => $projectSprint->project_milestone_id,
                    'sort_order' => Task::nextSortOrder($project->id, (int) $projectSprint->id),
                ];
            }

            if ($timelineChanged) {
                $updateData['project_timeline_id'] = $targetTimelineId;
            }

            $task->update($updateData);

            if ($projectSprint) {
                $this->syncTaskDescendantPlacement(
                    $task,
                    (int) $projectSprint->project_milestone_id,
                    (int) $projectSprint->id,
                    null,
                    null,
                    $timelineChanged,
                    $timelineChanged ? $targetTimelineId : null
                );
            } elseif ($timelineChanged) {
                $this->syncTaskDescendantTimeline($task, $targetTimelineId);
            }
        });

        return $task->fresh();
    }

    public function moveTaskToProject(Project $sourceProject, Project $targetProject, Task $task, ?int $targetMilestoneId = null, ?int $targetSprintId = null, ?int $targetTimelineId = null): Task
    {
        if ((int) $task->project_id !== (int) $sourceProject->id) {
            throw new InvalidArgumentException('The provided task does not belong to the source project.');
        }

        if (! $targetTimelineId) {
            throw new InvalidArgumentException('A target project timeline is required to move this task.');
        }

        $this->resolveEligibleTaskMoveTimeline($targetProject, $targetTimelineId);

        $placement = $this->finalizeTaskPlacement($targetProject, $targetMilestoneId, $targetSprintId);

        $resolvedMilestoneId = $placement['project_milestone_id'];
        $resolvedSprintId = $placement['project_sprint_id'];

        $isFlowChanged = ($sourceProject->project_flow !== $targetProject->project_flow);
        $newStatusId = $isFlowChanged ? $this->resolveTargetStatusIdForFlow($targetProject->project_flow) : null;

        return DB::transaction(function () use ($sourceProject, $targetProject, $task, $resolvedMilestoneId, $resolvedSprintId, $isFlowChanged, $newStatusId, $targetTimelineId) {
            $movingTasks = $this->collectTaskTree($task);

            foreach ($movingTasks as $t) {
                // If assigned to a user, add user to target project team if not exists
                if ($t->current_assignee_id) {
                    $this->ensureUserInProjectTeam($targetProject, (int) $t->current_assignee_id);
                }

                // Stop running task timer ONLY if flow changed
                if ($isFlowChanged) {
                    $this->stopTaskIfRunning($t);
                }
            }

            $isSubtask = $task->parent_task_id !== null;
            $newParentTaskId = $isSubtask ? null : $task->parent_task_id;

            $updateData = [
                'project_id' => $targetProject->id,
                'parent_task_id' => $newParentTaskId,
                'project_milestone_id' => $resolvedMilestoneId,
                'project_sprint_id' => $resolvedSprintId,
                'project_timeline_id' => $targetTimelineId,
                'sort_order' => Task::nextSortOrder($targetProject->id, $resolvedSprintId ? (int) $resolvedSprintId : null),
            ];

            if ($isFlowChanged && $newStatusId) {
                if ((int) $task->status_id !== (int) $newStatusId) {
                    TaskStatusHistory::create([
                        'task_id' => $task->id,
                        'status_id' => $newStatusId,
                        'remarks' => 'Moved from project ' . $sourceProject->name,
                    ]);
                }
                $updateData['status_id'] = $newStatusId;
            }

            $task->update($updateData);

            $this->syncTaskDescendantPlacement(
                $task,
                $resolvedMilestoneId ? (int) $resolvedMilestoneId : null,
                $resolvedSprintId ? (int) $resolvedSprintId : null,
                (int) $targetProject->id,
                $isFlowChanged ? $newStatusId : null,
                true,
                $targetTimelineId
            );

            return $task->fresh();
        });
    }

    public function ensureUserInProjectTeam(Project $project, ?int $userId): void
    {
        if (! $userId) {
            return;
        }

        $existing = $project->membersAll()->where('users.id', $userId)->first();

        if ($existing) {
            if ($existing->pivot->removed_at || ! $existing->pivot->is_active) {
                $project->membersAll()->updateExistingPivot($userId, [
                    'is_active' => true,
                    'removed_at' => null,
                    'removed_by' => null,
                ]);
            }
        } else {
            $project->membersAll()->syncWithoutDetaching([
                $userId => [
                    'project_role' => 'member',
                    'is_active' => true,
                ],
            ]);
        }
    }

    public function stopTaskIfRunning(Task $task): void
    {
        $runningLogs = TaskTimeLog::query()
            ->where('task_id', $task->id)
            ->where('is_running', true)
            ->get();

        if ($runningLogs->isEmpty()) {
            return;
        }

        $now = now();
        $totalDuration = 0;

        foreach ($runningLogs as $log) {
            $duration = max(0, $log->started_at?->diffInSeconds($now) ?? 0);

            $log->update([
                'ended_at' => $now,
                'duration_seconds' => $duration,
                'is_running' => false,
            ]);

            if ($log->task_assignment_log_id && class_exists(TaskAssignmentLog::class)) {
                TaskAssignmentLog::query()
                    ->whereKey($log->task_assignment_log_id)
                    ->increment('worked_time_seconds', $duration);
            }

            $totalDuration += $duration;
        }

        if ($totalDuration > 0) {
            $task->increment('actual_time_seconds', $totalDuration);
        }
    }

    public function resolveTargetStatusIdForFlow(string $targetFlowType): ?int
    {
        $defaultStatusId = TaskStatus::query()
            ->active()
            ->where('flow_type', $targetFlowType)
            ->where('is_default', true)
            ->value('id');

        if ($defaultStatusId) {
            return (int) $defaultStatusId;
        }

        $fallbackStatusId = TaskStatus::query()
            ->active()
            ->where('flow_type', $targetFlowType)
            ->where('type', TaskStatus::TYPE_PENDING)
            ->orderBy('sort_order', 'asc')
            ->value('id');

        if ($fallbackStatusId) {
            return (int) $fallbackStatusId;
        }

        return TaskStatus::query()
            ->active()
            ->where('flow_type', $targetFlowType)
            ->orderBy('sort_order', 'asc')
            ->value('id');
    }

    private function collectTaskTree(Task $task): array
    {
        $tasks = [$task];

        foreach ($task->childTasks()->get() as $childTask) {
            $tasks = array_merge($tasks, $this->collectTaskTree($childTask));
        }

        return $tasks;
    }

    private function resolveEligibleTaskMoveTimeline(Project $project, int $projectTimelineId): ProjectTimeline
    {
        $timeline = ProjectTimeline::query()
            ->where('project_id', $project->id)
            ->eligibleForTaskMove()
            ->find($projectTimelineId);

        if (! $timeline) {
            throw new InvalidArgumentException('The selected project timeline is invalid for the destination project.');
        }

        return $timeline;
    }

    private function syncTaskDescendantTimeline(Task $task, int $projectTimelineId): void
    {
        $task->childTasks()
            ->get()
            ->each(function (Task $childTask) use ($projectTimelineId) {
                $childTask->update(['project_timeline_id' => $projectTimelineId]);
                $this->syncTaskDescendantTimeline($childTask, $projectTimelineId);
            });
    }

    public function syncTaskPlacementToDescendants(Task $task): void
    {
        $this->syncTaskDescendantPlacement(
            $task,
            $task->project_milestone_id ? (int) $task->project_milestone_id : null,
            $task->project_sprint_id ? (int) $task->project_sprint_id : null,
            (int) $task->project_id
        );
    }

    private function syncTaskDescendantPlacement(Task $task, ?int $projectMilestoneId, ?int $projectSprintId, ?int $projectId = null, ?int $newStatusId = null, bool $updateTimeline = false, ?int $targetTimelineId = null): void
    {
        $targetProjectId = $projectId ?: (int) $task->project_id;

        $task->childTasks()
            ->get()
            ->each(function (Task $childTask) use ($projectMilestoneId, $projectSprintId, $targetProjectId, $newStatusId, $updateTimeline, $targetTimelineId) {
                $childUpdateData = [
                    'project_id' => $targetProjectId,
                    'project_milestone_id' => $projectMilestoneId,
                    'project_sprint_id' => $projectSprintId,
                ];

                if ($updateTimeline) {
                    $childUpdateData['project_timeline_id'] = $targetTimelineId;
                }

                if ($newStatusId) {
                    if ((int) $childTask->status_id !== (int) $newStatusId) {
                        TaskStatusHistory::create([
                            'task_id' => $childTask->id,
                            'status_id' => $newStatusId,
                        ]);
                    }
                    $childUpdateData['status_id'] = $newStatusId;
                }

                $childTask->update($childUpdateData);

                $this->syncTaskDescendantPlacement($childTask, $projectMilestoneId, $projectSprintId, $targetProjectId, $newStatusId, $updateTimeline, $targetTimelineId);
            });
    }

    private function getTimelineTimezone(): string
    {
        return (string) config('constants.timezone', config('app.timezone', 'UTC'));
    }

    private function buildTimeline(
        string $type,
        ?Carbon $startDate,
        ?Carbon $deadlineDate,
        bool $isCompleted,
        ?Carbon $comparisonDate,
        ?Carbon $actualCompletionDate,
        bool $internalDeadlineExceeded = false,
        ?string $completionStatusName = null
    ): array {
        $dateFormat = (string) config('constants.date_format', 'Y-m-d');
        $start = $startDate?->copy()->startOfDay();
        $deadline = $deadlineDate?->copy()->startOfDay();
        $startLabel = $start?->format($dateFormat) ?? '--';
        $endLabel = $deadline?->format($dateFormat) ?? '--';
        $deadlineFieldLabel = $type === 'customer' ? 'Customer End Date' : 'End Date';

        $makeTimelineResult = function (
            int $percentage,
            string $color,
            string $label,
            string $displayText,
            string $tooltip,
            bool $isAvailable,
            int $remainingDays = 0,
            int $overdueDays = 0,
            int $earlyDays = 0,
            int $lateDays = 0
        ) use ($start, $deadline, $actualCompletionDate, $comparisonDate, $isCompleted, $startLabel, $endLabel, $dateFormat, $completionStatusName): array {
            [$barClass, $textClass] = match ($color) {
                'blue' => ['bg-blue-500', 'text-blue-600 dark:text-blue-400'],
                'orange' => ['bg-orange-400', 'text-orange-500 dark:text-orange-400'],
                'red' => ['bg-red-500', 'text-red-500 dark:text-red-400'],
                'green' => ['bg-success-300', 'text-success-400 dark:text-success-300'],
                default => ['bg-gray-300 dark:bg-darkblack-400', 'text-bgray-700 dark:text-bgray-300'],
            };

            return [
                'percentage' => $percentage,
                'color' => $color,
                'bar_class' => $barClass,
                'text_class' => $textClass,
                'label' => $label,
                'display_text' => $displayText,
                'tooltip' => $tooltip,
                'start_label' => $startLabel,
                'end_label' => $endLabel,
                'start_date' => $start?->toDateString(),
                'deadline_date' => $deadline?->toDateString(),
                'completion_date' => $actualCompletionDate?->toDateString(),
                'completion_label' => $actualCompletionDate?->format($dateFormat),
                'completion_status_name' => $completionStatusName,
                'comparison_date' => $comparisonDate?->toDateString(),
                'remaining_days' => $remainingDays,
                'overdue_days' => $overdueDays,
                'early_days' => $earlyDays,
                'late_days' => $lateDays,
                'is_completed' => $isCompleted,
                'is_available' => $isAvailable,
            ];
        };

        if (! $start) {
            return $makeTimelineResult(
                0,
                'grey',
                'No start date',
                'No start date',
                "Start Date: --\n{$deadlineFieldLabel}: {$endLabel}\nStatus: No start date",
                false
            );
        }

        if (! $deadline) {
            return $makeTimelineResult(
                0,
                'grey',
                'No deadline',
                'No deadline',
                "Start Date: {$startLabel}\n{$deadlineFieldLabel}: --\nStatus: No deadline",
                false
            );
        }

        if ($deadline->lessThan($start)) {
            return $makeTimelineResult(
                0,
                'grey',
                'Invalid dates',
                'Invalid dates',
                "Start Date: {$startLabel}\n{$deadlineFieldLabel}: {$endLabel}\nStatus: Invalid dates",
                false
            );
        }

        if ($isCompleted && ! $comparisonDate) {
            return $makeTimelineResult(
                0,
                'grey',
                'Date unavailable',
                'Date unavailable',
                "Project Status: Completed\nCompletion Date: Unavailable\nStatus: Actual completion date could not be determined from status history.",
                false
            );
        }

        if ($isCompleted && $comparisonDate->lessThan($start)) {
            $completionLabel = $comparisonDate->format($dateFormat);

            return $makeTimelineResult(
                0,
                'grey',
                'Invalid dates',
                'Invalid dates',
                "Start Date: {$startLabel}\n{$deadlineFieldLabel}: {$endLabel}\nCompleted On: {$completionLabel}\nStatus: Invalid dates",
                false
            );
        }

        if ($isCompleted) {
            $completionLabel = $comparisonDate->format($dateFormat);

            if ($comparisonDate->lessThan($deadline)) {
                $earlyDays = (int) $comparisonDate->diffInDays($deadline);
                $label = $earlyDays . ' ' . ($earlyDays === 1 ? 'day' : 'days') . ' early';

                return $makeTimelineResult(
                    100,
                    'green',
                    $label,
                    "100% · {$label}",
                    "Start Date: {$startLabel}\n{$deadlineFieldLabel}: {$endLabel}\nCompleted On: {$completionLabel}\nStatus: Completed {$label}",
                    true,
                    earlyDays: $earlyDays
                );
            }

            if ($comparisonDate->equalTo($deadline)) {
                return $makeTimelineResult(
                    100,
                    'green',
                    'On time',
                    '100% · On time',
                    "Start Date: {$startLabel}\n{$deadlineFieldLabel}: {$endLabel}\nCompleted On: {$completionLabel}\nStatus: Completed on time",
                    true
                );
            }

            $lateDays = (int) $deadline->diffInDays($comparisonDate);
            $label = $lateDays . ' ' . ($lateDays === 1 ? 'day' : 'days') . ' late';

            return $makeTimelineResult(
                100,
                'red',
                $label,
                "100% · {$label}",
                "Start Date: {$startLabel}\n{$deadlineFieldLabel}: {$endLabel}\nCompleted On: {$completionLabel}\nStatus: Completed {$label}",
                true,
                lateDays: $lateDays
            );
        }

        // Non-completed project
        if ($comparisonDate->lessThan($start)) {
            return $makeTimelineResult(
                0,
                'grey',
                'Not started',
                '0% · Not started',
                "Start Date: {$startLabel}\n{$deadlineFieldLabel}: {$endLabel}\nElapsed Timeline: 0%\nStatus: Not started",
                true
            );
        }

        if ($comparisonDate->greaterThan($deadline)) {
            $overdueDays = (int) $deadline->diffInDays($comparisonDate);
            $label = $overdueDays . ' ' . ($overdueDays === 1 ? 'day' : 'days') . ' overdue';

            return $makeTimelineResult(
                100,
                'red',
                $label,
                "100% · {$label}",
                "Start Date: {$startLabel}\n{$deadlineFieldLabel}: {$endLabel}\nElapsed Timeline: 100%\nStatus: {$label}",
                true,
                overdueDays: $overdueDays
            );
        }

        $withinDeadlineColor = ($type === 'customer' && $internalDeadlineExceeded) ? 'orange' : 'blue';

        if ($comparisonDate->equalTo($deadline)) {
            return $makeTimelineResult(
                100,
                $withinDeadlineColor,
                'Due today',
                '100% · Due today',
                "Start Date: {$startLabel}\n{$deadlineFieldLabel}: {$endLabel}\nElapsed Timeline: 100%\nStatus: Due today",
                true
            );
        }

        $totalDays = max((int) $start->diffInDays($deadline), 1);
        $elapsedDays = (int) $start->diffInDays($comparisonDate);
        $percentage = (int) round(($elapsedDays / $totalDays) * 100);
        if ($percentage >= 100) {
            $percentage = 99;
        }
        $percentage = max($percentage, 0);

        $remainingDays = (int) $comparisonDate->diffInDays($deadline);
        $label = $remainingDays . ' ' . ($remainingDays === 1 ? 'day' : 'days') . ' left';

        return $makeTimelineResult(
            $percentage,
            $withinDeadlineColor,
            $label,
            "{$percentage}% · {$label}",
            "Start Date: {$startLabel}\n{$deadlineFieldLabel}: {$endLabel}\nElapsed Timeline: {$percentage}%\nStatus: {$label}",
            true,
            remainingDays: $remainingDays
        );
    }

    private function resolveHistoryAddedAt(?string $date): ?Carbon
    {
        if (blank($date)) {
            return null;
        }

        $trimmed = trim($date);
        $timezone = (string) config('constants.timezone', config('app.timezone', 'UTC'));
        $appFormat = (string) config('constants.date_format', 'Y-m-d');

        foreach (array_unique([$appFormat, 'Y-m-d']) as $format) {
            if ($format === '') {
                continue;
            }

            try {
                $parsed = Carbon::createFromFormat('!' . $format, $trimmed, $timezone);
                if ($parsed && $parsed->format($format) === $trimmed) {
                    return $parsed
                        ->setTimeFrom(now($timezone))
                        ->timezone((string) config('app.timezone', 'UTC'));
                }
            } catch (\Throwable) {
                // Try next supported format.
            }
        }

        return Carbon::parse($trimmed, $timezone)->setTimeFrom(now($timezone));
    }

    private function defaultAgileMilestoneStatusId(): ?int
    {
        return AgileMilestoneStatus::query()
            ->where('is_default', true)
            ->value('id');
    }

    private function defaultAgileSprintStatusId(): ?int
    {
        return AgileSprintStatus::query()
            ->where('is_default', true)
            ->value('id');
    }

    private function nextProjectMilestoneOrder(Project $project): int
    {
        return ((int) $project->projectMilestones()->max('sort_order')) + 1;
    }

    private function nextProjectSprintOrder(ProjectMilestone $milestone): int
    {
        return ((int) $milestone->projectSprints()->max('sort_order')) + 1;
    }

    private function ensureAgileProject(Project $project): void
    {
        if (! $project->is_agile) {
            throw new InvalidArgumentException('Backlog records are only available for agile projects.');
        }
    }

    private function ensureProjectMilestoneBelongsToProject(Project $project, ProjectMilestone $milestone): void
    {
        if ((int) $milestone->project_id !== (int) $project->id) {
            throw new InvalidArgumentException('The provided project milestone does not belong to the given project.');
        }
    }

    public function getLatestProjectStatusChangeDate(Project $project): ?Carbon
    {
        $latestDate = $project->statusHistories()
            ->reorderDesc('added_at')
            ->orderByDesc('id')
            ->value('added_at');

        return $this->convertStoredTimestampToConfigTimezone($latestDate)?->startOfDay();
    }

    public function getLatestProjectStageChangeDate(Project $project): ?Carbon
    {
        $latestDate = $project->stageHistories()
            ->reorderDesc('added_at')
            ->orderByDesc('id')
            ->value('added_at');

        return $this->convertStoredTimestampToConfigTimezone($latestDate)?->startOfDay();
    }

    public function convertStoredTimestampToConfigTimezone(string|Carbon|null $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse($value, 'UTC')->timezone(config('constants.timezone'));
        } catch (\Throwable) {
            try {
                return Carbon::parse($value, config('constants.timezone'))->timezone(config('constants.timezone'));
            } catch (\Throwable) {
                return null;
            }
        }
    }

    public function getDeleteSummary(Project $project): array
    {
        $taskIdsQuery = $project->tasks()->select('id');

        return [
            'is_agile' => $project->is_agile,
            'milestones_count' => $project->projectMilestones()->count(),
            'sprints_count' => $project->projectSprints()->count(),
            'tasks_count' => $project->tasks()->count(),
            'sub_tasks_count' => $project->tasks()->whereNotNull('parent_task_id')->count(),
            'active_tasks_count' => $project->tasks()->whereHas('status', function ($query) {
                $query->where('type', TaskStatus::TYPE_ACTIVE);
            })->count(),
            'running_timers_count' => TaskTimeLog::whereIn('task_id', $taskIdsQuery)->whereNull('ended_at')->count(),
            'pending_requests_count' => $project->tasks()->where('request_status', Task::REQUEST_PENDING)->count(),
            'scope_files_count' => $project->attachments()->where('category', 'scope_files')->count(),
        ];
    }

    /**
     * Get default notification preferences for a project.
     * 
     * @param  Project  $project
     */
    public function getNotificationDefaultsForProject(Project $project): void
    {
        $notifications = config('project_constants.project_notification_types', []);

        foreach ($notifications as $key => $value) {
            // Find a default matching the project's flow first.
            $default = ProjectNotificationDefault::query()
                ->where('setting_key', $key)
                ->whereJsonContains('conditions->project_flow', $project->project_flow)
                ->first();

            // If no flow-specific default exists, use the general default (conditions = []).
            if (!$default) {
                $default = ProjectNotificationDefault::query()
                    ->where('setting_key', $key)
                    ->first();
            }

            // Use false only when no matching default exists.
            $isEnabled = data_get($default?->setting_value, 'is_enabled', false);

            ProjectNotificationPreference::create([
                'project_id' => $project->id,
                'notification_type' => $key,
                'is_enabled' => $isEnabled,
            ]);
        }
    }

    public const TASK_GROUPS_PER_PAGE = 5;
    public const TASKS_PER_GROUP_PAGE = 5;

    public function getMatchingRootTaskIds(Project $project, string $search): array
    {
        $search = trim($search);
        if ($search === '') {
            return [];
        }

        $matchingTasks = Task::query()
            ->where('project_id', $project->id)
            ->accessibleBy(auth()->user())
            ->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            })
            ->get(['id', 'parent_task_id']);

        if ($matchingTasks->isEmpty()) {
            return [];
        }

        $rootIds = $matchingTasks->whereNull('parent_task_id')->pluck('id')->all();
        $childParentIds = $matchingTasks->whereNotNull('parent_task_id')->pluck('parent_task_id')->unique()->filter()->all();

        while (!empty($childParentIds)) {
            $parents = Task::query()
                ->where('project_id', $project->id)
                ->whereIn('id', $childParentIds)
                ->get(['id', 'parent_task_id']);

            $childParentIds = [];
            foreach ($parents as $p) {
                if ($p->parent_task_id === null) {
                    $rootIds[] = $p->id;
                } else {
                    $childParentIds[] = $p->parent_task_id;
                }
            }
        }

        return array_values(array_unique($rootIds));
    }

    public function getTasksTabViewData(Project $project, ?string $preferredGroupKey = null, ?string $search = null): array
    {
        $search = filled($search) ? trim((string) $search) : null;
        $isLinearFlow = $project->project_flow === 'linear';
        $taskGroupViewData = $this->getInitialTaskGroupViewData($project, $preferredGroupKey, $search);
        $taskGroups = $taskGroupViewData['taskGroups'];

        $projectMilestones = $isLinearFlow ? collect() : ProjectMilestone::query()
            ->where('project_id', $project->id)
            ->orderForDisplay()
            ->get(['id', 'name', 'is_backlog', 'is_system']);

        $projectSprints = $isLinearFlow ? collect() : ProjectSprint::query()
            ->where('project_id', $project->id)
            ->with(['projectMilestone:id,name'])
            ->orderForDisplay()
            ->get(['id', 'project_milestone_id', 'name', 'is_backlog', 'is_system']);

        $projectTimelines = ProjectTimeline::query()
            ->where('project_id', $project->id)
            ->eligibleForTaskMove()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'status']);

        $initialGroupKey = $taskGroupViewData['initialGroupKey'];
        $initialTasks = $taskGroupViewData['initialTasks'] ?? collect();
        $initialTasksPagination = $taskGroupViewData['initialTasksPagination'] ?? [
            'page' => 1,
            'next_page' => null,
            'has_more_pages' => false,
        ];

        $isDeletedProjectView = $project->trashed();
        $taskGroupsPageUrl = $isDeletedProjectView
            ? route('projects.restore.tasks.groups.index', ['id' => $project->id])
            : route('projects.tasks.groups.index', $project);

        if ($search !== null) {
            $taskGroupsPageUrl .= (str_contains($taskGroupsPageUrl, '?') ? '&' : '?') . 'search=' . urlencode($search);
        }

        return [
            'project' => $project,
            'taskGroups' => $taskGroups,
            'initialGroupKey' => $initialGroupKey,
            'initialTasks' => $initialTasks,
            'initialTasksPagination' => $initialTasksPagination,
            'totalTaskCount' => $taskGroupViewData['totalTaskCount'],
            'sprintCount' => $taskGroupViewData['sprintCount'],
            'isLinearFlow' => $isLinearFlow,
            'projectMilestones' => $projectMilestones,
            'projectSprints' => $projectSprints,
            'projectTimelines' => $projectTimelines,
            'taskGroupsPagination' => $taskGroupViewData['pagination'],
            'taskGroupsPageUrl' => $taskGroupsPageUrl,
            'search' => $search,
        ];
    }

    public function renderTasksTab(Project $project, ?string $preferredGroupKey = null, ?string $search = null): string
    {
        $viewData = $this->getTasksTabViewData($project, $preferredGroupKey, $search);

        return view('projects.partials.tabs.tasks', $viewData)->render();
    }

    public function getTasksTabResponse(Project $project, Request $request): array
    {
        $preferredGroup = $request->filled('preferred_group') ? (string) $request->input('preferred_group') : null;
        $search = $request->filled('search') ? trim((string) $request->input('search')) : null;

        $viewData = $this->getTasksTabViewData($project, $preferredGroup, $search);

        return [
            'status' => true,
            'total_count' => $viewData['totalTaskCount'],
            'sprint_count' => $viewData['sprintCount'],
            'tasks_html' => view('projects.partials.tasks.group-list', $viewData)->render(),
            'html' => view('projects.partials.tabs.tasks', $viewData)->render(),
        ];
    }

    public function getInitialTaskGroupViewData(Project $project, ?string $preferredGroupKey = null, ?string $search = null): array
    {
        $search = filled($search) ? trim((string) $search) : null;

        if ($project->project_flow === 'linear') {
            $rootTaskIds = $search !== null ? $this->getMatchingRootTaskIds($project, $search) : null;
            if ($search !== null && empty($rootTaskIds)) {
                return [
                    'taskGroups' => collect(),
                    'initialGroupKey' => null,
                    'initialTasks' => collect(),
                    'initialTasksPagination' => ['page' => 1, 'next_page' => null, 'has_more_pages' => false],
                    'totalTaskCount' => 0,
                    'sprintCount' => 0,
                    'pagination' => ['page' => 1, 'next_page' => null, 'has_more_pages' => false],
                ];
            }

            $taskGroup = $this->buildLinearTaskGroup($project, $search, $rootTaskIds);
            $taskPage = $this->getTaskGroupTaskPage($project, 'all-tasks', 1, self::TASKS_PER_GROUP_PAGE, $search, $rootTaskIds);
            $taskGroup['tasks'] = $taskPage['tasks'];
            $taskGroup['pagination'] = $taskPage['pagination'];

            return [
                'taskGroups' => collect([$taskGroup]),
                'initialGroupKey' => 'all-tasks',
                'initialTasks' => $taskPage['tasks'],
                'initialTasksPagination' => $taskPage['pagination'],
                'totalTaskCount' => $taskGroup['task_count'],
                'sprintCount' => 0,
                'pagination' => [
                    'page' => 1,
                    'next_page' => null,
                    'has_more_pages' => false,
                ],
            ];
        }

        if ($search !== null) {
            $rootTaskIds = $this->getMatchingRootTaskIds($project, $search);
            if (empty($rootTaskIds)) {
                return [
                    'taskGroups' => collect(),
                    'initialGroupKey' => null,
                    'initialTasks' => collect(),
                    'initialTasksPagination' => ['page' => 1, 'next_page' => null, 'has_more_pages' => false],
                    'totalTaskCount' => 0,
                    'sprintCount' => 0,
                    'pagination' => ['page' => 1, 'next_page' => null, 'has_more_pages' => false],
                ];
            }

            $sprintCounts = Task::query()
                ->where('project_id', $project->id)
                ->accessibleBy(auth()->user())
                ->whereIn('id', $rootTaskIds)
                ->whereNotNull('project_sprint_id')
                ->selectRaw('project_sprint_id, count(*) as count')
                ->groupBy('project_sprint_id')
                ->pluck('count', 'project_sprint_id');

            $ungroupedCount = Task::query()
                ->where('project_id', $project->id)
                ->accessibleBy(auth()->user())
                ->whereIn('id', $rootTaskIds)
                ->whereNull('project_sprint_id')
                ->count();

            $sprintIds = $sprintCounts->keys()->all();
            $projectSprints = ProjectSprint::query()
                ->where('project_id', $project->id)
                ->whereIn('id', $sprintIds)
                ->with(['projectMilestone:id,name'])
                ->orderForDisplay()
                ->get();

            $taskGroups = $projectSprints->values()->map(function (ProjectSprint $projectSprint, int $index) use ($project, $sprintCounts, $search, $rootTaskIds) {
                $group = $this->mapProjectSprintToTaskGroup($projectSprint, $index);
                $group['task_count'] = (int) ($sprintCounts[$projectSprint->id] ?? 0);
                $taskPage = $this->getTaskGroupTaskPage($project, $group['key'], 1, self::TASKS_PER_GROUP_PAGE, $search, $rootTaskIds);
                $group['tasks'] = $taskPage['tasks'];
                $group['pagination'] = $taskPage['pagination'];
                return $group;
            });

            if ($ungroupedCount > 0) {
                $ungroupedTasks = Task::query()
                    ->where('project_id', $project->id)
                    ->whereNull('project_sprint_id')
                    ->accessibleBy(auth()->user())
                    ->whereIn('id', $rootTaskIds);
                $ungroupedGroup = $this->buildUngroupedTaskGroup($ungroupedTasks, $taskGroups->isEmpty());
                $ungroupedGroup['task_count'] = $ungroupedCount;
                $taskPage = $this->getTaskGroupTaskPage($project, 'ungrouped', 1, self::TASKS_PER_GROUP_PAGE, $search, $rootTaskIds);
                $ungroupedGroup['tasks'] = $taskPage['tasks'];
                $ungroupedGroup['pagination'] = $taskPage['pagination'];
                $taskGroups->push($ungroupedGroup);
            }

            $totalTaskCount = (int) Task::query()
                ->where('project_id', $project->id)
                ->accessibleBy(auth()->user())
                ->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                })
                ->count();

            $firstGroup = $taskGroups->first();
            $initialGroupKey = $firstGroup ? $firstGroup['key'] : null;

            return [
                'taskGroups' => $taskGroups,
                'initialGroupKey' => $initialGroupKey,
                'initialTasks' => $firstGroup['tasks'] ?? collect(),
                'initialTasksPagination' => $firstGroup['pagination'] ?? ['page' => 1, 'next_page' => null, 'has_more_pages' => false],
                'totalTaskCount' => $totalTaskCount,
                'sprintCount' => $projectSprints->count(),
                'pagination' => [
                    'page' => 1,
                    'next_page' => null,
                    'has_more_pages' => false,
                ],
            ];
        }

        $perPage = self::TASK_GROUPS_PER_PAGE;
        $loadedPages = $this->resolveTaskGroupLoadedPages($project, $preferredGroupKey, $perPage);
        $sprintCount = $this->getSprintCount($project);
        $loadedSprintLimit = max($loadedPages * $perPage, $perPage);
        $taskGroups = ProjectSprint::query()
            ->where('project_id', $project->id)
            ->with(['projectMilestone:id,name'])
            ->withCount([
                'tasks' => fn($query) => $query->accessibleBy(auth()->user()),
            ])
            ->orderForDisplay()
            ->limit($loadedSprintLimit)
            ->get()
            ->values()
            ->map(fn(ProjectSprint $projectSprint, int $index) => $this->mapProjectSprintToTaskGroup(
                $projectSprint,
                $index
            ));
        $ungroupedTasks = Task::query()
            ->where('project_id', $project->id)
            ->whereNull('project_sprint_id')
            ->accessibleBy(auth()->user());
        $ungroupedCount = (clone $ungroupedTasks)->count();

        if ($ungroupedCount > 0 && $loadedSprintLimit >= $sprintCount) {
            $taskGroups->push($this->buildUngroupedTaskGroup($ungroupedTasks, $taskGroups->isEmpty()));
        }

        $initialGroupKey = $preferredGroupKey && $taskGroups->contains(fn($group) => $group['key'] === $preferredGroupKey)
            ? $preferredGroupKey
            : ($taskGroups->first()['key'] ?? null);

        $initialTaskPage = $initialGroupKey
            ? $this->getTaskGroupTaskPage($project, $initialGroupKey, 1, self::TASKS_PER_GROUP_PAGE)
            : ['tasks' => collect(), 'pagination' => ['page' => 1, 'next_page' => null, 'has_more_pages' => false]];

        $totalTaskCount = (int) Task::query()
            ->where('project_id', $project->id)
            ->accessibleBy(auth()->user())
            ->count();
        $hasMorePages = $loadedSprintLimit < $sprintCount;

        return [
            'taskGroups' => $taskGroups,
            'initialGroupKey' => $initialGroupKey,
            'initialTasks' => $initialTaskPage['tasks'],
            'initialTasksPagination' => $initialTaskPage['pagination'],
            'totalTaskCount' => $totalTaskCount,
            'sprintCount' => $sprintCount,
            'pagination' => [
                'page' => $loadedPages,
                'next_page' => $hasMorePages ? $loadedPages + 1 : null,
                'has_more_pages' => $hasMorePages,
            ],
        ];
    }

    public function buildTaskGroupTasksQuery(Project $project, string $groupKey, ?string $search = null, ?array $rootTaskIds = null)
    {
        $taskRowRelations = $this->getProjectTaskRowRelations();

        $query = Task::query()
            ->where('project_id', $project->id)
            ->accessibleBy(auth()->user())
            ->whereNull('parent_task_id')
            ->with($taskRowRelations)
            ->withCount('childTasks')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($search !== null && trim($search) !== '') {
            $ids = $rootTaskIds ?? $this->getMatchingRootTaskIds($project, $search);
            $query->whereIn('id', $ids);
        }

        if ($groupKey === 'ungrouped') {
            $query->whereNull('project_sprint_id');
        } elseif ($groupKey === 'all-tasks') {
            // Linear-flow projects display a flat task list without sprint grouping.
        } else {
            abort_unless(str_starts_with($groupKey, 'sprint-'), 404);

            $projectSprintId = (int) str_replace('sprint-', '', $groupKey);

            abort_unless(
                $project->projectSprints()->whereKey($projectSprintId)->exists(),
                404
            );

            $query->where('project_sprint_id', $projectSprintId);
        }

        return $query;
    }

    public function getTaskGroupTaskPage(Project $project, string $groupKey, int $page, int $perPage, ?string $search = null, ?array $rootTaskIds = null): array
    {
        $page = max($page, 1);
        $perPage = max($perPage, 1);
        $query = $this->buildTaskGroupTasksQuery($project, $groupKey, $search, $rootTaskIds);
        $total = (clone $query)->count();
        $lastPage = max((int) ceil($total / $perPage), 1);
        $page = min($page, $lastPage);

        $tasks = $query
            ->forPage($page, $perPage)
            ->get();
        $taskRowRelations = $this->getProjectTaskRowRelations();

        $tasks->each(function (Task $task) use ($taskRowRelations) {
            $this->loadTaskDescendantsForGroup($task, $taskRowRelations);
        });

        return [
            'tasks' => $tasks,
            'pagination' => [
                'page' => $page,
                'next_page' => $page < $lastPage ? $page + 1 : null,
                'has_more_pages' => $page < $lastPage,
                'total' => $total,
                'per_page' => $perPage,
            ],
        ];
    }

    public function findTaskGroup(Project $project, string $groupKey, ?string $search = null): ?array
    {
        if ($groupKey === 'all-tasks' && $project->project_flow === 'linear') {
            $rootTaskIds = $search !== null ? $this->getMatchingRootTaskIds($project, $search) : null;
            return $this->buildLinearTaskGroup($project, $search, $rootTaskIds);
        }

        if ($groupKey === 'ungrouped' && $project->project_flow !== 'linear') {
            $ungroupedTasks = Task::query()
                ->where('project_id', $project->id)
                ->whereNull('project_sprint_id')
                ->accessibleBy(auth()->user());

            if ($search !== null && trim($search) !== '') {
                $rootTaskIds = $this->getMatchingRootTaskIds($project, $search);
                $ungroupedTasks->whereIn('id', $rootTaskIds);
            }

            if (! (clone $ungroupedTasks)->exists()) {
                return null;
            }

            return $this->buildUngroupedTaskGroup($ungroupedTasks, false);
        }

        if (! str_starts_with($groupKey, 'sprint-')) {
            return null;
        }

        $projectSprintId = (int) str_replace('sprint-', '', $groupKey);
        $projectSprint = ProjectSprint::query()
            ->where('project_id', $project->id)
            ->with(['projectMilestone:id,name'])
            ->withCount([
                'tasks' => fn($query) => $query->accessibleBy(auth()->user()),
            ])
            ->find($projectSprintId);

        if (! $projectSprint) {
            return null;
        }

        $position = $this->getOrderedProjectSprintIds($project)
            ->search($projectSprint->id);

        $group = $this->mapProjectSprintToTaskGroup($projectSprint, max(($position === false ? 0 : $position), 0));

        if ($search !== null && trim($search) !== '') {
            $rootTaskIds = $this->getMatchingRootTaskIds($project, $search);
            $group['task_count'] = Task::query()
                ->where('project_id', $project->id)
                ->where('project_sprint_id', $projectSprintId)
                ->accessibleBy(auth()->user())
                ->whereIn('id', $rootTaskIds)
                ->count();
        }

        return $group;
    }

    public function resolveTaskGroupLoadedPages(Project $project, ?string $preferredGroupKey, int $perPage): int
    {
        if (! $preferredGroupKey || $project->project_flow === 'linear') {
            return 1;
        }

        if ($preferredGroupKey === 'ungrouped') {
            return max((int) ceil($this->getSprintCount($project) / $perPage), 1);
        }

        if (! str_starts_with($preferredGroupKey, 'sprint-')) {
            return 1;
        }

        $projectSprintId = (int) str_replace('sprint-', '', $preferredGroupKey);
        $targetSprint = ProjectSprint::query()
            ->where('project_id', $project->id)
            ->find($projectSprintId);

        if (! $targetSprint) {
            return 1;
        }

        $position = $this->getOrderedProjectSprintIds($project)
            ->search($targetSprint->id);

        return max((int) ceil((($position === false ? 0 : $position) + 1) / $perPage), 1);
    }

    public function getSprintCount(Project $project): int
    {
        return (int) ProjectSprint::query()
            ->where('project_id', $project->id)
            ->count();
    }

    public function getOrderedProjectSprintIds(Project $project): Collection
    {
        return ProjectSprint::query()
            ->where('project_id', $project->id)
            ->orderForDisplay()
            ->pluck('id')
            ->values();
    }

    public function buildLinearTaskGroup(Project $project, ?string $search = null, ?array $rootTaskIds = null): array
    {
        $allTasks = Task::query()
            ->where('project_id', $project->id)
            ->accessibleBy(auth()->user());

        if ($search !== null && trim($search) !== '') {
            $ids = $rootTaskIds ?? $this->getMatchingRootTaskIds($project, $search);
            $allTasks->whereIn('id', $ids);
        }

        $taskCount = (clone $allTasks)->count();
        $derivedSeconds = (int) (clone $allTasks)->sum('estimated_time_seconds');
        $actualSeconds = (int) (clone $allTasks)->sum('actual_time_seconds');

        $displayTimeline = $project->display_timeline;
        $timelineEstimate = $displayTimeline?->estimated_time_seconds;
        $hasEstimate = $displayTimeline !== null && $timelineEstimate !== null && (int) $timelineEstimate > 0;
        $estimatedSeconds = $timelineEstimate !== null ? (int) $timelineEstimate : null;
        $derivedColorClass = $this->resolveDerivedColorClass($estimatedSeconds, $derivedSeconds, $hasEstimate);

        return [
            'key' => 'all-tasks',
            'sprint_id' => null,
            'name' => 'All Tasks',
            'subtitle' => null,
            'accent_color' => '#3B82F6',
            'task_count' => $taskCount,
            'estimated_seconds' => $estimatedSeconds,
            'estimated_label' => $this->formatSecondsShort((int) ($estimatedSeconds ?? 0)),
            'derived_seconds' => $derivedSeconds,
            'derived_label' => $this->formatSecondsShort($derivedSeconds),
            'actual_seconds' => $actualSeconds,
            'actual_label' => $this->formatSecondsShort($actualSeconds),
            'has_estimate' => $hasEstimate,
            'derived_color_class' => $derivedColorClass,
            'date_label' => null,
            'created_label' => null,
            'is_latest' => true,
            'is_unscheduled' => false,
            'is_linear_group' => true,
        ];
    }

    public function mapProjectSprintToTaskGroup(ProjectSprint $projectSprint, int $index): array
    {
        $sprintEstimatedSeconds = $projectSprint->estimated_time_seconds !== null
            ? (int) $projectSprint->estimated_time_seconds
            : null;
        $sprintDerivedSeconds = (int) ($projectSprint->derived_time_seconds ?? 0);
        $sprintActualSeconds = (int) ($projectSprint->actual_time_seconds ?? 0);
        $hasEstimate = $sprintEstimatedSeconds !== null && $sprintEstimatedSeconds > 0;
        $derivedColorClass = $this->resolveDerivedColorClass($sprintEstimatedSeconds, $sprintDerivedSeconds, $hasEstimate);

        return [
            'key' => 'sprint-' . $projectSprint->id,
            'sprint_id' => $projectSprint->id,
            'name' => $projectSprint->name,
            'subtitle' => $projectSprint->projectMilestone?->name,
            'accent_color' => $projectSprint->color ?: '#D1D5DB',
            'task_count' => (int) $projectSprint->tasks_count,
            'estimated_seconds' => $sprintEstimatedSeconds,
            'estimated_label' => $this->formatSecondsShort((int) ($sprintEstimatedSeconds ?? 0)),
            'derived_seconds' => $sprintDerivedSeconds,
            'derived_label' => $this->formatSecondsShort($sprintDerivedSeconds),
            'actual_seconds' => $sprintActualSeconds,
            'actual_label' => $this->formatSecondsShort($sprintActualSeconds),
            'has_estimate' => $hasEstimate,
            'derived_color_class' => $derivedColorClass,
            'date_label' => $this->formatDateRange($projectSprint->start_date, $projectSprint->end_date),
            'created_label' => $projectSprint->created_at
                ? AppServiceProvider::formatAppDate($projectSprint->created_at)
                : null,
            'is_latest' => $index === 0,
            'is_unscheduled' => false,
            'is_linear_group' => false,
        ];
    }

    public function buildUngroupedTaskGroup($ungroupedTasks, bool $isLatest): array
    {
        $ungroupedEstimatedSeconds = (int) (clone $ungroupedTasks)->sum('estimated_time_seconds');
        $ungroupedDerivedSeconds = (int) (clone $ungroupedTasks)->sum('derived_time_seconds');
        $ungroupedActualSeconds = (int) (clone $ungroupedTasks)->sum('actual_time_seconds');
        $hasEstimate = $ungroupedEstimatedSeconds > 0;
        $derivedColorClass = $this->resolveDerivedColorClass($ungroupedEstimatedSeconds, $ungroupedDerivedSeconds, $hasEstimate);

        return [
            'key' => 'ungrouped',
            'sprint_id' => null,
            'name' => 'Unscheduled Tasks',
            'subtitle' => 'Tasks without a sprint',
            'accent_color' => '#94A3B8',
            'task_count' => (clone $ungroupedTasks)->count(),
            'estimated_seconds' => $ungroupedEstimatedSeconds,
            'estimated_label' => $this->formatSecondsShort($ungroupedEstimatedSeconds),
            'derived_seconds' => $ungroupedDerivedSeconds,
            'derived_label' => $this->formatSecondsShort($ungroupedDerivedSeconds),
            'actual_seconds' => $ungroupedActualSeconds,
            'actual_label' => $this->formatSecondsShort($ungroupedActualSeconds),
            'has_estimate' => $hasEstimate,
            'derived_color_class' => $derivedColorClass,
            'date_label' => 'No sprint dates',
            'created_label' => null,
            'is_latest' => $isLatest,
            'is_unscheduled' => true,
            'is_linear_group' => false,
        ];
    }

    public function resolveDerivedColorClass(?int $estimatedSeconds, int $derivedSeconds, bool $hasEstimate): string
    {
        if (! $hasEstimate || $estimatedSeconds === null || $estimatedSeconds <= 0) {
            return '';
        }

        return $derivedSeconds > $estimatedSeconds
            ? 'text-error-300 dark:text-red-400'
            : 'text-success-400 dark:text-success-300';
    }

    public function loadTaskDescendantsForGroup(Task $task, array $taskRowRelations): void
    {
        if ((int) ($task->child_tasks_count ?? 0) <= 0) {
            $task->setRelation('childTasks', collect());

            return;
        }

        $task->load([
            'childTasks' => fn($query) => $query
                ->with($taskRowRelations)
                ->withCount('childTasks')
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
        ]);

        $task->childTasks->each(function (Task $childTask) use ($taskRowRelations) {
            $this->loadTaskDescendantsForGroup($childTask, $taskRowRelations);
        });
    }

    public function getProjectTaskRowRelations(): array
    {
        return [
            'currentAssignee.primaryAttachment',
            'status',
            'taskType:id,name,code,color',
            'taskMode:id,name,code,color',
            'tags',
            'projectMilestone:id,name,is_backlog,is_system',
            'projectSprint:id,name,project_milestone_id,is_backlog,is_system',
            'projectTimeline:id,name',
            'parentTask:id,name',
        ];
    }

    public function formatSecondsShort(int $seconds): string
    {
        $totalSeconds = max(0, $seconds);

        if ($totalSeconds === 0) {
            return '0h';
        }

        $hours = floor($totalSeconds / 3600);
        $minutes = floor(($totalSeconds % 3600) / 60);

        if ($hours === 0) {
            return $minutes . 'm';
        }

        if ($minutes === 0) {
            return $hours . 'h';
        }

        return $hours . 'h ' . $minutes . 'm';
    }

    public function formatDateRange($startDate, $endDate): string
    {
        if ($startDate && $endDate) {
            return AppServiceProvider::formatAppDate($startDate) . ' - ' . AppServiceProvider::formatAppDate($endDate);
        }

        if ($startDate) {
            return 'Starts ' . AppServiceProvider::formatAppDate($startDate);
        }

        if ($endDate) {
            return 'Ends ' . AppServiceProvider::formatAppDate($endDate);
        }

        return 'No sprint dates';
    }

    /**
     * Update a project's Customer Portal public visibility and dispatch notifications after commit.
     */
    public function updateVisibility(Project $project, bool $isPublic): Project
    {
        return DB::transaction(function () use ($project, $isPublic): Project {
            $locked = Project::query()->whereKey($project->getKey())->lockForUpdate()->firstOrFail();
            $before = $this->captureAccessibilityState($locked);

            if ((bool) $locked->is_public === $isPublic) {
                return $locked;
            }

            $maxActivityIdBefore = $this->latestProjectActivityId((int) $locked->id) ?? 0;
            $locked->update(['is_public' => $isPublic]);
            $freshProject = $locked->fresh();

            if ($freshProject) {
                $after = $this->captureAccessibilityState($freshProject);
                $activityId = $this->findPublicationActivityId((int) $freshProject->id, $maxActivityIdBefore);

                $this->dispatchCustomerPortalNotification(
                    (int) $freshProject->id,
                    CustomerNotification::TYPE_PROJECT_PUBLISHED,
                    fn(CustomerProjectNotificationService $service) => $service->notifyForTransition(
                        $freshProject,
                        $before,
                        $after,
                        $activityId
                    )
                );
            }

            return $freshProject ?? $locked;
        });
    }

    /**
     * Capture the customer-accessibility state of a project for transition evaluation.
     *
     * @return array{customer_id: ?int, is_public: bool, is_active: bool, is_system: bool, status_id: ?int}
     */
    public function captureAccessibilityState(Project $project): array
    {
        return [
            'customer_id' => $project->customer_id !== null ? (int) $project->customer_id : null,
            'is_public' => (bool) $project->is_public,
            'is_active' => (bool) $project->is_active,
            'is_system' => (bool) $project->is_system,
            'status_id' => $project->status_id !== null ? (int) $project->status_id : null,
        ];
    }

    /**
     * Retrieve the latest activity log ID recorded for the given project.
     */
    public function latestProjectActivityId(int $projectId): ?int
    {
        $id = Activity::query()
            ->where('subject_type', Project::class)
            ->where('subject_id', $projectId)
            ->latest('id')
            ->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * Locate the exact activity log ID created for an accessibility/ownership update
     * after the given baseline activity ID.
     */
    public function findPublicationActivityId(int $projectId, int $afterActivityId = 0): ?int
    {
        $activities = Activity::query()
            ->where('subject_type', Project::class)
            ->where('subject_id', $projectId)
            ->where('event', 'updated')
            ->where('id', '>', $afterActivityId)
            ->orderBy('id')
            ->get(['id', 'properties']);

        foreach ($activities as $activity) {
            $attributes = data_get($activity->properties, 'attributes', []);
            if (
                is_array($attributes)
                && (
                    array_key_exists('is_public', $attributes)
                    || array_key_exists('is_active', $attributes)
                    || array_key_exists('customer_id', $attributes)
                )
            ) {
                return (int) $activity->id;
            }
        }

        return null;
    }

    /**
     * Safely resolve and execute Customer Portal project notification callbacks after commit.
     */
    public function dispatchCustomerPortalNotification(int $projectId, string $notificationType, callable $callback): void
    {
        DB::afterCommit(function () use ($projectId, $notificationType, $callback): void {
            try {
                $service = app(CustomerProjectNotificationService::class);
                $callback($service);
            } catch (\Throwable $exception) {
                Log::error('Customer portal project notification callback failed.', [
                    'project_id' => $projectId,
                    'type' => $notificationType,
                    'exception_class' => $exception::class,
                ]);
            }
        });
    }
}
