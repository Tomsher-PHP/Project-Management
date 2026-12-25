<?php

namespace App\Http\Controllers;

use App\Exceptions\TaskTimerAlreadyRunningException;
use App\Exceptions\TaskTimerStateConflictException;
use App\Http\Requests\QuickTaskCreateRequest;
use App\Http\Requests\TaskCommentRequest;
use App\Http\Requests\TaskNoteRequest;
use App\Http\Requests\TaskQuickStoreRequest;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectSprint;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskNote;
use App\Models\TaskStatus;
use App\Models\TaskTimeLog;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\QuickTaskService;
use App\Services\Task\RunningTaskNavbarService;
use App\Services\TaskFilterService;
use App\Services\TaskFormService;
use App\Services\TaskQueryService;
use App\Services\TaskServices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;

class TaskController extends Controller
{
    private const KANBAN_STATUS_PAGE_SIZE = 5;

    protected string $pageTitle;
    protected string $filesystemDisk;

    public function __construct()
    {
        $this->pageTitle = 'Task Management';
        $this->filesystemDisk = env('FILESYSTEM_DISK', 'public');
        view()->share(['pageTitle' => $this->pageTitle]);
    }

    public function index(Request $request, TaskServices $taskServices, TaskFilterService $filterService, TaskFormService $taskFormService)
    {
        session(['tasks_return_url' => $request->fullUrl()]);

        $user = $request->user();
        $perPage = (int) $request->input('per_page', config('constants.per_page_count'));

        $baseQuery = app(TaskQueryService::class)->baseQuery($user);

        $tasks = $taskServices->getList(
            $user,
            $request->all(),
            $perPage
        );

        $filters = $filterService->getFilters($user, $baseQuery, $request);

        $formData = $taskFormService->getCreateData($user);
        $taskCreateDependencies = $taskFormService->getInitialDependencies();

        // Preload relations for all tasks in the list to avoid N+1 queries when rendering the list and task cards
        $taskRowRelations = [
            'project:id,name,project_code,project_flow,is_system,added_by,deleted_at',
            'projectTimeline:id,name',
            'projectMilestone:id,name,is_backlog,is_system',
            'projectSprint:id,project_milestone_id,name,is_backlog,is_system',
            'currentAssignee:id,name',
            'status:id,name,color,type,is_completed',
            'taskType:id,name,code,color',
            'taskMode:id,name,code,color',
        ];
        $tasks->getCollection()->load($taskRowRelations);
        $tasks->getCollection()->each(function (Task $task) use ($taskRowRelations) {
            $this->loadTaskDescendantsForList($task, $taskRowRelations);
        });

        return view('tasks.index', [
            'tasks' => $tasks,
            'perPage' => $perPage,
            'taskCreateDependencies' => $taskCreateDependencies,
            ...$filters,
            ...$formData,
        ]);
    }

    // Kanban view for tasks.
    public function kanbanView(Request $request, TaskServices $taskServices, TaskFilterService $filterService, TaskFormService $taskFormService)
    {
        $user = $request->user();
        $selectedFlowType = $user->generalSettings()->where('user_id', $user->id)->value('kanban_view') ?? 'agile';

        $baseQuery = app(TaskQueryService::class)->baseQuery($user);

        $filters = $filterService->getFilters($user, $baseQuery, $request);

        $formData = $taskFormService->getCreateData($user);

        $taskCreateProjects = $formData['taskCreateProjects'] ?? collect();
        $taskCreateDependencies = $taskFormService->getInitialDependencies();

        $boardStatuses = collect($filters['statuses'] ?? [])
            ->when(
                fn($collection) => $collection->isNotEmpty(),
                fn($collection) => $collection->where('flow_type', $selectedFlowType)
            )->values();
        $selectedKanbanSort = $taskServices->resolveKanbanSort($request->input('sort'));

        $tasksByStatus = $taskServices->getKanban(
            $user,
            $request->all(),
            $selectedFlowType,
            $boardStatuses,
            self::KANBAN_STATUS_PAGE_SIZE,
            ['sort' => $selectedKanbanSort]
        );
        $defaultStatus = $boardStatuses->first(fn($status) => (bool) $status->is_default);
        $newTaskCount = $defaultStatus
            ? (int) ($tasksByStatus[$defaultStatus->id]['total'] ?? 0)
            : 0;
        $otherFlowType = $selectedFlowType === 'agile' ? 'linear' : 'agile';
        $otherFlowNewTaskCount = $taskServices->countDefaultStatusKanbanTasks(
            $user,
            $request->all(),
            $otherFlowType
        );
        $agileNewTaskCount = $selectedFlowType === 'agile' ? $newTaskCount : $otherFlowNewTaskCount;
        $linearNewTaskCount = $selectedFlowType === 'linear' ? $newTaskCount : $otherFlowNewTaskCount;

        return view('tasks.kanban.kanban-view', array_merge([
            'tasksByStatus' => $tasksByStatus,
            'agileNewTaskCount' => $agileNewTaskCount,
            'linearNewTaskCount' => $linearNewTaskCount,
            'perPage' => $request->input('per_page'),
            'taskCreateDependencies' => $taskCreateDependencies,
            'boardStatuses' => $boardStatuses,
            'selectedFlowType' => $selectedFlowType,
            'selectedKanbanSort' => $selectedKanbanSort,
            'kanbanSortOptions' => $taskServices->getKanbanSortOptions(),
        ], $filters, $formData));
    }

