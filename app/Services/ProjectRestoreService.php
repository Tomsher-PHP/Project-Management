<?php

namespace App\Services;

use App\Http\Controllers\Concerns\BuildsProjectActivityQueries;
use App\Http\Controllers\ProjectChecklistController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectHostingController;
use App\Http\Controllers\ProjectPaymentController;
use App\Http\Controllers\ProjectTaskController;
use App\Models\AgileMilestone;
use App\Models\AgileMilestoneStatus;
use App\Models\AgileSprint;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectSprint;
use App\Models\ProjectTimeline;
use App\Models\SprintGroup;
use App\Traits\ProjectHeaderTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class ProjectRestoreService
{
    use BuildsProjectActivityQueries;
    use ProjectHeaderTrait;

    protected ProjectPaymentServices $projectPaymentService;
    protected ProjectServices $projectServices;
    protected ProjectAnalyticsService $analyticsService;
    protected UserService $userService;

    public function __construct(
        ProjectPaymentServices $projectPaymentService,
        ProjectServices $projectServices,
        ProjectAnalyticsService $analyticsService,
        UserService $userService
    ) {
        $this->projectPaymentService = $projectPaymentService;
        $this->projectServices = $projectServices;
        $this->analyticsService = $analyticsService;
        $this->userService = $userService;
    }

    /**
     * Get paginated soft-deleted projects.
     *
     * @param int $perPage
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getDeletedProjects($perPage = 10)
    {
        $query = Project::onlyTrashed()
            ->accessibleBy(auth()->user())
            ->filter(request()->all())
            ->with(['customer.profileGrade', 'addedBy', 'teamLeader']);

        if (request()->filled('sort_by')) {
            $query->sort(request()->all());
        } else {
            $query->orderByDesc('deleted_at');
        }

        return $query->paginate($perPage)
            ->withQueryString();
    }

    public function findDeletedProjectOrFail(int $id): Project
    {
        return Project::withTrashed()->findOrFail($id);
    }

    public function assertDeletedProject(Project $project): void
    {
        abort_unless($project->trashed(), 404);
    }

    public function getDeletedProjectDetailData(Project $project): array
    {
        $this->assertDeletedProject($project);

        return array_merge([
            'project' => $project,
            'projectActivitiesCount' => $this->getProjectActivitiesQuery($project)->count(),
            'projectCommentsCount' => $project->comments()->count(),
        ], $this->getProjectHeaderData($project));
    }

    public function renderDeletedProjectTab(Project $project, string $tab, Request $request): string
    {
        $this->assertDeletedProject($project);

        return match ($tab) {
            'overview' => $this->renderOverviewTab($project),
            'milestones' => $this->renderMilestonesTab($project),
            'tasks' => app(ProjectTaskController::class)->renderTasksTab($project),
            'team' => $this->renderTeamTab($project),
            'scope' => $this->renderScopeTab($project),
            'notes' => $this->renderNotesTab($project, $request),
            'meetings' => $this->renderMeetingsTab($project),
            'history' => $this->renderHistoryTab($project),
            'hosting' => $this->renderHostingTab($project, $request),
            'timelines' => app(ProjectController::class)->renderTimelinesTab($project),
            'settings' => $this->renderSettingsTab($project),
            'payments' => app(ProjectPaymentController::class)->renderPaymentsTab($project),
            'checklists' => app(ProjectChecklistController::class)->renderChecklistsTab($project),
            default => abort(404),
        };
    }

    public function getRecentProjectComments(Project $project, int $limit = 10): Collection
    {
        $this->assertDeletedProject($project);

        return $project->comments()
            ->with('user.primaryAttachment')
            ->latest()
            ->limit($limit)
            ->get()
            ->sortBy('created_at')
            ->values();
    }

    /**
     * Validate whether a deleted project can be restored.
     *
     * @param Project $project
     * @return array
     */
    public function validateRestore(Project $project): array
    {
        // 1. Customer Check: Block if related customer is deleted/missing
        if ($project->customer_id) {
            $customerExists = Customer::withTrashed()->where('id', $project->customer_id)->exists();
            if (!$customerExists) {
                return [
                    'can_restore' => false,
                    'message' => 'Cannot restore this project because the related customer is deleted or missing. Restore the customer first.',
                ];
            }
        }

        // 2. Project Code uniqueness (since project_code unique constraint exists)
        if ($project->project_code) {
            $codeInUse = Project::where('project_code', $project->project_code)->exists();
            if ($codeInUse) {
                return [
                    'can_restore' => false,
                    'message' => 'Cannot restore this project because another active project already uses the same project code.',
                ];
            }
        }

        return [
            'can_restore' => true,
            'message' => null,
        ];
    }

    /**
     * Bulk restore soft-deleted projects.
     *
     * @param array $projectIds
     * @return array
     */
    public function bulkRestoreProjects(array $projectIds): array
    {
        $projects = Project::onlyTrashed()
            ->whereIn('id', $projectIds)
            ->get();

        if ($projects->isEmpty()) {
            return [
                'selected_count' => 0,
                'restored_count' => 0,
                'failed_count' => 0,
                'failed_details' => [],
            ];
        }

        $restoredCount = 0;
        $failedCount = 0;
        $failedDetails = [];

        foreach ($projects as $project) {
            $validation = $this->validateRestore($project);

            if (!$validation['can_restore']) {
                $failedCount++;
                $failedDetails[] = "Project '{$project->name}': {$validation['message']}";
                continue;
            }

            // Restore ONLY the project
            $project->restore();
            $restoredCount++;
        }

        return [
            'selected_count' => $projects->count(),
            'restored_count' => $restoredCount,
            'failed_count' => $failedCount,
            'failed_details' => $failedDetails,
        ];
    }

    private function renderOverviewTab(Project $project): string
    {
        $timelineProgressbars = $this->analyticsService->getTimelineProgressbars($project);
        $taskStatusOverview = $this->analyticsService->getTaskStatusOverview($project);
        $taskAssigneeOverview = $this->analyticsService->getTaskAssigneeOverview($project);
        $milestoneBurnupChart = $this->analyticsService->getMilestoneBurnupChartData($project);

        return view('projects.partials.tabs.overview', [
            'project' => $project,
            'timelineProgressbars' => $timelineProgressbars,
            'taskStatusOverview' => $taskStatusOverview,
            'taskAssigneeOverview' => $taskAssigneeOverview,
            'milestoneBurnupChart' => $milestoneBurnupChart,
            'totalTaskCount' => $taskStatusOverview->sum('count'),
        ])->render();
    }

    private function renderMilestonesTab(Project $project): string
    {
        $projectMilestones = $project->projectMilestones()
            ->with([
                'addedBy',
                'updatedBy',
                'status',
                'owner',
            ])
            ->withCount('projectSprints')
            ->orderForDisplay()
            ->get();

        $agileMilestones = AgileMilestone::active()->orderBy('sort_order', 'asc')->get();
        $agileSprints = AgileSprint::active()->whereNull('sprint_group_id')->orderBy('sort_order', 'asc')->get();
        $agileSprintGroups = SprintGroup::active()->with(['agileSprints' => function ($q) {
            $q->active()->orderBy('sort_order', 'asc');
        }])->orderBy('sort_order', 'asc')->get();
        $agileMilestoneStatuses = AgileMilestoneStatus::active()->orderBy('sort_order', 'asc')->get();
        $assignableUsers = $project->activeMembers()
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.email']);
        $trashedProjectMilestones = ProjectMilestone::onlyTrashed()
            ->where('project_id', $project->id)
            ->orderByDesc('deleted_at')
            ->get();
        $trashedProjectSprints = ProjectSprint::onlyTrashed()
            ->where('project_id', $project->id)
            ->orderByDesc('deleted_at')
            ->get()
            ->groupBy('project_milestone_id');

        return view('projects.partials.tabs.milestones', [
            'project' => $project,
            'projectMilestones' => $projectMilestones,
            'agileMilestones' => $agileMilestones,
            'agileSprints' => $agileSprints,
            'agileSprintGroups' => $agileSprintGroups,
            'agileMilestoneStatuses' => $agileMilestoneStatuses,
            'assignableUsers' => $assignableUsers,
            'trashedProjectMilestones' => $trashedProjectMilestones,
            'trashedProjectSprintsByMilestone' => $trashedProjectSprints,
            'trashedProjectSprintsByModule' => $trashedProjectSprints,
        ])->render();
    }

    private function renderTeamTab(Project $project): string
    {
        $salesPersonIds = $project->sales_person_id ? [$project->sales_person_id] : [];
        $project->load([
            'members.details.designation',
            'members.primaryAttachment',
        ]);

        $existingMemberIds = $project->members
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        $users = $this->userService
            ->getAccessibleUsers(auth()->user(), [], $salesPersonIds)
            ->reject(fn($user) => in_array((int) $user->id, $existingMemberIds, true))
            ->values();

        $projectRoles = config('project_constants.project_roles');

        return view('projects.partials.tabs.team', compact('project', 'users', 'projectRoles'))->render();
    }

    private function renderScopeTab(Project $project): string
    {
        $project->load(['scopeFiles.addedBy']);

        return view('projects.partials.tabs.scope', compact('project'))->render();
    }

    private function renderNotesTab(Project $project, Request $request): string
    {
        $projectNotes = $this->getPaginatedProjectNotes($project, (int) $request->input('notes_page', 1));

        $canRemove = false;
        $canCreate = false;
        $isDeletedProjectView = true;

        if ($request->ajax() && ($request->boolean('notes_only') || $request->header('X-Project-Notes-Pagination') || $request->input('view') === 'list')) {
            return view('projects.partials.project-notes-list', compact('projectNotes', 'canRemove', 'canCreate', 'isDeletedProjectView'))->render();
        }

        return view('projects.partials.tabs.notes', compact('project', 'projectNotes', 'canRemove', 'canCreate', 'isDeletedProjectView'))->render();
    }

    private function renderHistoryTab(Project $project): string
    {
        $statusHistory = $project->statusHistories()
            ->with(['status', 'fromStatus', 'addedBy:id,name'])
            ->orderByDesc('added_at')
            ->get()
            ->map(function ($history) {
                return [
                    'from_label' => $history->fromStatus?->name ?? 'Start',
                    'from_color' => $history->fromStatus?->color ?: '#CBD5E1',
                    'to_label' => $history->status?->name ?? 'No Status',
                    'to_color' => $history->status?->color ?: '#CBD5E1',
                    'changed_at' => $this->projectServices->convertStoredTimestampToConfigTimezone($history->getRawOriginal('added_at')),
                    'changed_by' => $history->addedBy?->name ?? '--',
                    'remarks' => $history->remarks,
                ];
            })
            ->values();

        $stageHistory = $project->stageHistories()
            ->with(['stage', 'fromStage', 'addedBy:id,name'])
            ->orderByDesc('added_at')
            ->get()
            ->map(function ($history) {
                return [
                    'from_label' => $history->fromStage?->name ?? 'Start',
                    'from_color' => $history->fromStage?->color ?: '#CBD5E1',
                    'to_label' => $history->stage?->name ?? 'Not Started',
                    'to_color' => $history->stage?->color ?: '#CBD5E1',
                    'changed_at' => $this->projectServices->convertStoredTimestampToConfigTimezone($history->getRawOriginal('added_at')),
                    'changed_by' => $history->addedBy?->name ?? '--',
                    'remarks' => $history->remarks,
                ];
            })
            ->values();

        // Project Tracking is not fetched for deleted projects
        $projectTrackings = collect();

        $currentStatus = [
            'label' => $project->projectStatus?->name ?? 'No Status',
            'color' => $project->projectStatus?->color ?: '#CBD5E1',
        ];
        $currentStage = [
            'label' => $project->projectStage?->name ?? 'Not Started',
            'color' => $project->projectStage?->color ?: '#CBD5E1',
        ];

        $showTimelineHistory = $project->projectTimelines()->where('status', '!=', ProjectTimeline::STATUS_CANCELLED)->count() > 1;

        $timelineHistory = collect();
        if ($showTimelineHistory) {
            $timelineHistory = $project->timelineHistories()
                ->with(['addedBy:id,name', 'projectTimeline:id,name'])
                ->get()
                ->map(function ($history) {
                    return [
                        'timeline_name' => $history->projectTimeline?->name ?? 'Unknown Timeline',
                        'from_label' => $history->from_status ? ucfirst(config('project_constants.project_timeline_statuses.' . $history->from_status, 'Unknown')) : 'Start',
                        'from_color' => '#CBD5E1',
                        'to_label' => ucfirst(config('project_constants.project_timeline_statuses.' . $history->status, 'Unknown')),
                        'to_color' => '#CBD5E1',
                        'changed_at' => $this->projectServices->convertStoredTimestampToConfigTimezone($history->getRawOriginal('added_at')),
                        'changed_by' => $history->addedBy?->name ?? '--',
                        'remarks' => $history->remarks,
                    ];
                })
                ->values();
        }

        return view('projects.partials.tabs.history', compact(
            'project',
            'statusHistory',
            'stageHistory',
            'currentStatus',
            'currentStage',
            'projectTrackings',
            'timelineHistory',
            'showTimelineHistory'
        ))->render();
    }

    private function renderSettingsTab(Project $project): string
    {
        $notificationTypes = config('project_constants.project_notification_types', []);
        $preferences = $project->notificationPreferences()
            ->get()
            ->keyBy('notification_type');

        return view('projects.partials.tabs.settings', compact('project', 'notificationTypes', 'preferences'))->render();
    }

    private function renderMeetingsTab(Project $project): string
    {
        return view('projects.partials.tabs.meetings', [
            'project' => $project,
            'upcomingMeetings' => [],
            'upcomingPagination' => [
                'page' => 1,
                'next_page' => null,
                'has_more_pages' => false,
                'total' => 0,
            ],
            'pastMeetings' => [],
            'pastPagination' => [
                'page' => 1,
                'next_page' => null,
                'has_more_pages' => false,
                'total' => 0,
            ],
        ])->render();
    }

    private function renderHostingTab(Project $project, ?Request $request = null): string
    {
        abort_unless(auth()->user()?->can('project_hosting.view'), \Symfony\Component\HttpFoundation\Response::HTTP_FORBIDDEN);

        $summaryMetrics = app(ProjectHostingService::class)->calculateSummaryMetrics($project);
        $hostingRecords = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);
        $formOptions = [
            'providers' => collect(),
            'services' => collect(),
            'statuses' => collect(),
        ];
        $filterOptions = [
            'providers' => collect(),
            'services' => collect(),
            'statuses' => collect(),
        ];

        return view('projects.partials.tabs.hosting', compact(
            'project',
            'hostingRecords',
            'summaryMetrics',
            'formOptions',
            'filterOptions'
        ))->render();
    }

    private function getPaginatedProjectNotes(Project $project, int $page)
    {
        $perPage = 3;
        $total = $project->projectNotes()->count();
        $lastPage = max((int) ceil($total / $perPage), 1);
        $page = min(max($page, 1), $lastPage);

        return $project->projectNotes()
            ->with(['attachments', 'addedBy'])
            ->paginate($perPage, ['*'], 'notes_page', $page)
            ->withPath(route('projects.restore.show', $project->id))
            ->withQueryString();
    }
}
