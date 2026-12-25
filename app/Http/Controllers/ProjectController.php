<?php

namespace App\Http\Controllers;

use App\Exports\ProjectExport;
use App\Http\Controllers\Concerns\BuildsProjectActivityQueries;
use App\Http\Requests\ProjectCommentRequest;
use App\Http\Requests\ProjectFileRequest;
use App\Http\Requests\ProjectNoteRequest;
use App\Http\Requests\ProjectPaymentStatusRequest;
use App\Http\Requests\ProjectRequest;
use App\Models\AgileMilestone;
use App\Models\AgileMilestoneStatus;
use App\Models\AgileSprint;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Meeting;
use App\Models\MeetingStatus;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\ProjectMilestone;
use App\Models\ProjectNote;
use App\Models\ProjectNotificationPreference;
use App\Models\ProjectSprint;
use App\Models\ProjectStatus;
use App\Models\ServiceType;
use App\Models\StageTemplate;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\AttachmentService;
use App\Services\ProjectAnalyticsService;
use App\Services\ProjectPaymentServices;
use App\Services\ProjectServices;
use App\Services\ProjectSetupCompletionService;
use App\Services\ProjectSmoViewService;
use App\Services\ProjectStageRoadmapService;
use App\Services\TaskFormService;
use App\Services\UserService;
use App\Traits\ProjectHeaderTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProjectController extends Controller
{
    use BuildsProjectActivityQueries, ProjectHeaderTrait;

    protected string $pageTitle;
    protected ProjectPaymentServices $projectPaymentService;
    protected ProjectServices $projectServices;
    protected ProjectAnalyticsService $analyticsService;

    public function __construct(ProjectPaymentServices $projectPaymentService, ProjectServices $projectServices, ProjectAnalyticsService $analyticsService)
    {
        $this->projectPaymentService = $projectPaymentService;
        $this->projectServices = $projectServices;
        $this->analyticsService = $analyticsService;

        $this->pageTitle = 'Project Management';
        view()->share(['pageTitle' => $this->pageTitle]);
    }

    public function index(Request $request, ProjectServices $service, ProjectSetupCompletionService $setupCompletionService)
    {
        session(['projects_return_url' => $request->fullUrl()]);

        $perPage = $request->input(
            'per_page',
            config('constants.per_page_count')
        );

        $projects = Project::accessibleBy(auth()->user(), true)
            ->with(['customer.profileGrade', 'technologies', 'parentProject', 'projectTimelines', 'serviceTypes.serviceGroup'])
            ->filter($request->all())
            ->sort($request->all())
            ->orderBy('projects.id', 'desc')
            ->paginate($perPage)
            ->withQueryString();


        $setupCompletions = $setupCompletionService->calculateForCollection($projects->getCollection());

        $projects->getCollection()->transform(function ($project) use ($service, $setupCompletions) {
            $project->task_progress = $service->getTaskProgress($project);
            $project->setup_completion = $setupCompletions->get($project->id);

            return $project;
        });

        $customers = Customer::active()->get();

        $statuses = ProjectStatus::active()
            ->orderBy('sort_order', 'asc')
            ->get();

        $priorities = config('project_constants.project_priorities');

        $types = config('project_constants.project_flows');

        // Project categories for the category tabs
        $projectCategories = ProjectCategory::orderBy('name', 'asc')->get();

        $serviceTypes = ServiceType::active()
            ->with('serviceGroup')
            ->orderBy('sort_order', 'asc')
            ->get();

        $stageTemplates = StageTemplate::query()
            ->active()
            ->whereHas('items')
            ->with(['items.projectStage'])
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $defaultStageTemplateId = $stageTemplates->firstWhere('is_default', true)?->id;

        return view('projects.index', compact(
            'projects',
            'perPage',
            'customers',
            'statuses',
            'priorities',
            'types',
            'projectCategories',
            'serviceTypes',
            'stageTemplates',
            'defaultStageTemplateId'
        ));
    }

    public function export(Request $request): BinaryFileResponse
    {
        $user = auth()->user();

        if (! $user || ! $user->can('project.export')) {
            abort(403);
        }

        $projects = Project::accessibleBy($user, true)
            ->with([
                'customer.profileGrade',
                'technologies',
                'parentProject',
                'projectTimelines',
                'serviceTypes',
                'projectStatus',
                'projectStage',
                'salesPerson',
            ])
            ->filter($request->all())
            ->sort($request->all())
            ->orderBy('projects.id', 'desc')
            ->get();

        $timestamp = now((string) config('constants.timezone', config('app.timezone')))->format('Y-m-d_His');
        $fileName = 'projects-export_' . $timestamp . '.xlsx';

        return Excel::download(
            new ProjectExport($projects, $request->all()),
            $fileName
        );
    }

    public function store(ProjectRequest $request, ProjectServices $service)
    {
        $project = $service->create($request->validated());

        return response()->json([
            'status' => true,
            'message' => 'Project created successfully.',
            'redirect_url' => route('projects.edit', $project->id),
        ], Response::HTTP_OK);
    }

    public function edit(Project $project, TaskFormService $taskFormService)
    {
        $project->load(['technologies', 'parentProject', 'projectTimelines', 'serviceTypes']);

        $taskCreateData = [];

        if (auth()->user()?->can('task.create')) {
            $taskCreateDependencies = $taskFormService->getInitialDependencies();
            $taskCreateDependencies['projects'] = $taskFormService->buildDependencies($project)['projects'];

            $taskCreateData = [
                ...$taskFormService->getCreateData(auth()->user()),
                'taskCreateDependencies' => $taskCreateDependencies,
            ];
        }

        return view('projects.detail-page', array_merge([
            'project' => $project,
            'projectActivitiesCount' => $this->getProjectActivitiesQuery($project)->count(),
            'projectCommentsCount' => $project->comments()->count(),
        ], $this->getProjectHeaderData($project), $taskCreateData));
    }

    public function activityModal(Project $project): JsonResponse
    {
        $activities = $this->getProjectActivitiesQuery($project)
            ->with([
                'subject',
                'causer' => function (MorphTo $morphTo) {
                    $morphTo->morphWith([
                        User::class => ['primaryAttachment'],
                    ]);
                },
            ])
            ->latest()
            ->limit(20)
            ->get();

        return response()->json([
            'success' => true,
            'html' => view('projects.partials.modals.activity-content', [
                'project' => $project,
                'activities' => $activities,
                'viewAllUrl' => route('activity.log', ['project_id' => $project->id]),
            ])->render(),
        ], Response::HTTP_OK);
    }

    public function commentsModal(Project $project): JsonResponse
    {
        $comments = $this->getRecentProjectComments($project);
        $totalComments = $project->comments()->count();

        return response()->json([
            'success' => true,
            'html' => view('projects.partials.modals.comments-content', [
                'project' => $project,
                'comments' => $comments,
                'totalComments' => $totalComments,
            ])->render(),
        ], Response::HTTP_OK);
    }

    public function storeComment(ProjectCommentRequest $request, Project $project): JsonResponse
    {
        $project->comments()->create([
            'user_id' => auth()->id(),
            'comment' => $request->validated()['comment'],
        ]);

        $comments = $this->getRecentProjectComments($project);
        $totalComments = $project->comments()->count();

        return response()->json([
            'success' => true,
            'message' => 'Comment added successfully.',
            'count' => $totalComments,
            'html' => view('projects.partials.modals.comments-content', [
                'project' => $project,
                'comments' => $comments,
                'totalComments' => $totalComments,
            ])->render(),
        ], Response::HTTP_OK);
    }

    public function tab(Request $request, Project $project, string $tab, ProjectServices $service)
    {
        $allowedTabs = [
            'overview',
            'milestones',
            'tasks',
            'team',
            'scope',
            'notes',
            'checklists',
            'meetings',
            'tickets',
            'history',
            'hosting',
            'timelines',
            'settings',
            'payments',
            'smo',
        ];
        abort_unless(in_array($tab, $allowedTabs, true), Response::HTTP_NOT_FOUND);

        if ($tab === 'tasks' && $request->ajax() && $request->boolean('tasks_only')) {
            return response()->json($service->getTasksTabResponse($project, $request));
        }

        return response()->json([
            'status' => true,
            'tab' => $tab,
            'html' => $this->renderTab($project, $tab, $service, $request),
        ], Response::HTTP_OK);
    }

    public function update(ProjectRequest $request, Project $project, ProjectServices $service)
    {
        if ($project->is_system) {
            return response()->json([
                'success' => false,
                'status' => false,
                'message' => 'System projects cannot be edited.',
            ], Response::HTTP_FORBIDDEN);
        }

        $project = $service->update($project, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Project updated successfully.',
            'project' => $project,
            'project_header' => $this->renderProjectHeader($project, $service),
        ], Response::HTTP_OK);
    }

    public function updateProjectStatus(Request $request, Project $project, ProjectServices $service)
    {
        if ($project->is_system) {
            return response()->json([
                'success' => false,
                'message' => 'System projects cannot be edited.',
            ], Response::HTTP_FORBIDDEN);
        }

        $latestStatusChangeDate = $service->getLatestProjectStatusChangeDate($project);
        $validator = Validator::make($request->all(), [
            'status_id' => 'required|exists:project_statuses,id',
            'change_date' => 'required|string',
            'remarks' => 'nullable|string|max:150',
        ]);
        $this->applyProjectChangeDateValidation($validator, $request->input('change_date'), $latestStatusChangeDate);
        $validated = $validator->validate();

        $project = $service->updateStatus(
            $project,
            (int) $validated['status_id'],
            $this->parseProjectChangeDate($validated['change_date'])?->toDateString() ?? $validated['change_date'],
            $validated['remarks'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Project status updated successfully.',
            'project_header' => $this->renderProjectHeader($project, $service),
            'overview_roadmap' => $this->renderOverviewRoadmap($project),
            'history_tab' => $this->renderHistoryTab($project),
        ], Response::HTTP_OK);
    }

    public function updateProjectStage(Request $request, Project $project, ProjectServices $service)
    {
        if ($project->is_system) {
            return response()->json([
                'success' => false,
                'message' => 'System projects cannot be edited.',
            ], Response::HTTP_FORBIDDEN);
        }

        if (! $this->hasAssignedStageTemplate($project)) {
            return response()->json([
                'success' => false,
                'message' => 'Stage cannot be changed because no stage template is assigned to this project.',
                'errors' => [
                    'project_stage_id' => ['Stage cannot be changed because no stage template is assigned to this project.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $request->merge([
            'project_stage_id' => $request->filled('project_stage_id') ? $request->input('project_stage_id') : null,
        ]);

        $latestStageChangeDate = $service->getLatestProjectStageChangeDate($project);
        $validator = Validator::make($request->all(), [
            'project_stage_id' => 'nullable|exists:project_stages,id',
            'change_date' => 'required|string',
            'remarks' => 'nullable|string|max:150',
        ]);
        $this->applyProjectChangeDateValidation($validator, $request->input('change_date'), $latestStageChangeDate);
        $validated = $validator->validate();

        $project = $service->updateStage(
            $project,
            isset($validated['project_stage_id']) ? (int) $validated['project_stage_id'] : null,
            $this->parseProjectChangeDate($validated['change_date'])?->toDateString() ?? $validated['change_date'],
            $validated['remarks'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Project stage updated successfully.',
            'project_header' => $this->renderProjectHeader($project, $service),
            'overview_roadmap' => $this->renderOverviewRoadmap($project),
            'history_tab' => $this->renderHistoryTab($project),
        ], Response::HTTP_OK);
    }

    public function storeNote(ProjectNoteRequest $request, Project $project, ProjectServices $service)
    {
        $service->createNote($project, $request->validated());
        $projectNotes = $this->getPaginatedProjectNotes($project, 1);

        return response()->json([
            'success' => true,
            'message' => 'Note added successfully.',
            'html' => view('projects.partials.project-notes-list', [
                'projectNotes' => $projectNotes,
                'canRemove' => auth()->user()->can('project.remove_notes_files'),
                'canCreate' => auth()->user()->can('project.add_notes_files'),
                'isDeletedProjectView' => $project->trashed(),
            ])->render(),
            'current_page' => $projectNotes->currentPage(),
        ], Response::HTTP_OK);
    }

    public function editNote(Project $project, ProjectNote $note): JsonResponse
    {
        abort_unless((int) $note->project_id === (int) $project->id, Response::HTTP_NOT_FOUND);
        abort_unless((int) $note->added_by === (int) auth()->id(), Response::HTTP_FORBIDDEN, 'You can only edit notes created by you.');
        abort_if($project->trashed(), Response::HTTP_FORBIDDEN, 'Cannot edit notes on a deleted project.');

        $note->load('attachments');

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $note->id,
                'description' => $note->description,
                'attachments' => $note->attachments->map(function ($attachment) {
                    $ext = strtolower(pathinfo($attachment->original_name, PATHINFO_EXTENSION));
                    $isImage = in_array($ext, ['jpg', 'jpeg', 'png']);

                    return [
                        'id' => $attachment->id,
                        'original_name' => $attachment->original_name,
                        'file_size' => $attachment->file_size,
                        'file_type' => $attachment->file_type,
                        'is_image' => $isImage,
                        'url' => $attachment->file_path ? route('attachments.view', $attachment) : null,
                    ];
                })->values(),
            ],
        ], Response::HTTP_OK);
    }

    public function updateNote(ProjectNoteRequest $request, Project $project, ProjectNote $note, ProjectServices $service): JsonResponse
    {
        abort_unless((int) $note->project_id === (int) $project->id, Response::HTTP_NOT_FOUND);
        abort_unless((int) $note->added_by === (int) auth()->id(), Response::HTTP_FORBIDDEN, 'You can only edit notes created by you.');
        abort_if($project->trashed(), Response::HTTP_FORBIDDEN, 'Cannot edit notes on a deleted project.');

        $service->updateNote($note, $request->validated());
        $currentPage = (int) $request->input('notes_page', 1);
        $projectNotes = $this->getPaginatedProjectNotes($project, $currentPage);

        return response()->json([
            'success' => true,
            'message' => 'Note updated successfully.',
            'html' => view('projects.partials.project-notes-list', [
                'projectNotes' => $projectNotes,
                'canRemove' => auth()->user()->can('project.remove_notes_files'),
                'canCreate' => auth()->user()->can('project.add_notes_files'),
                'isDeletedProjectView' => $project->trashed(),
            ])->render(),
            'current_page' => $projectNotes->currentPage(),
        ], Response::HTTP_OK);
    }

    public function deleteNote(Request $request, Project $project, ProjectNote $note, AttachmentService $attachmentService)
    {
        abort_unless($note->project_id === $project->id, Response::HTTP_NOT_FOUND);

        $attachmentService->delete($note->attachments);
        $note->delete();
        $projectNotes = $this->getPaginatedProjectNotes($project, (int) $request->input('notes_page', 1));

        return response()->json([
            'success' => true,
            'message' => 'Note deleted successfully.',
            'html' => view('projects.partials.project-notes-list', [
                'projectNotes' => $projectNotes,
                'canRemove' => auth()->user()->can('project.remove_notes_files'),
                'canCreate' => auth()->user()->can('project.add_notes_files'),
                'isDeletedProjectView' => $project->trashed(),
            ])->render(),
            'current_page' => $projectNotes->currentPage(),
        ], Response::HTTP_OK);
    }

    public function deleteNoteAttachment(Request $request, Project $project, ProjectNote $note, Attachment $attachment, AttachmentService $attachmentService)
    {
        abort_unless($note->project_id === $project->id, Response::HTTP_NOT_FOUND);
        abort_unless(
            $attachment->link_type === ProjectNote::class && (int) $attachment->link_id === (int) $note->id,
            Response::HTTP_NOT_FOUND
        );

        $attachmentService->delete(collect([$attachment]));
        $projectNotes = $this->getPaginatedProjectNotes($project, (int) $request->input('notes_page', 1));

        return response()->json([
            'success' => true,
            'message' => 'File removed successfully.',
            'html' => view('projects.partials.project-notes-list', [
                'projectNotes' => $projectNotes,
                'canRemove' => auth()->user()->can('project.remove_notes_files'),
                'canCreate' => auth()->user()->can('project.add_notes_files'),
                'isDeletedProjectView' => $project->trashed(),
            ])->render(),
            'current_page' => $projectNotes->currentPage(),
        ], Response::HTTP_OK);
    }

    public function uploadScopeFile(ProjectFileRequest $request, Project $project, ProjectServices $service)
    {
        $attachments = $service->uploadFile($project, $request->validated(), Project::CAT_SCOPEFILES);

        $html = [];
        foreach ($attachments as $file) {
            $file->load('addedBy');
            $html[] = view('projects.partials.file-item', ['file' => $file])->render();
        }

        return response()->json([
            'success' => true,
            'message' => 'Files uploaded successfully',
            'html' => $html
        ], Response::HTTP_OK);
    }

    public function deleteScopeFile(Project $project, int $fileId, AttachmentService $attachmentService)
    {
        $attachment = $project->scopeFiles()->where('attachments.id', $fileId)->get();
        if ($attachment->isNotEmpty()) {
            $attachmentService->delete($attachment);
        }

        return response()->json([
            'success' => true,
            'message' => 'File deleted successfully.',
        ], Response::HTTP_OK);
    }

    public function deleteSummary(Project $project): JsonResponse
    {
        if ($project->is_system) {
            return response()->json([
                'success' => false,
                'message' => 'System projects cannot be deleted.',
            ], Response::HTTP_FORBIDDEN);
        }

        $summary = $this->projectServices->getDeleteSummary($project);

        $html = view('projects.partials.delete-modal', [
            'project' => $project,
            'summary' => $summary,
        ])->render();

        return response()->json([
            'success' => true,
            'html' => $html,
            'has_running_timers' => ($summary['running_timers_count'] ?? 0) > 0,
        ], Response::HTTP_OK);
    }

    public function destroy(Project $project)
    {
        if ($project->is_system) {
            if (request()->wantsJson() || request()->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'System projects cannot be deleted.',
                ], Response::HTTP_FORBIDDEN);
            }

            return redirect()
                ->back()
                ->with('error', 'System projects cannot be deleted.');
        }

        $summary = $this->projectServices->getDeleteSummary($project);

        if (($summary['running_timers_count'] ?? 0) > 0) {
            if (request()->wantsJson() || request()->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete project because there is a running timer on a task.'
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            return redirect()
                ->back()
                ->with('error', 'Cannot delete project because there is a running timer on a task.');
        }

        $project->delete();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Project deleted successfully.',
                'redirect_url' => route('projects.index')
            ], Response::HTTP_OK);
        }

        return redirect()
            ->route('projects.index')
            ->with('success', 'Project deleted successfully.');
    }

    public function toggleStatus(Request $request)
    {
        $project = Project::findOrFail($request->id);
        if ($project->is_system) {
            return response()->json([
                'success' => false,
                'message' => 'System projects cannot be edited.',
            ], Response::HTTP_FORBIDDEN);
        }

        $project->is_active = !$project->is_active;
        $project->save();

        return response()->json([
            'success' => true,
            'is_active' => $project->is_active,
            'message' => 'Status updated successfully'
        ], Response::HTTP_OK);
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
            ->withPath(route('projects.edit', $project))
            ->withQueryString();
    }

    private function renderTab(Project $project, string $tab, ProjectServices $service, Request $request): string
    {
        return match ($tab) {
            'overview' => $this->renderOverviewTab($project),
            'milestones' => $this->renderMilestonesTab($project),
            'tasks' => $service->renderTasksTab(
                $project,
                $request->filled('preferred_group') ? (string) $request->input('preferred_group') : null,
                $request->filled('search') ? (string) $request->input('search') : null
            ),
            'team' => $this->renderTeamTab($project),
            'scope' => $this->renderScopeTab($project),
            'notes' => $this->renderNotesTab($project, $request),
            'meetings' => $this->renderMeetingsTab($project),
            'tickets' => app(\App\Http\Controllers\ProjectTicketController::class)->renderTicketsTab($project, $request),
            'history' => $this->renderHistoryTab($project),
            'hosting' => app(\App\Http\Controllers\ProjectHostingController::class)->renderHostingTab($project),
            'timelines' => $this->renderTimelinesTab($project),
            'settings' => $this->renderSettingsTab($project),
            'payments' => app(ProjectPaymentController::class)->renderPaymentsTab($project),
            'checklists' => app(ProjectChecklistController::class)->renderChecklistsTab($project),
            'smo' => $this->renderSmoTab($project),
            default => abort(Response::HTTP_NOT_FOUND),
        };
    }

    private function renderOverviewTab(Project $project): string
    {
        $timelineProgressbars = $this->analyticsService->getTimelineProgressbars($project);
        $taskStatusOverview = $this->analyticsService->getTaskStatusOverview($project);
        $taskAssigneeOverview = $this->analyticsService->getTaskAssigneeOverview($project);
        $milestoneBurnupChart = $this->analyticsService->getMilestoneBurnupChartData($project);

        return view('projects.partials.tabs.overview', array_merge([
            'project' => $project,
            'timelineProgressbars' => $timelineProgressbars,
            'taskStatusOverview' => $taskStatusOverview,
            'taskAssigneeOverview' => $taskAssigneeOverview,
            'milestoneBurnupChart' => $milestoneBurnupChart,
            'totalTaskCount' => $taskStatusOverview->sum('count'),
        ], $this->getOverviewRoadmapData($project)))->render();
    }

    private function getOverviewRoadmapData(Project $project): array
    {
        $roadmapService = app(ProjectStageRoadmapService::class);
        $roadmapProgress = $roadmapService->getRoadmapProgress($project);

        $canChangeProjectStage = !$project->trashed()
            && !$project->is_system
            && $this->hasAssignedStageTemplate($project)
            && (auth()->user()?->can('project.edit') ?? false);

        $stageChangeMinDate = $this->projectServices->getLatestProjectStageChangeDate($project);
        $roadmapTransitions = [];

        if ($roadmapProgress['has_roadmap'] && $canChangeProjectStage) {
            foreach ($roadmapProgress['stages'] as $stage) {
                $stageId = (int) $stage['project_stage_id'];
                if ($project->project_stage_id !== null && (int) $project->project_stage_id === $stageId) {
                    continue;
                }

                $roadmapTransitions[$stageId] = $roadmapService->analyzeTransition($project, $stageId);
            }
        }

        return [
            'roadmapProgress' => $roadmapProgress,
            'roadmapTransitions' => $roadmapTransitions,
            'canChangeProjectStage' => $canChangeProjectStage,
            'projectStageUpdateUrl' => route('projects.updateProjectStage', $project),
            'stageChangeMinDate' => $stageChangeMinDate?->toDateString(),
            'stageChangeMinDateLabel' => $stageChangeMinDate ? AppServiceProvider::formatAppDate($stageChangeMinDate) : null,
        ];
    }

    private function renderOverviewRoadmap(Project $project): string
    {
        $data = $this->getOverviewRoadmapData($project);
        if (! ($data['roadmapProgress']['has_roadmap'] ?? false)) {
            return '';
        }

        return view('projects.partials.tabs.overview-stage-roadmap', array_merge([
            'project' => $project,
        ], $data))->render();
    }

    private function getRecentProjectComments(Project $project, int $limit = 10): Collection
    {
        return $project->comments()
            ->with('user.primaryAttachment')
            ->latest()
            ->limit($limit)
            ->get()
            ->sortBy('created_at')
            ->values();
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
        $agileSprintGroups = \App\Models\SprintGroup::active()->with(['agileSprints' => function ($q) {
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
        $trashedProjectSprintsByMilestone = ProjectSprint::onlyTrashed()
            ->where('project_id', $project->id)
            ->orderByDesc('deleted_at')
            ->get()
            ->groupBy('project_milestone_id');

        return view('projects.partials.tabs.milestones', compact(
            'project',
            'projectMilestones',
            'agileMilestones',
            'agileSprints',
            'agileSprintGroups',
            'agileMilestoneStatuses',
            'assignableUsers',
            'trashedProjectMilestones',
            'trashedProjectSprintsByMilestone'
        ))->render();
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

        $users = app(UserService::class)
            ->getAccessibleUsers(auth()->user(), [], $salesPersonIds)
            ->reject(fn($user) => in_array((int) $user->id, $existingMemberIds, true))
            ->values();

        $projectRoles = config('project_constants.project_roles');

        return view('projects.partials.tabs.team', compact('project', 'users', 'projectRoles'))->render();
    }

    private function renderScopeTab(Project $project): string
    {
        $relations = ['scopeFiles.addedBy'];
        $showExternalScope = auth()->user()?->can('project.external_scope') ?? false;

        if ($showExternalScope) {
            $relations[] = 'externalScopeFiles.addedBy';
        }

        $project->load($relations);

        return view('projects.partials.tabs.scope', compact('project', 'showExternalScope'))->render();
    }

    private function renderNotesTab(Project $project, Request $request): string
    {
        $projectNotes = $this->getPaginatedProjectNotes($project, (int) $request->input('notes_page', 1));

        $canRemove = !$project->trashed() && auth()->user()->can('project.remove_notes_files');
        $canCreate = !$project->trashed() && auth()->user()->can('project.add_notes_files');
        $isDeletedProjectView = $project->trashed();

        if ($request->ajax() && ($request->boolean('notes_only') || $request->header('X-Project-Notes-Pagination') || $request->input('view') === 'list')) {
            return view('projects.partials.project-notes-list', compact('projectNotes', 'canRemove', 'canCreate', 'isDeletedProjectView'))->render();
        }

        return view('projects.partials.tabs.notes', compact('project', 'projectNotes', 'canRemove', 'canCreate', 'isDeletedProjectView'))->render();
    }

    public function renderMeetingsTab(Project $project): string
    {
        $authUser = auth()->user();
        $perPage = 4;
        $timezone = config('constants.timezone');
        $now = now()->setTimezone($timezone);

        $rescheduledStatusId = MeetingStatus::query()
            ->where('code', MeetingStatus::STATUS_RESCHEDULED)
            ->value('id');

        $upcomingPaginator = Meeting::query()
            ->where('project_id', $project->id)
            ->when($authUser, fn($q) => $q->accessibleBy($authUser))
            ->with([
                'meetingType',
                'meetingLocation',
                'meetingStatus',
                'organizer',
                'participants.user',
                'attachments',
            ])
            ->where('start_at', '>=', $now)
            ->when($rescheduledStatusId, function (Builder $q) use ($rescheduledStatusId) {
                $q->where('meeting_status_id', '!=', $rescheduledStatusId);
            }, function (Builder $q) {
                $q->whereDoesntHave('meetingStatus', fn($sq) => $sq->where('code', MeetingStatus::STATUS_RESCHEDULED));
            })
            ->orderBy('start_at', 'asc')
            ->paginate($perPage, ['*'], 'upcoming_page', 1);

        $pastPaginator = Meeting::query()
            ->where('project_id', $project->id)
            ->when($authUser, fn($q) => $q->accessibleBy($authUser))
            ->with([
                'meetingType',
                'meetingLocation',
                'meetingStatus',
                'organizer',
                'participants.user',
                'attachments',
            ])
            ->where(function (Builder $q) use ($now, $rescheduledStatusId) {
                $q->where('start_at', '<', $now);
                if ($rescheduledStatusId) {
                    $q->orWhere('meeting_status_id', $rescheduledStatusId);
                } else {
                    $q->orWhereHas('meetingStatus', fn($sq) => $sq->where('code', MeetingStatus::STATUS_RESCHEDULED));
                }
            })
            ->orderBy('start_at', 'desc')
            ->paginate($perPage, ['*'], 'past_page', 1);

        $upcomingPagination = [
            'page' => $upcomingPaginator->currentPage(),
            'next_page' => $upcomingPaginator->hasMorePages() ? 2 : null,
            'has_more_pages' => $upcomingPaginator->hasMorePages(),
            'total' => $upcomingPaginator->total(),
        ];

        $pastPagination = [
            'page' => $pastPaginator->currentPage(),
            'next_page' => $pastPaginator->hasMorePages() ? 2 : null,
            'has_more_pages' => $pastPaginator->hasMorePages(),
            'total' => $pastPaginator->total(),
        ];

        return view('projects.partials.tabs.meetings', [
            'project' => $project,
            'upcomingMeetings' => $upcomingPaginator->items(),
            'upcomingPagination' => $upcomingPagination,
            'pastMeetings' => $pastPaginator->items(),
            'pastPagination' => $pastPagination,
        ])->render();
    }

    public function meetingGroup(Request $request, Project $project, string $group): JsonResponse
    {
        $authUser = auth()->user();
        if (! $authUser || (! $authUser->is_super_admin && ! $authUser->can('view', $project))) {
            return response()->json([
                'status' => false,
                'message' => 'You are not authorized to access this project.',
            ], Response::HTTP_FORBIDDEN);
        }

        abort_unless(in_array($group, ['upcoming', 'past'], true), Response::HTTP_NOT_FOUND);

        $page = max((int) $request->integer('page', 1), 1);
        $perPage = 4;
        $now = now()->setTimezone(config('constants.timezone'));

        $rescheduledStatusId = MeetingStatus::query()
            ->where('code', MeetingStatus::STATUS_RESCHEDULED)
            ->value('id');

        $query = Meeting::query()
            ->where('project_id', $project->id)
            ->when($authUser, fn($q) => $q->accessibleBy($authUser))
            ->with([
                'meetingType',
                'meetingLocation',
                'meetingStatus',
                'organizer',
                'participants.user',
                'attachments',
            ]);

        if ($group === 'upcoming') {
            $query->where('start_at', '>=', $now)
                ->when($rescheduledStatusId, function (Builder $q) use ($rescheduledStatusId) {
                    $q->where('meeting_status_id', '!=', $rescheduledStatusId);
                }, function (Builder $q) {
                    $q->whereDoesntHave('meetingStatus', fn($sq) => $sq->where('code', MeetingStatus::STATUS_RESCHEDULED));
                })
                ->orderBy('start_at', 'asc');
        } else {
            $query->where(function (Builder $q) use ($now, $rescheduledStatusId) {
                $q->where('start_at', '<', $now);
                if ($rescheduledStatusId) {
                    $q->orWhere('meeting_status_id', $rescheduledStatusId);
                } else {
                    $q->orWhereHas('meetingStatus', fn($sq) => $sq->where('code', MeetingStatus::STATUS_RESCHEDULED));
                }
            })->orderBy('start_at', 'desc');
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $pagination = [
            'page' => $paginator->currentPage(),
            'next_page' => $paginator->hasMorePages() ? $paginator->currentPage() + 1 : null,
            'has_more_pages' => $paginator->hasMorePages(),
            'total' => $paginator->total(),
        ];

        return response()->json([
            'status' => true,
            'group' => $group,
            'items_html' => view('projects.partials.meetings.meeting-rows', [
                'project' => $project,
                'groupKey' => $group,
                'meetings' => $paginator->items(),
                'showEmptyState' => false,
            ])->render(),
            'pagination' => $pagination,
        ], Response::HTTP_OK);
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

        // Project Tracking
        $projectTrackings = $project->trackings()
            ->with([
                'attachments',
                'attachments.addedBy:id,name',
            ])
            ->latest('date')
            ->latest('id')
            ->get();

        $currentStatus = [
            'label' => $project->projectStatus?->name ?? 'No Status',
            'color' => $project->projectStatus?->color ?: '#CBD5E1',
        ];

        $currentStage = [
            'label' => $project->projectStage?->name ?? 'Not Started',
            'color' => $project->projectStage?->color ?: '#CBD5E1',
        ];

        $showTimelineHistory = $project->projectTimelines()->where('status', '!=', \App\Models\ProjectTimeline::STATUS_CANCELLED)->count() > 1;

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

        $showStageHistory = $this->hasAssignedStageTemplate($project) || $stageHistory->isNotEmpty();

        return view('projects.partials.tabs.history', compact(
            'project',
            'statusHistory',
            'stageHistory',
            'currentStatus',
            'currentStage',
            'projectTrackings',
            'timelineHistory',
            'showTimelineHistory',
            'showStageHistory'
        ))->render();
    }

    private function hasAssignedStageTemplate(Project $project): bool
    {
        return $project->stage_template_id !== null
            || ($project->relationLoaded('stageRoadmaps')
                ? $project->stageRoadmaps->isNotEmpty()
                : $project->stageRoadmaps()->exists());
    }

    public function renderTimelinesTab(Project $project): string
    {
        return view('projects.partials.tabs.timelines', compact('project'))->render();
    }

    private function renderSettingsTab(Project $project): string
    {
        $notificationTypes = config('project_constants.project_notification_types', []);
        $preferences = $project->notificationPreferences()
            ->get()
            ->keyBy('notification_type');

        $roadmapService = app(ProjectStageRoadmapService::class);
        $stageTemplates = StageTemplate::query()
            ->active()
            ->whereHas('items')
            ->with(['items.projectStage'])
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $currentRoadmap = $roadmapService->getProjectRoadmap($project);
        $canChangeStageTemplate = $roadmapService->canReplaceTemplate($project);

        return view('projects.partials.tabs.settings', compact(
            'project',
            'notificationTypes',
            'preferences',
            'stageTemplates',
            'currentRoadmap',
            'canChangeStageTemplate'
        ))->render();
    }

    public function updateStageTemplateSettings(Request $request, Project $project, ProjectStageRoadmapService $roadmapService): JsonResponse
    {
        if ($project->is_system) {
            return response()->json([
                'success' => false,
                'message' => 'System projects cannot be edited.',
            ], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'stage_template_id' => ['required', 'integer', 'exists:stage_templates,id'],
        ], [
            'stage_template_id.required' => 'Please select a stage template.',
            'stage_template_id.integer' => 'The selected stage template is invalid.',
            'stage_template_id.exists' => 'The selected stage template is invalid.',
        ]);

        $roadmapService->replaceTemplate($project, (int) $validated['stage_template_id']);

        $freshProject = $project->fresh(['stageTemplate', 'stageRoadmaps']);

        return response()->json([
            'success' => true,
            'message' => 'Stage template updated successfully.',
            'stage_template_id' => $freshProject->stage_template_id,
            'stage_template_name' => $freshProject->stage_template_name,
            'settings_tab' => $this->renderSettingsTab($freshProject),
        ], Response::HTTP_OK);
    }

    public function updateNotificationSettings(Request $request, Project $project, ProjectServices $projectServices): JsonResponse
    {
        $notificationTypes = config('project_constants.project_notification_types', []);
        $notifications = $request->input('notifications', []);

        foreach ($notificationTypes as $typeKey => $label) {
            $isEnabled = filter_var($notifications[$typeKey] ?? false, FILTER_VALIDATE_BOOLEAN);

            ProjectNotificationPreference::updateOrCreate(
                [
                    'project_id' => $project->id,
                    'notification_type' => $typeKey,
                ],
                [
                    'is_enabled' => $isEnabled,
                ]
            );
        }

        if ($request->has('is_public')) {
            $isPublic = filter_var($request->input('is_public'), FILTER_VALIDATE_BOOLEAN);
            $project = $projectServices->updateVisibility($project, $isPublic);
        }

        return response()->json([
            'success' => true,
            'message' => 'Notification settings updated successfully.',
            'notifications' => $project->notificationPreferences()->pluck('is_enabled', 'notification_type'),
            'is_public' => (bool) $project->is_public,
        ], Response::HTTP_OK);
    }

    private function applyProjectChangeDateValidation($validator, ?string $changeDate, ?Carbon $minimumDate): void
    {
        if (blank($changeDate)) {
            return;
        }

        $validator->after(function ($validator) use ($changeDate, $minimumDate) {
            $submittedDate = $this->parseProjectChangeDate($changeDate);

            if (! $submittedDate) {
                $validator->errors()->add(
                    'change_date',
                    'The change date field must be a valid date.'
                );

                return;
            }

            if ($minimumDate && $submittedDate->lt($minimumDate)) {
                $validator->errors()->add(
                    'change_date',
                    'The change date must be on or after ' . AppServiceProvider::formatAppDate($minimumDate) . '.'
                );
            }
        });
    }

    private function parseProjectChangeDate(?string $changeDate): ?Carbon
    {
        if (blank($changeDate)) {
            return null;
        }

        $trimmed = trim($changeDate);
        $timezone = (string) config('constants.timezone', config('app.timezone', 'UTC'));
        $appFormat = (string) config('constants.date_format', 'Y-m-d');

        foreach (array_unique([$appFormat, 'Y-m-d']) as $format) {
            if ($format === '') {
                continue;
            }

            try {
                $parsed = Carbon::createFromFormat('!' . $format, $trimmed, $timezone);
                if ($parsed && $parsed->format($format) === $trimmed) {
                    return $parsed->startOfDay();
                }
            } catch (\Throwable) {
                // Try next supported format.
            }
        }

        return null;
    }

    public function updateProjectPaymentStatus(ProjectPaymentStatusRequest $request, Project $project, ProjectServices $service): JsonResponse
    {
        $validated = $request->validated();
        if (!$project->is_linear) {
            return response()->json([
                'success' => false,
                'message' => 'Project payment status can not be updated for non-linear flow project.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $service->createPayment($project, $validated);
        $project = $project->fresh();

        return response()->json([
            'success' => true,
            'message' => 'Project payment status updated successfully.',
            'project_header' => $this->renderProjectHeader($project, $service),
        ], Response::HTTP_OK);
    }

    public function taskCreateDependencies(Request $request, Project $project, TaskFormService $taskFormService): JsonResponse
    {
        $user = $request->user();

        $isAccessible = Project::query()->accessibleBy($user)->where('id', $project->id)->exists();
        if (! $isAccessible) {
            return response()->json([
                'status' => false,
                'message' => 'You are not authorized to access this project.',
            ], Response::HTTP_FORBIDDEN);
        }

        $dependencies = $taskFormService->getProjectDependencies($project);

        return response()->json([
            'status' => true,
            'data' => $dependencies,
        ]);
    }

    public function searchProjects(Request $request, TaskFormService $taskFormService): JsonResponse
    {
        $query = $request->input('q', '');
        $excludeId = $request->input('exclude_id') ?: $request->input('exclude_project_id');
        $user = $request->user();

        $projects = $taskFormService->searchProjects($user, $query, $excludeId ? (int) $excludeId : null);

        return response()->json($projects->map(fn(Project $p) => [
            'id' => $p->id,
            'value' => (string) $p->id,
            'name' => $p->name,
            'text' => $p->name,
            'subtype' => $p->project_code ?: '--',
            'project_code' => $p->project_code ?: '--',
        ]));
    }

    /**
     * Function to render the SMO tab.
     *
     * @param Project $project
     * @return string
     */
    private function renderSmoTab(Project $project): string
    {
        abort_if($project->trashed(), 404);

        abort_unless(
            auth()->user()->can('project_smo.view'),
            403
        );

        return app(ProjectSmoViewService::class)
            ->render($project);
    }
}