    // Kanban board ajax loading
    public function kanbanMode(Request $request, TaskServices $taskServices)
    {
        $selectedFlowType = $request->input('flow', 'agile');
        $user = $request->user();

        $boardStatuses = TaskStatus::active()
            ->forFlow($selectedFlowType)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'color', 'is_default', 'is_completed']);

        $priorities = config('project_constants.task_priorities', []);

        // Update flow view
        $user->generalSettings()->update(['kanban_view' => $selectedFlowType]);

        if ($request->ajax()) {
            if ($request->filled('status_id')) {
                $statusId = (int) $request->input('status_id');
                $page = max((int) $request->input('page', 1), 1);

                $status = $boardStatuses->firstWhere('id', $statusId);
                abort_unless($status, Response::HTTP_NOT_FOUND);

                $column = $taskServices->getKanbanStatusData(
                    $user,
                    $request->all(),
                    $selectedFlowType,
                    $statusId,
                    $page,
                    self::KANBAN_STATUS_PAGE_SIZE,
                    ['sort' => $taskServices->resolveKanbanSort($request->input('sort'))]
                );

                return response()->json([
                    'status' => true,
                    'html' => view('tasks.kanban._cards', [
                        'tasks' => $column['tasks'],
                        'status' => $status,
                        'priorities' => $priorities,
                    ])->render(),
                    'hasMore' => $column['hasMore'],
                    'nextPage' => $column['nextPage'],
                    'taskIds' => $column['taskIds'],
                    'total' => $column['total'],
                ], Response::HTTP_OK);
            }

            $tasksByStatus = $taskServices->getKanban(
                $user,
                $request->all(),
                $selectedFlowType,
                $boardStatuses,
                self::KANBAN_STATUS_PAGE_SIZE,
                ['sort' => $taskServices->resolveKanbanSort($request->input('sort'))]
            );

            return view('tasks.kanban._board', compact('boardStatuses', 'tasksByStatus', 'priorities'))->render();
        }

        $tasksByStatus = $taskServices->getKanban(
            $user,
            $request->all(),
            $selectedFlowType,
            $boardStatuses,
            self::KANBAN_STATUS_PAGE_SIZE,
            ['sort' => $taskServices->resolveKanbanSort($request->input('sort'))]
        );

        return view('tasks.kanban.index', compact('boardStatuses', 'tasksByStatus', 'priorities'));
    }

    // Store newly created task with minimal required fields, used for quick create from various places in the app
    public function store(TaskQuickStoreRequest $request, TaskServices $taskServices): JsonResponse
    {
        $validated = $request->validated();
        $requestType = ($validated['request_type'] ?? 'assigned') === 'self' ? 'self' : 'assigned';

        $project = Project::query()
            ->accessibleBy($request->user())
            ->findOrFail($validated['project_id']);

        $tasks = $taskServices->createQuickTask($project, $validated);
        $firstTask = $tasks->first();
        $createdCount = $tasks->count();

        $message = $createdCount > 1
            ? "{$createdCount} tasks added successfully."
            : ($requestType === 'self'
                ? 'Task request submitted successfully.'
                : 'Task added successfully.');

        return response()->json([
            'status' => true,
            'message' => $message,
            'task_id' => $firstTask?->id,
            'created_count' => $createdCount,
            'request_type' => $firstTask?->request_type,
            'request_status' => $firstTask?->request_status,
            'project_task_group_key' => $firstTask
                ? ($project->is_linear
                    ? 'all-tasks'
                    : ($firstTask->project_sprint_id ? 'sprint-' . $firstTask->project_sprint_id : 'ungrouped'))
                : null,
        ], Response::HTTP_OK);
    }

    public function quickTaskProjects(Request $request, TaskFormService $taskFormService): JsonResponse
    {
        $projects = $taskFormService->searchQuickTaskProjects(
            $request->user(),
            $request->input('q', '')
        );

        return response()->json($projects->map(fn(Project $project) => [
            'id' => $project->id,
            'value' => (string) $project->id,
            'name' => $project->name,
            'text' => $project->name,
            'subtype' => $project->project_code ?: '--',
            'project_code' => $project->project_code ?: '--',
        ]));
    }

    public function storeQuickTask(QuickTaskCreateRequest $request, QuickTaskService $quickTaskService): JsonResponse
    {
        $validated = $request->validated();
        $startTimer = (bool) ($validated['start_timer'] ?? false);

        try {
            $result = $quickTaskService->createQuickTask(
                $request->user(),
                (int) $validated['project_id'],
                (string) $validated['name'],
                $startTimer
            );

            return response()->json([
                'status' => true,
                'message' => $startTimer
                    ? 'Task created and timer started successfully.'
                    : 'Task created successfully.',
                'task_id' => $result['task']->id,
                'timer_started' => $result['timer_started'],
                'navbar_timer' => $result['navbar_timer'],
            ], Response::HTTP_OK);
        } catch (TaskTimerAlreadyRunningException $e) {
            $restriction = $e->getRestriction();

            return response()->json([
                'status' => false,
                'message' => $restriction['message'] ?? 'Unable to start timer for this task.',
            ], $restriction['status'] ?? Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (TaskTimerStateConflictException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], Response::HTTP_CONFLICT);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage() ?: 'Unable to create quick task.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Task $task, TaskServices $taskServices)
    {
        $task = $this->loadTaskForDetail($task);
        $totalSeconds = $taskServices->getTotalTrackedSeconds($task->id, auth()->id());
        $displayData = $taskServices->getTaskDisplayData($task);

        return view('tasks.detail-page', [
            'task' => $task,
            'project' => $task->project,
            'taskActivitiesCount' => $this->getTaskActivitiesQuery($task)->count(),
            'taskCommentsCount' => $task->comments()->count(),
            'totalTrackedSeconds' => $totalSeconds,
            'tabsUrlTemplate' => route('tasks.tabs.show', ['task' => $task, 'tab' => '__TAB__']),
        ] + $displayData + $this->getTaskHeaderData($task, $taskServices));
    }

    public function activityModal(Task $task): JsonResponse
    {
        $task = $this->loadTaskForDetail($task);

        return response()->json([
            'success' => true,
            'html' => view('tasks.partials.modals.activity-content', [
                'task' => $task,
                'activities' => $this->getRecentTaskActivities($task),
                'viewAllUrl' => route('activity.log', ['task_id' => $task->id]),
            ])->render(),
        ], Response::HTTP_OK);
    }

    public function tab(Request $request, Task $task, string $tab, TaskServices $taskServices): JsonResponse
    {
        $allowedTabs = ['overview', 'scope', 'notes', 'history'];
        abort_unless(in_array($tab, $allowedTabs, true), Response::HTTP_NOT_FOUND);

        $task = $this->loadTaskForDetail($task);

        return response()->json([
            'status' => true,
            'tab' => $tab,
            'html' => $this->renderTaskTab($task, $tab, $taskServices),
        ], Response::HTTP_OK);
    }

    public function parentTaskOptions(Request $request, Task $task): JsonResponse
    {
        $task = $this->loadTaskForDetail($task);
        $project = $task->project;
        $sprintId = $request->filled('project_sprint_id') ? (int) $request->input('project_sprint_id') : null;

        $query = Task::query()
            ->where('project_id', $project->id)
            ->accessibleBy($request->user())
            ->whereKeyNot($task->id)
            ->orderBy('name')
            ->orderBy('id');

        if ($project->project_flow === 'linear' || ! $sprintId) {
            $query->whereNull('project_sprint_id');
        } else {
            abort_unless(
                ProjectSprint::query()
                    ->where('project_id', $project->id)
                    ->whereKey($sprintId)
                    ->exists(),
                Response::HTTP_NOT_FOUND
            );

            $query->where('project_sprint_id', $sprintId);
        }

        return response()->json([
            'status' => true,
            'options' => $query->get(['id', 'name', 'code'])->map(function (Task $parentTask) {
                return [
                    'value' => (string) $parentTask->id,
                    'text' => $parentTask->name,
                    'subtype' => $parentTask->code ?: 'Parent task',
                ];
            })->values(),
        ], Response::HTTP_OK);
    }

    public function quickCreateParentOptions(Request $request): JsonResponse
    {
        $projectId = $request->filled('project_id') ? (int) $request->input('project_id') : null;
        $milestoneId = $request->filled('project_milestone_id') ? (int) $request->input('project_milestone_id') : null;
        $sprintId = $request->filled('project_sprint_id') ? (int) $request->input('project_sprint_id') : null;

        abort_unless($projectId, Response::HTTP_NOT_FOUND);

        $project = Project::query()
            ->accessibleBy($request->user())
            ->findOrFail($projectId);

        $query = Task::query()
            ->where('project_id', $project->id)
            ->accessibleBy($request->user())
            ->orderBy('name')
            ->orderBy('id');

        if ($project->project_flow === 'linear') {
            $query->whereNull('project_sprint_id');
        } elseif ($sprintId) {
            abort_unless(
                ProjectSprint::query()
                    ->where('project_id', $project->id)
                    ->whereKey($sprintId)
                    ->exists(),
                Response::HTTP_NOT_FOUND
            );

            $query->where('project_sprint_id', $sprintId);
        } elseif ($milestoneId) {
            abort_unless(
                ProjectMilestone::query()
                    ->where('project_id', $project->id)
                    ->whereKey($milestoneId)
                    ->exists(),
                Response::HTTP_NOT_FOUND
            );

            $backlogSprintId = ProjectSprint::query()
                ->where('project_id', $project->id)
                ->where('project_milestone_id', $milestoneId)
                ->where('is_backlog', true)
                ->value('id');

            if (! $backlogSprintId) {
                return response()->json([
                    'status' => true,
                    'options' => [],
                ], Response::HTTP_OK);
            }

            $query->where('project_sprint_id', $backlogSprintId);
        } else {
            $backlogSprintId = ProjectSprint::query()
                ->where('project_id', $project->id)
                ->where('is_backlog', true)
                ->whereHas('projectMilestone', fn ($milestoneQuery) => $milestoneQuery->where('is_backlog', true))
                ->value('id');

            if (! $backlogSprintId) {
                return response()->json([
                    'status' => true,
                    'options' => [],
                ], Response::HTTP_OK);
            }

            $query->where('project_sprint_id', $backlogSprintId);
        }

        return response()->json([
            'status' => true,
            'options' => $query->get(['id', 'name', 'code'])->map(function (Task $parentTask) {
                return [
                    'value' => (string) $parentTask->id,
                    'text' => $parentTask->name,
                    'subtype' => $parentTask->code ?: 'Parent task',
                ];
            })->values(),
        ], Response::HTTP_OK);
    }

    public function commentsModal(Task $task): JsonResponse
    {
        $task = $this->loadTaskForDetail($task);
        $comments = $this->getRecentTaskComments($task);
        $totalComments = $task->comments()->count();

        return response()->json([
            'success' => true,
            'html' => view('tasks.partials.modals.comments-content', [
                'task' => $task,
                'comments' => $comments,
                'totalComments' => $totalComments,
            ])->render(),
        ], Response::HTTP_OK);
    }

    public function notesModal(Task $task): JsonResponse
    {
        $task = $this->loadTaskForDetail($task);

        $taskNotes = $task->taskNotes()
            ->with(['addedBy', 'attachments.addedBy'])
            ->latest()
            ->take(5)
            ->get();

        return response()->json([
            'success' => true,
            'html' => view('tasks.partials.modals.notes-content', [
                'task' => $task,
                'taskNotes' => $taskNotes,
                'viewAllUrl' => route('tasks.edit', ['task' => $task, 'tab' => 'notes']),
            ])->render(),
        ], Response::HTTP_OK);
    }

    public function storeComment(TaskCommentRequest $request, Task $task): JsonResponse
    {
        $task->comments()->create([
            'user_id' => auth()->id(),
            'comment' => $request->validated()['comment'],
        ]);

        $task = $this->loadTaskForDetail($task);
        $comments = $this->getRecentTaskComments($task);
        $totalComments = $task->comments()->count();

        return response()->json([
            'success' => true,
            'message' => 'Comment added successfully.',
            'count' => $totalComments,
            'html' => view('tasks.partials.modals.comments-content', [
                'task' => $task,
                'comments' => $comments,
                'totalComments' => $totalComments,
            ])->render(),
        ], Response::HTTP_OK);
    }

    public function updateOverviewDescription(Request $request, Task $task, TaskServices $taskServices): JsonResponse
    {
        $validated = $request->validate([
            'description' => ['nullable', 'string'],
        ]);

        if ($task->isRejectedRequest()) {
            return response()->json([
                'status' => false,
                'message' => 'Rejected tasks cannot be updated.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $task = $taskServices->updateTaskDescription($task, $validated['description'] ?? null);
        $task = $this->loadTaskForDetail($task);

        return response()->json([
            'status' => true,
            'message' => 'Description updated successfully.',
            'html' => view('tasks.partials.tabs.overview', [
                'task' => $task,
                'project' => $task->project,
            ] + $taskServices->getTaskOverviewData($task))->render(),
        ], Response::HTTP_OK);
    }

    public function storeNote(TaskNoteRequest $request, Task $task, AttachmentService $attachmentService): JsonResponse
    {
        $createdNote = null;

        DB::transaction(function () use ($task, $request, $attachmentService, &$createdNote) {
            $validated = $request->validated();

            $createdNote = $task->taskNotes()->create([
                'description' => $validated['note'] ?? $validated['description'] ?? null,
                'is_active' => true,
            ]);

            if (! empty($validated['attachments'])) {
                $projectCode = $task->project?->project_code ?: 'project';
                $taskCode = $task->code ?: ('task-' . $task->id);
                $directory = 'task_files/' . $projectCode . '/' . $taskCode . '/notes';

                foreach ($validated['attachments'] as $file) {
                    $attachmentService->upload(
                        $file,
                        $directory,
                        $createdNote,
                        $this->filesystemDisk,
                        'public',
                        false,
                        'task_note'
                    );
                }
            }
        });

        $createdNote?->load(['addedBy', 'attachments.addedBy']);
        $task = $this->loadTaskForDetail($task);
        $taskNotes = $this->getPaginatedTaskNotes($task, 1);

        return response()->json([
            'success' => true,
            'message' => 'Note added successfully.',
            'html' => view('tasks.partials.task-notes-list', [
                'task' => $task,
                'taskNotes' => $taskNotes,
                'canRemove' => auth()->user()->can('task.remove_notes_files'),
                'canCreate' => auth()->user()->can('task.add_notes_files'),
            ])->render(),
            'note_card_html' => $createdNote ? view('tasks.partials.task-note-card', [
                'task' => $task,
                'note' => $createdNote,
                'canRemove' => auth()->user()?->can('task.remove_notes_files') ?? false,
            ])->render() : '',
            'current_page' => $taskNotes->currentPage(),
        ], Response::HTTP_OK);
    }

    public function editNote(Task $task, TaskNote $note): JsonResponse
    {
        abort_unless((int) $note->task_id === (int) $task->id, Response::HTTP_NOT_FOUND);
        abort_unless((int) $note->added_by === (int) auth()->id(), Response::HTTP_FORBIDDEN, 'You can only edit notes created by you.');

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
                        'url' => rescue(fn() => $attachment->url, null, false),
                    ];
                })->values(),
            ],
        ], Response::HTTP_OK);
    }

    public function updateNote(TaskNoteRequest $request, Task $task, TaskNote $note, AttachmentService $attachmentService): JsonResponse
    {
        abort_unless((int) $note->task_id === (int) $task->id, Response::HTTP_NOT_FOUND);
        abort_unless((int) $note->added_by === (int) auth()->id(), Response::HTTP_FORBIDDEN, 'You can only edit notes created by you.');

        DB::transaction(function () use ($task, $note, $request, $attachmentService) {
            $validated = $request->validated();
            $removedAttachmentIds = $validated['removed_attachment_ids'] ?? [];

            if (!empty($removedAttachmentIds)) {
                $attachmentsToDelete = $note->attachments()
                    ->whereIn('id', $removedAttachmentIds)
                    ->get();

                if ($attachmentsToDelete->isNotEmpty()) {
                    $attachmentService->delete($attachmentsToDelete);
                }
            }

            $newAttachmentsUploaded = false;
            if (!empty($validated['attachments'])) {
                $projectCode = $task->project?->project_code ?: 'project';
                $taskCode = $task->code ?: ('task-' . $task->id);
                $directory = 'task_files/' . $projectCode . '/' . $taskCode . '/notes';

                foreach ($validated['attachments'] as $file) {
                    $attachmentService->upload(
                        $file,
                        $directory,
                        $note,
                        $this->filesystemDisk,
                        'public',
                        false,
                        'task_note'
                    );
                }
                $newAttachmentsUploaded = true;
            }

            $attachmentsChanged = !empty($removedAttachmentIds) || $newAttachmentsUploaded;
            $newDescription = $validated['description'] ?? $validated['note'] ?? null;
            $descriptionChanged = $note->description !== $newDescription;

            if ($descriptionChanged) {
                $note->description = $newDescription;
                $note->updated_by = auth()->id();
                $note->save();
            } elseif ($attachmentsChanged) {
                $note->updated_by = auth()->id();
                $note->updated_at = now();
                $note->saveQuietly();

                $activity = activity('task_notes')
                    ->performedOn($note)
                    ->causedBy(auth()->user())
                    ->withProperties([
                        'parent_type' => Task::class,
                        'parent_id' => $task->id,
                        'labels' => ['description' => 'Description'],
                        'display_attributes' => ['description' => $note->description],
                    ])
                    ->event('updated');

                if (Schema::hasColumn('activity_log', 'parent_type') && Schema::hasColumn('activity_log', 'parent_id')) {
                    $activity->tap(function ($act) use ($task) {
                        $act->parent_type = Project::class;
                        $act->parent_id = $task->project_id;
                    });
                }

                $activity->log('updated');
            }
        });

        $task = $this->loadTaskForDetail($task);
        $currentPage = (int) $request->input('notes_page', 1);
        $taskNotes = $this->getPaginatedTaskNotes($task, $currentPage);

        return response()->json([
            'success' => true,
            'message' => 'Note updated successfully.',
            'html' => view('tasks.partials.task-notes-list', [
                'task' => $task,
                'taskNotes' => $taskNotes,
                'canRemove' => auth()->user()->can('task.remove_notes_files'),
                'canCreate' => auth()->user()->can('task.add_notes_files'),
            ])->render(),
            'current_page' => $taskNotes->currentPage(),
        ], Response::HTTP_OK);
    }

    public function deleteNote(Request $request, Task $task, TaskNote $note, AttachmentService $attachmentService): JsonResponse
    {
        abort_unless($note->task_id === $task->id, Response::HTTP_NOT_FOUND);

        $attachmentService->delete($note->attachments);
        $note->delete();
        $task = $this->loadTaskForDetail($task);
        $taskNotes = $this->getPaginatedTaskNotes($task, (int) $request->input('notes_page', 1));

        return response()->json([
            'success' => true,
            'message' => 'Note deleted successfully.',
            'html' => view('tasks.partials.task-notes-list', [
                'task' => $task,
                'taskNotes' => $taskNotes,
                'canRemove' => auth()->user()->can('task.remove_notes_files'),
                'canCreate' => auth()->user()->can('task.add_notes_files'),
            ])->render(),
            'current_page' => $taskNotes->currentPage(),
        ], Response::HTTP_OK);
    }

    public function deleteNoteAttachment(Request $request, Task $task, TaskNote $note, Attachment $attachment, AttachmentService $attachmentService): JsonResponse
    {
        abort_unless($note->task_id === $task->id, Response::HTTP_NOT_FOUND);
        abort_unless(
            $attachment->link_type === TaskNote::class && (int) $attachment->link_id === (int) $note->id,
            Response::HTTP_NOT_FOUND
        );

        $attachmentService->delete(collect([$attachment]));
        $task = $this->loadTaskForDetail($task);
        $taskNotes = $this->getPaginatedTaskNotes($task, (int) $request->input('notes_page', 1));

        return response()->json([
            'success' => true,
            'message' => 'File removed successfully.',
            'html' => view('tasks.partials.task-notes-list', [
                'task' => $task,
                'taskNotes' => $taskNotes,
                'canRemove' => auth()->user()->can('task.remove_notes_files'),
                'canCreate' => auth()->user()->can('task.add_notes_files'),
            ])->render(),
            'current_page' => $taskNotes->currentPage(),
        ], Response::HTTP_OK);
    }

    private function loadTaskForDetail(Task $task): Task
    {
        $task->load([
            'project:id,name,project_code,project_flow,customer_id,is_system,added_by,deleted_at',
            'project.customer:id,name,customer_profile_grade_id',
            'projectTimeline:id,name',
            'projectMilestone:id,name',
            'projectSprint:id,name,project_milestone_id',
            'projectSprint.projectMilestone:id,name',
            'parentTask:id,name,code',
            'currentAssignee:id,name',
            'currentAssignee.primaryAttachment',
            'status:id,name,color,type,is_completed',
            'taskType:id,name,code,color',
            'taskMode:id,name,code,color',
            'tags:id,name,color',
            'addedBy:id,name',
            'updatedBy:id,name',
            'currentAssignmentLog.user:id,name',
            'activeTimeLog.user:id,name',
            'tickets' => fn($query) => $query
                ->whereNull('tickets.deleted_at')
                ->select('tickets.id', 'tickets.ticket_number', 'tickets.subject', 'tickets.project_id')
                ->orderByDesc('ticket_tasks.created_at'),
        ])->loadCount(['comments', 'taskNotes', 'taskNoteAttachments']);

        return $task;
    }

    private function loadTaskDescendantsForList(Task $task, array $taskRowRelations): void
    {
        if ((int) ($task->child_tasks_count ?? 0) <= 0) {
            $task->setRelation('childTasks', collect());

            return;
        }

        $task->load([
            'childTasks' => fn($query) => $query
                ->with($taskRowRelations)
                ->withCount('childTasks'),
        ]);

        $task->childTasks->each(function (Task $childTask) use ($taskRowRelations) {
            $this->loadTaskDescendantsForList($childTask, $taskRowRelations);
        });
    }

    private function renderTaskTab(Task $task, string $tab, TaskServices $taskServices): string
    {
        return match ($tab) {
            'overview' => view('tasks.partials.tabs.overview', [
                'task' => $task,
                'project' => $task->project,
            ] + $taskServices->getTaskOverviewData($task))->render(),
            'scope' => $this->renderTaskScopeTab($task),
            'notes' => $this->renderTaskNotesTab($task, request()),
            'history' => view('tasks.partials.tabs.history', [
                'task' => $task,
                'project' => $task->project,
            ] + $this->getTaskHistoryData($task))->render(),
            default => '',
        };
    }

    private function renderTaskNotesTab(Task $task, Request $request): string
    {
        $taskNotes = $this->getPaginatedTaskNotes($task, (int) $request->input('notes_page', 1));

        $canRemove = auth()->user()->can('task.remove_notes_files');
        $canCreate = auth()->user()->can('task.add_notes_files');

        if ($request->ajax() && ($request->boolean('notes_only') || $request->header('X-Task-Notes-Pagination') || $request->input('view') === 'list')) {
            return view('tasks.partials.task-notes-list', compact('task', 'taskNotes', 'canRemove', 'canCreate'))->render();
        }

        return view('tasks.partials.tabs.notes', compact('task', 'taskNotes', 'canRemove', 'canCreate'))->render();
    }

    private function renderTaskScopeTab(Task $task): string
    {
        $task->loadMissing('project.scopeFiles.addedBy');

        return view('tasks.partials.tabs.scope', [
            'task' => $task,
            'project' => $task->project,
        ])->render();
    }

    private function getTaskHeaderData(Task $task, TaskServices $taskServices): array
    {
        $flowType = $task->project?->project_flow;
        $user = auth()->user();

        return [
            'taskStatusOptions' => blank($flowType)
                ? collect()
                : TaskStatus::query()
                ->active()
                ->forFlow($flowType)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'color', 'is_completed']),
            'canChangeTaskStatus' => $user && $taskServices->isAllowedChangeStatus($task, $user),
            'taskStatusTransitionUrl' => route('tasks.transition-status'),
        ];
    }

    private function getTaskHistoryData(Task $task): array
    {
        $statusRows = $task->statusHistories()
            ->with([
                'status:id,name,color,type,is_completed',
                'addedBy:id,name',
            ])
            ->reorder('added_at')
            ->orderBy('id')
            ->get();

        $previousStatus = null;
        $statusHistory = $statusRows
            ->map(function ($history) use (&$previousStatus) {
                $currentStatus = [
                    'label' => $history->status?->name ?? 'No Status',
                    'color' => $history->status?->color ?: '#CBD5E1',
                ];

                $entry = [
                    'from_label' => $previousStatus['label'] ?? 'Start',
                    'from_color' => $previousStatus['color'] ?? '#CBD5E1',
                    'to_label' => $currentStatus['label'],
                    'to_color' => $currentStatus['color'],
                    'changed_at' => $history->added_at,
                    'changed_by' => $history->addedBy?->name ?? 'System',
                    'remarks' => $history->remarks,
                ];

                $previousStatus = $currentStatus;

                return $entry;
            })
            ->reverse()
            ->values();

        $timeLogs = $task->timeLogs()
            ->with([
                'user:id,name',
                'user.primaryAttachment',
                'assignmentLog.user:id,name',
                'assignmentLog.user.primaryAttachment',
            ])
            ->withExists([
                'changeRequests as has_pending_change_request' => fn($query) => $query->where('status', 'pending'),
            ])
            ->reorder('started_at', 'desc')
            ->orderByDesc('id')
            ->get();

        $assignmentHistory = $task->assignmentLogs()
            ->with([
                'user:id,name',
                'user.primaryAttachment',
                'addedBy:id,name',
                'addedBy.primaryAttachment',
                'updatedBy:id,name',
            ])
            ->reorder('assigned_from', 'desc')
            ->orderByDesc('id')
            ->get();

        return [
            'statusHistory' => $statusHistory,
            'timeLogs' => $timeLogs,
            'assignmentHistory' => $assignmentHistory,
            'currentStatus' => [
                'label' => $task->status?->name ?? 'No Status',
                'color' => $task->status?->color ?: '#CBD5E1',
            ],
            'currentAssignee' => $task->currentAssignee?->name ?? 'Unassigned',
            'currentAssigneeUser' => $task->currentAssignee,
            'totalLoggedSeconds' => (int) $timeLogs->sum('duration_seconds'),
        ];
    }

    private function getTaskActivitiesQuery(Task $task): Builder
    {
        return Activity::query()->where(function (Builder $activityQuery) use ($task) {
            $activityQuery->where(function (Builder $subjectQuery) use ($task) {
                $subjectQuery->where('subject_type', Task::class)
                    ->where('subject_id', $task->id);
            });

            foreach ($this->getTaskActivitySubjectQueries($task) as $subjectType => $subjectIdsQuery) {
                $activityQuery->orWhere(function (Builder $subjectQuery) use ($subjectType, $subjectIdsQuery) {
                    $subjectQuery->where('subject_type', $subjectType)
                        ->whereIn('subject_id', $subjectIdsQuery);
                });
            }
        });
    }

    private function getTaskActivitySubjectQueries(Task $task): array
    {
        return [
            TaskComment::class => TaskComment::query()
                ->where('task_id', $task->id)
                ->select('id'),
            TaskNote::class => TaskNote::query()
                ->where('task_id', $task->id)
                ->select('id'),
            TaskTimeLog::class => TaskTimeLog::query()
                ->where('task_id', $task->id)
                ->select('id'),
        ];
    }

    private function getRecentTaskActivities(Task $task, int $limit = 20): Collection
    {
        return $this->getTaskActivitiesQuery($task)
            ->with([
                'subject',
                'causer' => function (MorphTo $morphTo) {
                    $morphTo->morphWith([
                        User::class => ['primaryAttachment'],
                    ]);
                },
            ])
            ->latest()
            ->limit($limit)
            ->get();
    }

    private function getPaginatedTaskNotes(Task $task, int $page)
    {
        $total = $task->taskNotes()->count();

        if ($total > 0 && $page > (int) ceil($total / 10)) {
            $page = max((int) ceil($total / 10), 1);
        }

        return $task->taskNotes()
            ->with(['attachments', 'addedBy'])
            ->paginate(10, ['*'], 'notes_page', $page)
            ->withPath(route('tasks.edit', $task))
            ->withQueryString();
    }

    private function getRecentTaskComments(Task $task, int $limit = 10): Collection
    {
        return $task->comments()
            ->with('user.primaryAttachment')
            ->latest()
            ->limit($limit)
            ->get()
            ->sortBy('created_at')
            ->values();
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Task $task, TaskServices $taskServices): RedirectResponse
    {
        $deleteRestriction = $taskServices->getDeleteRestriction($task);

        if ($deleteRestriction) {
            return redirect()
                ->back()
                ->with('error', $deleteRestriction['message']);
        }

        $task->delete();

        return redirect(session('tasks_return_url', route('tasks.index')))
            ->with('success', 'Task deleted successfully.');
    }

    /** Task timer functions */

    public function start(Request $request, Task $task, TaskServices $taskServices, RunningTaskNavbarService $runningTaskNavbarService): JsonResponse
    {
        if ($request->boolean('confirmed_switch')) {
            return $this->switch($request, $task, $taskServices, $runningTaskNavbarService);
        }

        $startRestriction = $taskServices->getStartRestriction($task);

        if ($startRestriction) {
            return $this->buildStartRestrictionResponse($startRestriction);
        }

        try {
            $taskServices->startTimer($task, auth()->id());
        } catch (TaskTimerAlreadyRunningException $e) {
            return $this->buildStartRestrictionResponse($e->getRestriction());
        }

        return response()->json([
            'message' => 'Timer started',
            'navbar_timer' => $runningTaskNavbarService->getFrontendStateForUser(auth()->id()),
        ], Response::HTTP_OK);
    }

    public function switch(Request $request, Task $task, TaskServices $taskServices, RunningTaskNavbarService $runningTaskNavbarService): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], Response::HTTP_UNAUTHORIZED);
        }

        $expectedRunningTaskId = $request->filled('expected_running_task_id')
            ? (int) $request->input('expected_running_task_id')
            : ($request->filled('running_task_id') ? (int) $request->input('running_task_id') : null);

        $confirmedNonAssigneeStop = $request->boolean('confirmed_non_assignee_stop');

        try {
            $result = $taskServices->switchTimer($task, $user, $expectedRunningTaskId, $confirmedNonAssigneeStop);

            $responsePayload = [
                'message' => $result['message'] ?? 'Timer switched successfully.',
                'status' => $result['status'] ?? 'switched',
                'navbar_timer' => $runningTaskNavbarService->getFrontendStateForUser($user->id),
            ];

            if (! empty($result['stopped_time_log'])) {
                $responsePayload['stopped_task'] = [
                    'task_id' => (int) $result['stopped_time_log']->task_id,
                    'duration_seconds' => (int) $result['stopped_time_log']->duration_seconds,
                ];
            }

            if (! empty($result['running_time_log'])) {
                $responsePayload['started_task'] = [
                    'task_id' => (int) $result['running_time_log']->task_id,
                    'started_at' => $result['running_time_log']->started_at?->toISOString(),
                ];
            }

            return response()->json($responsePayload, Response::HTTP_OK);
        } catch (TaskTimerAlreadyRunningException $e) {
            return $this->buildStartRestrictionResponse($e->getRestriction());
        } catch (TaskTimerStateConflictException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'conflict' => true,
                'current_running_task_id' => $e->getCurrentRunningTaskId(),
                'navbar_timer' => $runningTaskNavbarService->getFrontendStateForUser($user->id),
            ], Response::HTTP_CONFLICT);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Failed to switch task timer.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    private function buildStartRestrictionResponse(array $startRestriction): JsonResponse
    {
        $response = ['message' => $startRestriction['message']];

        if (($startRestriction['reason'] ?? null) === 'running_timer_exists') {
            $response['requires_confirmation'] = true;
            $response['running_task_id'] = $startRestriction['running_task_id'] ?? null;
            $response['running_task_name'] = $startRestriction['running_task_name'] ?? null;
            $response['running_task_assignee_name'] = $startRestriction['running_task_assignee_name'] ?? null;
        }

        return response()->json(
            $response,
            $startRestriction['status'] ?? Response::HTTP_UNPROCESSABLE_ENTITY
        );
    }

    public function stop(Request $request, Task $task, TaskServices $taskServices, RunningTaskNavbarService $runningTaskNavbarService): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $taskServices->isAllowedToStop($task, $user)) {
                return response()->json(['message' => 'Not allowed to stop timer for this task'], Response::HTTP_FORBIDDEN);
            }

            if (
                $user
                && $taskServices->requiresNonAssigneeStopConfirmation($task, $user)
                && ! $request->boolean('confirmed_non_assignee_stop')
            ) {
                $task->loadMissing('currentAssignee:id,name');

                return response()->json([
                    'message' => 'Please confirm before stopping another assignee\'s timer.',
                    'requires_confirmation' => true,
                    'assignee_name' => $task->currentAssignee?->name,
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $log = $taskServices->stopTimer($task, $user);

            return response()->json([
                'message' => 'Timer stopped',
                'data' => $log,
                'navbar_timer' => $runningTaskNavbarService->getFrontendStateForUser($user?->id),
            ], Response::HTTP_OK);
        } catch (\RuntimeException $e) {

            return response()->json(['message' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        }
    }

    public function transitionStatus(Request $request, TaskServices $taskServices, RunningTaskNavbarService $runningTaskNavbarService): JsonResponse
    {
        $validator = validator($request->all(), [
            'status_id' => ['required', 'integer'],
            'moved_task_id' => ['required', 'integer'],
            'task_ids' => ['required', 'array', 'min:1'],
            'task_ids.*' => ['required', 'integer'],
            'include_task_detail' => ['nullable', 'boolean'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first()
                    ?: 'The given data was invalid.',
                'errors' => $validator->errors(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $validated = $validator->validated();

        try {
            $statusId = (int) $validated['status_id'];
            $taskId = (int) $validated['moved_task_id'];
            $remarks = trim((string) ($validated['remarks'] ?? ''));

            $taskBefore = Task::query()
                ->with('status')
                ->findOrFail($taskId);

            $targetStatus = TaskStatus::query()->findOrFail($statusId);

            $wasCompleted = (bool) ($taskBefore->status?->is_completed ?? false);
            $willBeCompleted = (bool) $targetStatus->is_completed;

            // Incomplete -> completed requires a developer note.
            if (
                !$wasCompleted &&
                $willBeCompleted &&
                !$taskBefore->developerNotes()->exists()
            ) {
                abort(
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                    'Please add a developer note before moving this task to a completed status.'
                );
            }

            // Completed -> incomplete requires a reopening remark.
            $isReopening = $wasCompleted && !$willBeCompleted;

            if ($isReopening && $remarks === '') {
                abort(
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                    'A remark is required when moving a completed task to an incomplete status.'
                );
            }

            $transitionResult = $taskServices->transitionStatus(
                auth()->user(),
                $taskId,
                collect($validated['task_ids'])
                    ->map(fn($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all(),
                $statusId
            );

            $task = $transitionResult['task'];

            // Store the remark on the existing history record created
            // by the status-transition service. No new table or column.
            if ($isReopening) {
                $history = $task->statusHistories()
                    ->where('status_id', $statusId)
                    ->latest('id')
                    ->first();

                if (!$history) {
                    throw new \RuntimeException(
                        'The task status history record could not be found.'
                    );
                }

                $history->update([
                    'remarks' => $remarks,
                ]);
            }

            $task = $this->loadTaskForDetail($task);

            $taskServices->hydrateKanbanTimerState(
                collect([$task]),
                'current_assignee'
            );

            $response = [
                'success' => true,
                'message' => 'Task status updated successfully.',
                'status_type' => $task->status?->type,
                'html' => view('tasks.kanban._card', [
                    'task' => $task,
                    'status' => $task->status,
                    'priorities' => config(
                        'project_constants.task_priorities',
                        []
                    ),
                ])->render(),
                'navbar_timer' => $runningTaskNavbarService
                    ->getFrontendStateForUser(auth()->id()),
            ];

            if (!empty($transitionResult['timer_stopped'])) {
                $response['timer_stopped'] =
                    $transitionResult['timer_stopped'];
            }

            if (!empty($validated['include_task_detail'])) {
                $totalSeconds = $taskServices->getTotalTrackedSeconds(
                    $task->id,
                    (int) auth()->id()
                );

                $historyData = $this->getTaskHistoryData($task);
                $displayData = $taskServices->getTaskDisplayData($task);
                $headerData = $this->getTaskHeaderData(
                    $task,
                    $taskServices
                );

                $response['header_html'] = view(
                    'tasks.partials.header',
                    [
                        'task' => $task,
                        'project' => $task->project,
                        'totalTrackedSeconds' => $totalSeconds,
                    ] + $displayData + $headerData
                )->render();

                $response['history_html'] = view(
                    'tasks.partials.tabs.history',
                    [
                        'task' => $task,
                        'project' => $task->project,
                    ] + $historyData
                )->render();
            }

            return response()->json($response);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->getStatusCode());
        } catch (\Throwable $e) {
            info('Error while changing task status: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Something went wrong while changing task status.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /** Task helper methods */
    public function dropdownOptions(Request $request, TaskServices $taskServices)
    {
        $validated = $request->validate([
            'project_id' => ['required', 'exists:projects,id'],
            'project_milestone_id' => ['nullable', 'exists:project_milestones,id'],
            'project_sprint_id' => ['nullable', 'exists:project_sprints,id'],
        ]);

        $tasks = $taskServices->getTaskDropdownOptions(
            user: $request->user(),
            projectId: (int) $validated['project_id'],
            milestoneId: $validated['project_milestone_id'] ?? null,
            sprintId: $validated['project_sprint_id'] ?? null,
        );

        return response()->json([
            'options' => $tasks,
        ]);
    }


    /**
     * Display the developer note for a task.
     */
    public function developerNotesModal(Task $task): JsonResponse
    {
        $task = $this->loadTaskForDetail($task);
        $user = request()->user();

        $isCompleted = (bool) ($task->status?->is_completed ?? false);

        $canEdit = $user !== null
            && ! $isCompleted
            && (int) $task->current_assignee_id === (int) $user->id;

        $note = $task->developerNotes()
            ->with('creator:id,name')
            ->latest('id')
            ->first();

        return response()->json([
            'success' => true,
            'note' => $note ? [
                'id' => $note->id,
                'note' => $note->note,
                'creator_name' => $note->creator?->name ?? 'Former User',
                'created_at' => $note->created_at?->format('d M Y, h:i A'),
                'updated_at' => $note->updated_at?->format('d M Y, h:i A'),
            ] : null,
            'can_edit' => $canEdit,
            'is_completed' => $isCompleted,
        ], Response::HTTP_OK);
    }

    /**
     * Create or update the single developer note for a task.
     * Only the current assignee can save while the task is incomplete.
     */
    public function storeDeveloperNote(Request $request, Task $task): JsonResponse
    {
        $user = $request->user();

        $task->loadMissing('status');

        $isCompleted = (bool) ($task->status?->is_completed ?? false);

        abort_unless(
            $user !== null
                && ! $isCompleted
                && (int) $task->current_assignee_id === (int) $user->id,
            Response::HTTP_FORBIDDEN,
            'Only the current assignee can add or edit developer notes while the task is incomplete.'
        );

        $validated = $request->validate([
            'note' => ['required', 'string', 'max:10000'],
        ]);

        $noteText = trim($validated['note']);

        if ($noteText === '') {
            return response()->json([
                'success' => false,
                'message' => 'Please enter a developer note.',
                'errors' => [
                    'note' => ['Please enter a developer note.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $developerNote = $task->developerNotes()->updateOrCreate(
            ['task_id' => $task->id],
            [
                'created_by' => $user->id,
                'note' => $noteText,
            ]
        );

        $developerNote->load('creator:id,name');

        return response()->json([
            'success' => true,
            'message' => 'Developer note saved successfully.',
            'note' => [
                'id' => $developerNote->id,
                'note' => $developerNote->note,
                'creator_name' => $developerNote->creator?->name ?? 'Former User',
                'created_at' => $developerNote->created_at?->format('d M Y, h:i A'),
                'updated_at' => $developerNote->updated_at?->format('d M Y, h:i A'),
            ],
        ], Response::HTTP_OK);
    }

    public function deleteDeveloperNote(Task $task): JsonResponse
    {
        $user = request()->user();

        $task->loadMissing('status');

        $isCompleted = (bool) ($task->status?->is_completed ?? false);

        abort_unless(
            $user !== null
                && ! $isCompleted
                && (int) $task->current_assignee_id === (int) $user->id,
            Response::HTTP_FORBIDDEN,
            'Only the current assignee can remove developer notes while the task is incomplete.'
        );

        $task->developerNotes()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Developer note removed successfully.',
        ]);
    }
}
