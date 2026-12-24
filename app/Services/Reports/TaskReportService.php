<?php

namespace App\Services\Reports;

use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectSprint;
use App\Models\Task;
use App\Models\TaskMode;
use App\Models\TaskStatus;
use App\Models\TaskType;
use App\Models\User;
use App\Services\Reports\Concerns\ResolvesTeamUserFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TaskReportService
{
    use ResolvesTeamUserFilters;

    public function normalizeRequestFilters(Request $request): void
    {
        $projectIds = $this->resolveSelectedProjectIds($request);

        if ($projectIds !== [] && ! $request->has('project_id')) {
            $request->merge(['project_id' => $projectIds]);
        }

        if ($this->hasExplicitUserFilter($request)) {
            $request->merge([
                'current_assignee_id' => $this->getSelectedUserIds($request),
            ]);
            return;
        }

        if ($request->has('user_filter_applied')) {
            return;
        }

        if ($this->getSelectedTeamIds($request) !== []) {
            $request->merge([
                'current_assignee_id' => $this->getTeamScopedVisibleAssigneeIds($request),
            ]);
        }
    }

    protected function baseVisibleQuery(Request $request): Builder
    {
        $user = $request->user();

        $query = Task::query()
            ->select('tasks.*')
            ->whereNull('tasks.break_work_request_id')
            ->where(function (Builder $builder) {
                $builder
                    ->whereNull('tasks.request_type')
                    ->orWhere('tasks.request_type', '!=', Task::REQUEST_TYPE_BREAK);
            })
            ->where(function (Builder $builder) {
                $builder
                    ->whereNull('tasks.request_status')
                    ->orWhere('tasks.request_status', '!=', Task::REQUEST_REJECTED);
            })
            ->whereHas('project', function (Builder $projectQuery) {
                $projectQuery
                    ->withTrashed()
                    ->where('projects.is_system', false);
            });

        if ($user->is_super_admin || $user->can('task.view_all_tasks')) {
            return $query;
        }

        return $query->where(function (Builder $taskQuery) use ($user) {
            $taskQuery
                ->where('tasks.current_assignee_id', $user->id)
                ->orWhere('tasks.added_by', $user->id)
                ->orWhereHas('project.teamLeader', function (Builder $teamLeaderQuery) use ($user) {
                    $teamLeaderQuery->whereKey($user->id);
                })
                ->orWhereHas('projectMilestone', function (Builder $milestoneQuery) use ($user) {
                    $milestoneQuery
                        ->withTrashed()
                        ->where('owner_id', $user->id);
                })
                ->orWhereExists(function ($subQuery) use ($user) {
                    $subQuery->selectRaw(1)
                        ->from('task_assignment_logs')
                        ->whereColumn('task_assignment_logs.task_id', 'tasks.id')
                        ->where('task_assignment_logs.user_id', $user->id)
                        ->where('task_assignment_logs.worked_time_seconds', '>', 0);
                });
        });
    }

    protected function query(Request $request): Builder
    {
        $query = $this->baseVisibleQuery($request)
            ->with([
                'project' => fn($query) => $query
                    ->withTrashed()
                    ->select('id', 'name', 'project_code', 'deleted_at'),
                'projectMilestone' => fn($query) => $query
                    ->withTrashed()
                    ->select('id', 'project_id', 'name', 'deleted_at'),
                'projectSprint' => fn($query) => $query
                    ->withTrashed()
                    ->select('id', 'project_id', 'project_milestone_id', 'name', 'deleted_at'),
                'parentTask' => fn($query) => $query
                    ->withTrashed()
                    ->select('id', 'name', 'deleted_at'),
                'currentAssignee' => fn($query) => $query
                    ->withTrashed()
                    ->select('id', 'name', 'deleted_at'),
                'status' => fn($query) => $query
                    ->withTrashed()
                    ->select('id', 'name', 'color', 'type', 'is_completed'),
                'taskType' => fn($query) => $query
                    ->withTrashed()
                    ->select('id', 'name', 'color'),
                'taskMode' => fn($query) => $query
                    ->withTrashed()
                    ->select('id', 'name', 'color'),
            ]);

        $this->applyFilters($query, $request->all());
        $this->applySorting($query, $request->all());

        return $query;
    }

    public function getColumnLabels(): array
    {
        return [
            'task' => 'Task',
            'parent_task' => 'Parent Task',
            'project' => 'Project',
            'milestone' => 'Milestone',
            'sprint' => 'Sprint',
            'status' => 'Status',
            'type' => 'Type',
            'mode' => 'Mode',
            'priority' => 'Priority',
            'assignee' => 'Assignee',
            'due_date' => 'Due Date',
            'completed_at' => 'Completed At',
            'estimated' => 'Estimated',
            'actual' => 'Actual',
            'progress' => 'Progress',
            'billable' => 'Billable',
            'created_at' => 'Created At',
        ];
    }

    public function getTasks(Request $request, int $perPage)
    {
        $tasks = $this->query($request)
            ->paginate($perPage)
            ->withQueryString();

        $tasks->getCollection()->transform(
            fn(Task $task) => $this->hydrateTask($task)
        );

        return $tasks;
    }

    public function getExcelExportLimit(): int
    {
        return max(1, (int) config('constants.task_report_excel_export_limit', 2000));
    }

    public function hasMeaningfulFilters(Request $request): bool
    {
        $idFilterKeys = [
            'project_id',
            'project_ids',
            'project_milestone_id',
            'project_sprint_id',
            'teams',
            'current_assignee_id',
            'status_id',
            'task_type_id',
            'task_mode_id',
            'productivity_user_id',
        ];

        foreach ($idFilterKeys as $key) {
            if ($this->normalizeIds($request->input($key, [])) !== []) {
                return true;
            }
        }

        $priorities = collect($request->input('priority', []))
            ->flatten()
            ->map(fn($value) => trim((string) $value))
            ->filter()
            ->values()
            ->all();

        if ($priorities !== []) {
            return true;
        }

        $scalarFilterKeys = [
            'start_date',
            'end_date',
            'due_date_start',
            'due_date_end',
            'completed_start_date',
            'completed_end_date',
            'completed_on',
        ];

        foreach ($scalarFilterKeys as $key) {
            if (filled($request->input($key))) {
                return true;
            }
        }

        if (! empty($request->input('exclude_completed'))) {
            return true;
        }

        if (filled($request->input('worked_on')) && filled($request->input('worked_by'))) {
            return true;
        }

        return false;
    }

    public function countExportTasks(Request $request): int
    {
        $query = $this->baseVisibleQuery($request);
        $this->applyFilters($query, $request->all());

        return (int) $query->count();
    }

    public function exportQuery(Request $request, array $columns = []): Builder
    {
        $columnKeys = array_keys($columns);
        $loadAllRelations = $columnKeys === [];

        $relations = [];

        if ($loadAllRelations || in_array('project', $columnKeys, true) || in_array('project_code', $columnKeys, true)) {
            $relations['project'] = fn($query) => $query
                ->withTrashed()
                ->select('id', 'name', 'project_code', 'deleted_at');
        }

        if ($loadAllRelations || in_array('milestone', $columnKeys, true)) {
            $relations['projectMilestone'] = fn($query) => $query
                ->withTrashed()
                ->select('id', 'project_id', 'name', 'deleted_at');
        }

        if ($loadAllRelations || in_array('sprint', $columnKeys, true)) {
            $relations['projectSprint'] = fn($query) => $query
                ->withTrashed()
                ->select('id', 'project_id', 'project_milestone_id', 'name', 'deleted_at');
        }

        if ($loadAllRelations || in_array('parent_task', $columnKeys, true)) {
            $relations['parentTask'] = fn($query) => $query
                ->withTrashed()
                ->select('id', 'name', 'deleted_at');
        }

        if ($loadAllRelations || in_array('assignee', $columnKeys, true)) {
            $relations['currentAssignee'] = fn($query) => $query
                ->withTrashed()
                ->select('id', 'name', 'deleted_at');
        }

        if ($loadAllRelations || in_array('status', $columnKeys, true) || in_array('completed_at', $columnKeys, true)) {
            $relations['status'] = fn($query) => $query
                ->withTrashed()
                ->select('id', 'name', 'color', 'type', 'is_completed');
        }

        if ($loadAllRelations || in_array('type', $columnKeys, true)) {
            $relations['taskType'] = fn($query) => $query
                ->withTrashed()
                ->select('id', 'name', 'color');
        }

        if ($loadAllRelations || in_array('mode', $columnKeys, true)) {
            $relations['taskMode'] = fn($query) => $query
                ->withTrashed()
                ->select('id', 'name', 'color');
        }

        $query = $this->baseVisibleQuery($request)
            ->select([
                'tasks.id',
                'tasks.project_id',
                'tasks.project_milestone_id',
                'tasks.project_sprint_id',
                'tasks.parent_task_id',
                'tasks.current_assignee_id',
                'tasks.status_id',
                'tasks.task_type_id',
                'tasks.task_mode_id',
                'tasks.name',
                'tasks.code',
                'tasks.priority',
                'tasks.due_date_time',
                'tasks.completed_at',
                'tasks.estimated_time_seconds',
                'tasks.derived_time_seconds',
                'tasks.actual_time_seconds',
                'tasks.is_billable',
                'tasks.created_at',
            ])
            ->with($relations);

        $this->applyFilters($query, $request->all());
        $this->applySorting($query, $request->all());

        return $query;
    }

    public function exportTasks(Request $request, array $columns = []): Collection
    {
        return $this->exportQuery($request, $columns)->get();
    }

    public function getProjects(Request $request): Collection
    {
        $search = trim((string) $request->input('q', ''));
        $escapedSearch = addcslashes($search, '%_\\');

        $projectIds = $this->baseVisibleQuery($request)
            ->distinct()
            ->pluck('project_id')
            ->filter()
            ->values();

        if ($projectIds->isEmpty()) {
            return collect();
        }

        return Project::query()
            ->withTrashed()
            ->whereIn('id', $projectIds)
            ->when($search !== '', function ($query) use ($escapedSearch) {
                $query->where('name', 'like', "%{$escapedSearch}%");
            })
            ->select('id', 'name')
            ->orderBy('name')
            ->limit(50)
            ->get();
    }

    public function getSelectedProjects(Request $request): Collection
    {
        $projectIds = $this->resolveSelectedProjectIds($request);

        if ($projectIds === []) {
            return collect();
        }

        return Project::query()
            ->withTrashed()
            ->whereIn('id', $projectIds)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();
    }

    public function getMilestones(Request $request): Collection
    {
        if ($this->resolveSelectedProjectIds($request) === []) {
            return collect();
        }

        $milestoneIds = $this->filterOptionsTaskQuery($request)
            ->whereNotNull('project_milestone_id')
            ->distinct()
            ->pluck('project_milestone_id')
            ->filter()
            ->values();

        if ($milestoneIds->isEmpty()) {
            return collect();
        }

        return ProjectMilestone::query()
            ->withTrashed()
            ->whereIn('id', $milestoneIds)
            ->select('id', 'project_id', 'name')
            ->orderBy('name')
            ->get();
    }

    public function getSprints(Request $request): Collection
    {
        if (
            $this->resolveSelectedProjectIds($request) === [] ||
            $this->normalizeIds($request->input('project_milestone_id', [])) === []
        ) {
            return collect();
        }

        $sprintIds = $this->filterOptionsTaskQuery($request)
            ->whereNotNull('project_sprint_id')
            ->distinct()
            ->pluck('project_sprint_id')
            ->filter()
            ->values();

        if ($sprintIds->isEmpty()) {
            return collect();
        }

        return ProjectSprint::query()
            ->withTrashed()
            ->whereIn('id', $sprintIds)
            ->select('id', 'project_id', 'project_milestone_id', 'name')
            ->orderBy('name')
            ->get();
    }

    public function getAssignees(Request $request): Collection
    {
        $query = $this->baseVisibleQuery($request);

        if (! $this->hasExplicitUserFilter($request) && ! $request->has('user_filter_applied')) {
            $teamScopedUserIds = $this->getTeamScopedVisibleAssigneeIds($request);

            if ($teamScopedUserIds !== []) {
                $query->whereIn('current_assignee_id', $teamScopedUserIds);
            }
        }

        $assigneeIds = $query
            ->whereNotNull('current_assignee_id')
            ->distinct()
            ->pluck('current_assignee_id')
            ->filter()
            ->values();

        if ($assigneeIds->isEmpty()) {
            return collect();
        }

        return User::query()
            ->withTrashed()
            ->whereIn('id', $assigneeIds)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();
    }

    public function getFilterTeams(Request $request): Collection
    {
        return $this->getTeamsForUsers($this->getVisibleAssigneeIds($request));
    }

    public function getStatuses(): Collection
    {
        return TaskStatus::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function getPriorityOptions(): Collection
    {
        return collect(config('project_constants.task_priorities', []))
            ->map(fn(array $priority, string $key) => (object) [
                'id' => $key,
                'name' => $priority['label'] ?? ucfirst($key),
            ])
            ->values();
    }

    public function getTaskTypes(): Collection
    {
        return TaskType::query()
            ->active()
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function getTaskModes(): Collection
    {
        return TaskMode::query()
            ->active()
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function getStats(Request $request): array
    {
        $filteredQuery = $this->query($request);

        return [
            'total' => (clone $filteredQuery)->count(),
            'pending' => (clone $filteredQuery)
                ->whereHas('status', fn(Builder $query) => $query->where('type', TaskStatus::TYPE_PENDING))
                ->count(),
            'active' => (clone $filteredQuery)
                ->whereHas('status', fn(Builder $query) => $query->where('type', TaskStatus::TYPE_ACTIVE))
                ->count(),
            'archived' => (clone $filteredQuery)
                ->whereHas('status', fn(Builder $query) => $query->where('type', TaskStatus::TYPE_ARCHIVED))
                ->count(),
            'completed' => (clone $filteredQuery)
                ->whereHas('status', fn(Builder $query) => $query->where('type', TaskStatus::TYPE_COMPLETED))
                ->count(),
            'total_estimated' => (int) (clone $filteredQuery)->sum('tasks.estimated_time_seconds'),
            'total_actual' => (int) (clone $filteredQuery)->sum('tasks.actual_time_seconds'),
        ];
    }

    public function getExportColumnLabels(): array
    {
        $columns = [];

        foreach ($this->getColumnLabels() as $key => $label) {
            $columns[$key] = $label;

            if ($key === 'task') {
                $columns['task_code'] = 'Task Code';
            }

            if ($key === 'project') {
                $columns['project_code'] = 'Project Code';
            }
        }

        return $columns;
    }

    public function resolveExportColumns(Request $request): array
    {
        return $this->resolveExportColumnsFromFilters($request->all());
    }

    public function resolveExportColumnsFromFilters(array $filters): array
    {
        $allowedColumns = $this->getExportColumnLabels();
        $requestedColumns = $filters['visible_columns'] ?? [];

        if (is_string($requestedColumns)) {
            $requestedColumns = array_filter(explode(',', $requestedColumns));
        }

        if (! is_array($requestedColumns)) {
            $requestedColumns = [];
        }

        $requestedLookup = collect($requestedColumns)
            ->map(fn($column) => (string) $column)
            ->filter()
            ->values()
            ->flip();

        if ($requestedLookup->has('task')) {
            $requestedLookup->put('task_code', true);
        }

        if ($requestedLookup->has('project')) {
            $requestedLookup->put('project_code', true);
        }

        $columns = collect($allowedColumns)
            ->filter(fn($_label, $key) => $requestedLookup->has($key))
            ->all();

        return $columns !== [] ? $columns : $allowedColumns;
    }

    protected function resolveSelectedProjectIds(Request $request): array
    {
        return collect(['project_id', 'project_ids'])
            ->flatMap(fn(string $key) => $this->normalizeIds($request->input($key, [])))
            ->unique()
            ->values()
            ->all();
    }

    protected function filterOptionsTaskQuery(Request $request): Builder
    {
        $query = $this->baseVisibleQuery($request);
        $filters = $request->all();

        $projectIds = $this->resolveSelectedProjectIds($request);

        if ($projectIds !== []) {
            $query->whereIn('tasks.project_id', $projectIds);
        }

        $milestoneIds = $this->normalizeIds($filters['project_milestone_id'] ?? []);

        if ($milestoneIds !== []) {
            $query->whereIn('tasks.project_milestone_id', $milestoneIds);
        }

        return $query;
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        $filterColumns = [
            'project_id' => 'tasks.project_id',
            'project_milestone_id' => 'tasks.project_milestone_id',
            'project_sprint_id' => 'tasks.project_sprint_id',
            'current_assignee_id' => 'tasks.current_assignee_id',
            'status_id' => 'tasks.status_id',
            'task_type_id' => 'tasks.task_type_id',
            'task_mode_id' => 'tasks.task_mode_id',
        ];

        foreach ($filterColumns as $requestKey => $column) {
            $ids = $this->normalizeIds($filters[$requestKey] ?? []);

            if (
                $requestKey === 'current_assignee_id'
                && array_key_exists('current_assignee_id', $filters)
                && $ids === []
                && $this->normalizeIds($filters['teams'] ?? []) !== []
                && ! array_key_exists('user_filter_applied', $filters)
            ) {
                $query->whereRaw('1 = 0');
                continue;
            }

            if ($ids !== []) {
                $query->whereIn($column, $ids);
            }
        }

        $priorities = collect($filters['priority'] ?? [])
            ->flatten()
            ->map(fn($value) => trim((string) $value))
            ->filter()
            ->values()
            ->all();

        if ($priorities !== []) {
            $query->whereIn('tasks.priority', $priorities);
        }

        if (filled($filters['start_date'] ?? null)) {
            $query->whereDate('tasks.created_at', '>=', $filters['start_date']);
        }

        if (filled($filters['end_date'] ?? null)) {
            $query->whereDate('tasks.created_at', '<=', $filters['end_date']);
        }

        if (filled($filters['due_date_start'] ?? null)) {
            $query->whereDate(
                'tasks.due_date_time',
                '>=',
                $filters['due_date_start']
            );
        }

        if (filled($filters['due_date_end'] ?? null)) {
            $query->whereDate(
                'tasks.due_date_time',
                '<=',
                $filters['due_date_end']
            );
        }

        $appTimezone = (string) config('constants.timezone', config('app.timezone', 'UTC'));
        $dbTimezone = (string) config('app.timezone', 'UTC');

        if (filled($filters['completed_start_date'] ?? null)) {
            $completedStart = $this->parseFilterDate($filters['completed_start_date'], $appTimezone);

            if ($completedStart) {
                $query->where('tasks.completed_at', '>=', $completedStart->startOfDay()->timezone($dbTimezone));
            }
        }

        if (filled($filters['completed_end_date'] ?? null)) {
            $completedEnd = $this->parseFilterDate($filters['completed_end_date'], $appTimezone);

            if ($completedEnd) {
                $query->where('tasks.completed_at', '<=', $completedEnd->endOfDay()->timezone($dbTimezone));
            }
        }

        $productivityUserIds = $this->normalizeIds($filters['productivity_user_id'] ?? []);

        if ($productivityUserIds !== []) {
            $query->whereExists(function ($subQuery) use ($productivityUserIds) {
                $subQuery->selectRaw('1')
                    ->from('task_time_logs')
                    ->whereColumn('task_time_logs.task_id', 'tasks.id')
                    ->whereIn('task_time_logs.user_id', $productivityUserIds)
                    ->where('task_time_logs.is_approved', true)
                    ->where('task_time_logs.is_running', false)
                    ->groupBy('task_time_logs.task_id', 'task_time_logs.user_id')
                    ->havingRaw('COALESCE(SUM(task_time_logs.duration_seconds), 0) > 0');
            });
        }

        /**
         * Added for redirection from daily report
         *
         * Exclude Completed Tasks
         */
        if (!empty($filters['exclude_completed'])) {
            $query->whereDoesntHave('status', function (Builder $statusQuery) {
                $statusQuery->where('is_completed', true);
            });
        }

        // Time Logged By Employee During Reporting Date
        if (
            filled($filters['worked_on'] ?? null)
            && filled($filters['worked_by'] ?? null)
        ) {
            $workedOn = $filters['worked_on'];
            $workedBy = (int) $filters['worked_by'];

            $query->whereExists(function ($subQuery) use ($workedOn, $workedBy) {
                $subQuery->selectRaw(1)
                    ->from('task_time_logs')
                    ->whereColumn('task_time_logs.task_id', 'tasks.id')
                    ->where('task_time_logs.user_id', $workedBy)
                    ->whereDate('task_time_logs.started_at', $workedOn);
            });
        }

        // Completed During Reporting Date
        if (filled($filters['completed_on'] ?? null)) {
            $completedOn = $filters['completed_on'];

            $query->whereExists(function ($subQuery) use ($completedOn) {
                $subQuery->selectRaw(1)
                    ->from('task_status_histories')
                    ->join(
                        'task_statuses',
                        'task_statuses.id',
                        '=',
                        'task_status_histories.status_id'
                    )
                    ->whereColumn('task_status_histories.task_id', 'tasks.id')
                    ->where('task_statuses.is_completed', true)
                    ->whereDate('task_status_histories.added_at', $completedOn);
            });
        }

        /**
         * Upcoming Tasks
         *
         * Include tasks with no due date or a due date after the reference date.
         */
        if (!empty($filters['due_date_upcoming']) && filled($filters['reference_date'] ?? null)) {
            $referenceDate = $filters['reference_date'];

            $query->where(function (Builder $dueDateQuery) use ($referenceDate) {
                $dueDateQuery
                    ->whereNull('tasks.due_date_time')
                    ->orWhereDate('tasks.due_date_time', '>', $referenceDate);
            });
        }
    }

    protected function applySorting(Builder $query, array $filters): void
    {
        $sortBy = (string) ($filters['sort_by'] ?? '');
        $sortDir = strtolower((string) ($filters['sort_dir'] ?? 'asc')) === 'desc'
            ? 'desc'
            : 'asc';

        match ($sortBy) {
            'name' => $query->orderBy('tasks.name', $sortDir),
            'parent_task_id' => $query->orderBy(
                DB::table('tasks as parent_tasks')
                    ->select('parent_tasks.name')
                    ->whereColumn('parent_tasks.id', 'tasks.parent_task_id')
                    ->limit(1),
                $sortDir
            ),
            'project_id' => $query->orderBy(
                Project::query()
                    ->withTrashed()
                    ->select('name')
                    ->whereColumn('projects.id', 'tasks.project_id')
                    ->limit(1),
                $sortDir
            ),
            'project_milestone_id' => $query->orderBy(
                ProjectMilestone::query()
                    ->withTrashed()
                    ->select('name')
                    ->whereColumn('project_milestones.id', 'tasks.project_milestone_id')
                    ->limit(1),
                $sortDir
            ),
            'project_sprint_id' => $query->orderBy(
                ProjectSprint::query()
                    ->withTrashed()
                    ->select('name')
                    ->whereColumn('project_sprints.id', 'tasks.project_sprint_id')
                    ->limit(1),
                $sortDir
            ),
            'status_id' => $query->orderBy(
                TaskStatus::query()
                    ->withTrashed()
                    ->select('name')
                    ->whereColumn('task_statuses.id', 'tasks.status_id')
                    ->limit(1),
                $sortDir
            ),
            'task_type_id' => $query->orderBy(
                TaskType::query()
                    ->withTrashed()
                    ->select('name')
                    ->whereColumn('task_types.id', 'tasks.task_type_id')
                    ->limit(1),
                $sortDir
            ),
            'task_mode_id' => $query->orderBy(
                TaskMode::query()
                    ->withTrashed()
                    ->select('name')
                    ->whereColumn('task_modes.id', 'tasks.task_mode_id')
                    ->limit(1),
                $sortDir
            ),
            'priority' => $query->orderBy('tasks.priority', $sortDir),
            'current_assignee_id' => $query->orderBy(
                User::query()
                    ->withTrashed()
                    ->select('name')
                    ->whereColumn('users.id', 'tasks.current_assignee_id')
                    ->limit(1),
                $sortDir
            ),
            'due_date_time' => $query->orderBy('tasks.due_date_time', $sortDir),
            'completed_at' => $query->orderBy('tasks.completed_at', $sortDir),
            'estimated_time_seconds' => $query->orderBy('tasks.estimated_time_seconds', $sortDir),
            'actual_time_seconds' => $query->orderBy('tasks.actual_time_seconds', $sortDir),
            'created_at' => $query->orderBy('tasks.created_at', $sortDir),
            default => $query->orderByDesc('tasks.id'),
        };
    }

    protected function hydrateTask(Task $task): Task
    {
        $estimatedSeconds = (int) ($task->estimated_time_seconds ?? 0);
        $actualSeconds = (int) ($task->actual_time_seconds ?? 0);

        $task->progress_percentage = $estimatedSeconds > 0
            ? round(($actualSeconds / $estimatedSeconds) * 100, 2)
            : 0;

        return $task;
    }

    protected function normalizeIds(mixed $value): array
    {
        return collect(is_array($value) ? $value : [$value])
            ->flatten()
            ->filter(fn($item) => filled($item))
            ->map(fn($item) => (int) $item)
            ->filter(fn(int $item) => $item > 0)
            ->values()
            ->all();
    }

    protected function getVisibleAssigneeIds(Request $request): array
    {
        return $this->baseVisibleQuery($request)
            ->whereNotNull('current_assignee_id')
            ->distinct()
            ->pluck('current_assignee_id')
            ->map(fn($id) => (int) $id)
            ->filter(fn(int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    protected function getTeamScopedVisibleAssigneeIds(Request $request): array
    {
        $teamUserIds = $this->getSelectedTeamUserIds($request);

        if ($teamUserIds === []) {
            return [];
        }

        return array_values(array_intersect(
            $this->getVisibleAssigneeIds($request),
            $teamUserIds
        ));
    }

    protected function parseFilterDate(mixed $value, string $timezone): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $rawValue = trim($value);
        $formats = collect([
            'Y-m-d',
            (string) config('constants.date_format', 'Y-m-d'),
            'd-M-Y',
        ])
            ->merge(config('constants.date_formats', []))
            ->filter(fn($format) => is_string($format) && $format !== '')
            ->unique()
            ->values();

        foreach ($formats as $format) {
            try {
                $date = Carbon::createFromFormat($format, $rawValue, $timezone);
            } catch (\Throwable) {
                continue;
            }

            if ($date && $date->format($format) === $rawValue) {
                return $date->startOfDay();
            }
        }

        return null;
    }
}
