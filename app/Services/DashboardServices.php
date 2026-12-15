<?php

namespace App\Services;

use App\Models\BreakWorkRequest;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Task;
use App\Models\TaskStatus;
use App\Models\TaskTimeLog;
use App\Models\TaskTimeLogChangeRequest;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;

class DashboardServices
{
    /**
     * Get the latest open tickets and total open ticket count for the dashboard.
     *
     * @return array{canViewTickets: bool, openTicketsCount: int, openTickets: \Illuminate\Support\Collection<int, Ticket>}
     */
    public function getOpenTickets(User $user, int $limit = 5): array
    {
        if (! $user->is_super_admin && ! $user->canAny(['ticket.view', 'ticket.view_all'])) {
            return [
                'canViewTickets' => false,
                'openTicketsCount' => 0,
                'openTickets' => collect(),
            ];
        }

        $baseQuery = Ticket::query()
            ->accessibleBy($user)
            ->open();

        $openTicketsCount = (clone $baseQuery)->count();

        $openTickets = (clone $baseQuery)
            ->with([
                'customer:id,name',
                'project:id,name,project_code',
                'status:id,name,color',
            ])
            ->orderByDesc('tickets.created_at')
            ->orderByDesc('tickets.id')
            ->limit($limit)
            ->get([
                'tickets.id',
                'tickets.ticket_number',
                'tickets.subject',
                'tickets.priority',
                'tickets.customer_id',
                'tickets.project_id',
                'tickets.status_id',
                'tickets.created_at',
            ]);

        return [
            'canViewTickets' => true,
            'openTicketsCount' => $openTicketsCount,
            'openTickets' => $openTickets,
        ];
    }

    /**
     * Get all leave requests covering today for accessible users.
     *
     * @return array{canViewTodayLeaves: bool, todayLeavesCount: int, todayLeaves: \Illuminate\Support\Collection<int, LeaveRequest>}
     */
    public function getTodayLeaves(User $user): array
    {
        if (! $user->is_super_admin && ! $user->can('leave_request.view')) {
            return [
                'canViewTodayLeaves' => false,
                'todayLeavesCount' => 0,
                'todayLeaves' => collect(),
            ];
        }

        $timezone = config('constants.timezone', 'UTC');
        $todayStr = now($timezone)->toDateString();

        $accessibleUserIds = User::query()
            ->accessibleBy($user)
            ->pluck('users.id')
            ->push($user->id)
            ->unique()
            ->values()
            ->all();

        $todayLeaves = LeaveRequest::query()
            ->whereIn('user_id', $accessibleUserIds)
            ->whereRaw('DATE(COALESCE(approved_from_date, requested_from_date)) <= ?', [$todayStr])
            ->whereRaw('DATE(COALESCE(approved_to_date, requested_to_date)) >= ?', [$todayStr])
            ->with([
                'user' => function ($q) {
                    $q->select('id', 'name')->with('primaryAttachment');
                },
                'leaveType:id,name',
            ])
            ->orderByDesc('created_at')
            ->get();

        return [
            'canViewTodayLeaves' => true,
            'todayLeavesCount' => $todayLeaves->count(),
            'todayLeaves' => $todayLeaves,
        ];
    }

    /**
     * Get summary counts for dashboard
     *
     * @param User $user
     * @return array
     */
    public function getDashboardSummary(User $user): array
    {
        // Grouped Project Counts by type
        $projectCounts = Project::accessibleBy($user)
            ->join('project_statuses', 'projects.status_id', '=', 'project_statuses.id')
            ->whereNull('project_statuses.deleted_at')
            ->selectRaw('project_statuses.type, count(projects.id) as count')
            ->groupBy('project_statuses.type')
            ->pluck('count', 'type')
            ->toArray();

        $totalProjects = Project::accessibleBy($user)->count();

        // Grouped Task Counts by type
        $taskCounts = Task::accessibleBy($user)
            ->join('task_statuses', 'tasks.status_id', '=', 'task_statuses.id')
            ->whereNull('task_statuses.deleted_at')
            ->where('tasks.request_status', '!=', Task::REQUEST_REJECTED)
            ->selectRaw('task_statuses.type, count(tasks.id) as count')
            ->groupBy('task_statuses.type')
            ->pluck('count', 'type')
            ->toArray();

        $totalTasks = collect($taskCounts)->sum();

        return [
            // Project counts
            'total_projects' => $totalProjects,
            'open_projects' => $projectCounts['open'] ?? 0,
            'in_progress_projects' => $projectCounts['in_progress'] ?? 0,
            'archived_projects' => $projectCounts['archived'] ?? 0,
            'completed_projects' => $projectCounts['completed'] ?? 0,

            // Task counts
            'total_tasks' => $totalTasks,
            'pending_tasks' => $taskCounts['pending'] ?? 0,
            'active_tasks' => $taskCounts['active'] ?? 0,
            'archived_tasks' => $taskCounts['archived'] ?? 0,
            'completed_tasks' => $taskCounts['completed'] ?? 0,
        ];
    }

    /**
     * Get request notification counts
     *
     * @param User $user
     * @return array
     */
    public function getRequestNotificationCounts(User $user): array
    {
        $taskRequests = 0;

        if ($user->canAny(['task.view', 'task.view_all_tasks'])) {
            $taskRequests = $this->visibleTaskRequestQuery($user)
                ->where('request_status', Task::REQUEST_PENDING)
                ->count();
        }

        $taskTime = 0;

        if ($user->can('task_time_log_change_request.approve_reject')) {
            $taskTime = $this->visibleTaskTimeChangeRequestQuery($user)
                ->where('status', 'pending')
                ->count();
        }

        $taskHandoff = 0;

        if ($user->canAny([
            'handoff_request.view',
            'handoff_request.view_all',
        ])) {
            $taskHandoff = $this->visibleHandoffRequestQuery($user)
                ->where('status', 0) // HandoffRequest::STATUS_PENDING is 0
                ->count();
        }

        $breakRequests = $this->visibleBreakRequestQuery($user)
            ->where('status', 'pending')
            ->count();

        $taskTimeExtendRequests = 0;

        if ($user->can('task_time_extend_request.approve_reject')) {
            $taskTimeExtendRequests = $this->visibleTaskTimeExtendRequestQuery($user)
                ->where('status', 'pending')
                ->count();
        }

        /*
        * Pending Leave Requests
        *
        * Use the same eligibility scope as RequestMenuBadgeService and
        * LeaveRequestController::pending() (pending requests & acknowledgements).
        */
        $leaveRequests = 0;
        if ($user->can('leave_change_request.view')) {
            $leaveRequests = LeaveRequest::query()
                ->pendingForUser($user)
                ->count();
        }

        /*
        * Total pending request count.
        */
        $totalRequestCount =
            $taskRequests
            + $taskTime
            + $taskHandoff
            + $breakRequests
            + $taskTimeExtendRequests
            + $leaveRequests;

        return [
            'task_request_count' => $taskRequests,
            'task_log_time_request_count' => $taskTime,
            'handoff_request_count' => $taskHandoff,
            'break_request_count' => $breakRequests,
            'task_time_extend_request_count' => $taskTimeExtendRequests,
            'leave_request_count' => $leaveRequests,
            'total_request_count' => $totalRequestCount,
        ];
    }

    /**
     * Get user worked time for a selected date
     *
     * @param User $user
     * @param string $date
     * @param int $perPage
     * @param int|null $page
     * @return LengthAwarePaginator
     */
    public function getUsersTaskWorkedTime(User $user, string $date, int $perPage = 5, ?int $page = null): LengthAwarePaginator
    {
        $accessibleUserIds = User::query()
            ->accessibleBy($user)
            ->pluck('users.id')
            ->push($user->id)
            ->unique()
            ->values()
            ->all();

        $dateFormat = config('constants.date_format', 'Y-m-d');
        $formattedDate = Carbon::parse($date)->format($dateFormat);

        $timezone = config('constants.timezone', 'UTC');

        $selectedDate = Carbon::parse($date, $timezone)->timezone($timezone);

        $dayStartLocal = $selectedDate->copy()->startOfDay();
        $dayEndLocal = $dayStartLocal->copy()->addDay();

        $dayStartUtc = $dayStartLocal->copy()->timezone('UTC');
        $dayEndUtc = $dayEndLocal->copy()->timezone('UTC');

        $logs = TaskTimeLog::query()
            ->whereIn('user_id', $accessibleUserIds)
            ->where('started_at', '<', $dayEndUtc)
            ->where(function ($query) use ($dayStartUtc) {
                $query->whereNull('ended_at')
                    ->orWhere('ended_at', '>', $dayStartUtc);
            })
            ->with(['user' => function ($q) {
                $q->select('id', 'name')
                    ->with(['activeShift.weekends', 'primaryAttachment']);
            }])
            ->get();

        $userTotalSeconds = [];
        $userEarliestStart = [];
        $userLatestEnd = [];
        $userLatestActivity = [];
        $userHasRunning = [];
        $usersMap = [];

        foreach ($logs as $log) {
            if (!$log->user) {
                continue;
            }

            $userId = $log->user_id;
            $usersMap[$userId] = $log->user;

            $startedAtLocal = $log->started_at->copy()->timezone($timezone);
            $endedAtLocal = $log->ended_at ? $log->ended_at->copy()->timezone($timezone) : null;

            // -------- Clamp start/end strictly within selected day --------
            $segmentStart = $startedAtLocal->greaterThan($dayStartLocal)
                ? $startedAtLocal
                : $dayStartLocal->copy();

            $rawEnd = $endedAtLocal ?? $dayEndLocal; // running tasks capped at end of day

            $segmentEnd = $rawEnd->lessThan($dayEndLocal)
                ? $rawEnd
                : $dayEndLocal->copy();

            if ($segmentEnd->greaterThan($segmentStart)) {

                // only count finished logs
                if (!$log->is_running) {
                    $seconds = $segmentStart->diffInSeconds($segmentEnd);
                    $userTotalSeconds[$userId] = ($userTotalSeconds[$userId] ?? 0) + $seconds;
                }

                // earliest start
                if (
                    !isset($userEarliestStart[$userId]) ||
                    $segmentStart->lessThan($userEarliestStart[$userId])
                ) {
                    $userEarliestStart[$userId] = $segmentStart;
                }

                // latest activity (for sorting)
                $activityAt = $segmentEnd;

                if (
                    !isset($userLatestActivity[$userId]) ||
                    $activityAt->greaterThan($userLatestActivity[$userId])
                ) {
                    $userLatestActivity[$userId] = $activityAt;
                }

                // running flag
                if ($log->is_running) {
                    $userHasRunning[$userId] = true;
                } elseif ($endedAtLocal) {
                    if (
                        !isset($userLatestEnd[$userId]) ||
                        $segmentEnd->greaterThan($userLatestEnd[$userId])
                    ) {
                        $userLatestEnd[$userId] = $segmentEnd;
                    }
                }
            }
        }

        $result = [];

        foreach ($usersMap as $userId => $userObj) {

            $totalSeconds = $userTotalSeconds[$userId] ?? 0;

            $timeFormat = config('constants.time_format', 'H:i');

            $startStr = isset($userEarliestStart[$userId])
                ? $userEarliestStart[$userId]->format($timeFormat)
                : '--';

            $endStr = !empty($userHasRunning[$userId])
                ? 'Running'
                : (isset($userLatestEnd[$userId])
                    ? $userLatestEnd[$userId]->format($timeFormat)
                    : '--');

            // shift calculation
            $shiftWorkingHour = '--';

            if ($userObj->activeShift) {
                $activeShift = $userObj->activeShift;

                $weekNumber = (int) ceil($selectedDate->day / 7);

                $isWeekend = $activeShift->weekends
                    ->where('weekday', $selectedDate->dayOfWeek)
                    ->where('week_number', $weekNumber)
                    ->isNotEmpty();

                if ($isWeekend) {
                    $shiftWorkingHour = 'Day Off';
                } else {
                    $start = Carbon::parse($activeShift->time_from);
                    $end = Carbon::parse($activeShift->time_to);

                    if ($end->lessThan($start)) {
                        $end->addDay();
                    }

                    $totalShiftSeconds = $start->diffInSeconds($end);
                    $workingSeconds = max(0, $totalShiftSeconds - ($activeShift->break_duration ?? 0));

                    $shiftWorkingHour = formatSecondsToHMS($workingSeconds);
                }
            }

            $result[] = [
                'user_id' => $userId,
                'user' => $userObj,
                'user_name' => $userObj->name ?? 'Unknown',
                'user_avatar_html' => view('components.user-avatar', [
                    'user' => $userObj,
                    'size' => 'sm'
                ])->render(),
                'date' => $formattedDate,
                'start_time' => $startStr,
                'end_time' => $endStr,
                'shift_working_hour' => $shiftWorkingHour,
                'total_worked_time' => formatSecondsToHMS($totalSeconds),
            ];
        }

        // -------- Sort by latest activity --------
        usort($result, function ($a, $b) use ($userLatestActivity, $userEarliestStart) {

            $aTime = ($userLatestActivity[$a['user_id']] ?? $userEarliestStart[$a['user_id']] ?? null)?->getTimestamp() ?? 0;
            $bTime = ($userLatestActivity[$b['user_id']] ?? $userEarliestStart[$b['user_id']] ?? null)?->getTimestamp() ?? 0;

            if ($aTime === $bTime) {
                return strcmp($a['user_name'], $b['user_name']);
            }

            return $bTime <=> $aTime;
        });

        // -------- Paginate dashboard load --------
        $currentPage = max(1, $page ?? Paginator::resolveCurrentPage());
        $total = count($result);
        $items = array_slice($result, ($currentPage - 1) * $perPage, $perPage);

        return new LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $currentPage,
            ['path' => Paginator::resolveCurrentPath()]
        );
    }

    /**
     * Get active running tasks
     *
     * @param User $user
     * @param int $perPage
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getRunningTasks(User $user, int $perPage = 5): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $accessibleUserIds = User::query()
            ->accessibleBy($user)
            ->pluck('users.id')
            ->push($user->id)
            ->unique()
            ->values()
            ->all();

        return TaskTimeLog::query()
            ->whereIn('user_id', $accessibleUserIds)
            ->where('is_running', true)
            ->with(['user' => function ($q) {
                $q->select('id', 'name')->with('primaryAttachment');
            }, 'task:id,name,estimated_time_seconds,actual_time_seconds'])
            ->paginate($perPage)
            ->through(function ($log) {
                $startedAt = $log->started_at;
                $elapsedSeconds = $startedAt ? $startedAt->diffInSeconds(now()) : 0;

                $task = $log->task;
                $estimatedSeconds = $task ? (int) $task->estimated_time_seconds : 0;
                $actualSeconds = $task ? (int) $task->actual_time_seconds : 0;

                $totalWorkedSeconds = $actualSeconds + $elapsedSeconds;

                $workedTimeFormatted = formatSecondsToHMS($totalWorkedSeconds);
                $estimatedTimeFormatted = $task && $estimatedSeconds > 0
                    ? formatSecondsToHMS($estimatedSeconds)
                    : '--';

                $isOverdue = $estimatedSeconds > 0 && $totalWorkedSeconds > $estimatedSeconds;
                $colorClass = $isOverdue
                    ? 'text-red-500 dark:text-red-400 font-bold'
                    : 'text-success-300 dark:text-success-400 font-bold';

                return [
                    'user' => $log->user,
                    'user_name' => $log->user->name ?? 'Unknown',
                    'user_avatar_html' => view('components.user-avatar', ['user' => $log->user, 'size' => 'sm'])->render(),
                    'task_name' => $task->name ?? 'Unnamed Task',
                    'task_id' => $log->task_id,
                    'estimated_time' => $estimatedTimeFormatted,
                    'worked_time' => $workedTimeFormatted,
                    'color_class' => $colorClass,
                ];
            });
    }

    private function visibleTaskRequestQuery(User $user): Builder
    {
        return app(TaskServices::class)->visibleTaskRequestQuery($user);
    }

    private function visibleTaskTimeChangeRequestQuery(User $user): Builder
    {
        if ($user->is_super_admin) {
            return TaskTimeLogChangeRequest::query()->where('user_id', '!=', $user->id);
        }

        return app(TaskTimeLogChangeRequestService::class)->visibleRequestQuery($user);
    }

    private function visibleHandoffRequestQuery(User $user): Builder
    {
        return app(HandoffServices::class)->visibleRequestQuery($user);
    }

    private function visibleBreakRequestQuery(User $user): Builder
    {
        if ($user->is_super_admin) {
            return BreakWorkRequest::query();
        }

        $accessibleUserIds = User::query()
            ->accessibleBy($user)
            ->pluck('users.id')
            ->push($user->id)
            ->unique()
            ->values()
            ->all();

        return BreakWorkRequest::query()
            ->whereIn('user_id', $accessibleUserIds);
    }

    private function visibleTaskTimeExtendRequestQuery(User $user): Builder
    {
        return app(TaskTimeExtendService::class)->visibleRequestQuery($user);
    }

    /**
     * Get details for a dashboard count tile
     *
     * @param User $user
     * @param string $type
     * @return array
     */
    public function getTileDetails(User $user, string $type): array
    {
        $isProject = str_ends_with($type, '_projects');
        $isTask = str_ends_with($type, '_tasks');

        if (!$isProject && !$isTask) {
            abort(400, 'Invalid tile type');
        }

        $records = [];
        $viewAllUrl = '';
        $title = ucwords(str_replace('_', ' ', $type));

        if ($isProject) {
            $statusType = str_replace('_projects', '', $type); // 'total', 'open', 'in_progress', 'archived', 'completed'

            $query = Project::accessibleBy($user)
                ->with(['customer.profileGrade', 'projectStatus']);

            $statusIds = [];
            if ($statusType !== 'total') {
                $statusIds = ProjectStatus::where('type', $statusType)->pluck('id')->toArray();
                $query->whereIn('status_id', $statusIds);
            }

            $records = $query->latest('projects.created_at')->limit(15)->get();
            $viewAllUrl = route('projects.index', $statusType !== 'total' ? ['status_id' => $statusIds] : []);
        } else {
            $statusType = str_replace('_tasks', '', $type); // 'total', 'pending', 'active', 'archived', 'completed'

            $query = Task::accessibleBy($user)
                ->with(['currentAssignee', 'status']);

            $statusIds = [];
            if ($statusType !== 'total') {
                $statusIds = TaskStatus::where('type', $statusType)->pluck('id')->toArray();
                $query->whereIn('status_id', $statusIds);
            }

            $records = $query->latest('tasks.created_at')->limit(15)->get();
            $viewAllUrl = route('tasks.index', $statusType !== 'total' ? ['status_id' => $statusIds] : []);
        }

        return [
            'records' => $records,
            'title' => $title,
            'viewAllUrl' => $viewAllUrl,
            'isProject' => $isProject,
        ];
    }

    /**
     * Get aggregated projects count grouped by created_at year
     *
     * @param User $user
     * @param array $statusIds
     * @param int|null $month
     * @param string|null $projectFlow
     * @param array $categoryIds
     * @param int|null $customerId
     * @return array
     */
    public function getProjectsCountChartData(User $user, array $statusIds = [], ?int $month = null, ?string $projectFlow = null, array $categoryIds = [], ?int $customerId = null): array
    {
        $query = Project::accessibleBy($user)
            ->whereNotNull('projects.created_at');

        if (!empty($projectFlow) && in_array(strtolower($projectFlow), ['agile', 'linear'], true)) {
            $query->where('projects.project_flow', strtolower($projectFlow));
        }

        if (!empty($categoryIds)) {
            $categoryIds = array_values(array_filter(array_map('intval', (array) $categoryIds)));

            if (!empty($categoryIds)) {
                $query->where(function ($q) use ($categoryIds) {
                    foreach ($categoryIds as $catId) {
                        $q->orWhereJsonContains('projects.project_category_ids', (int) $catId)
                            ->orWhereJsonContains('projects.project_category_ids', (string) $catId);
                    }
                });
            }
        }

        if ($customerId !== null && $customerId > 0) {
            $query->where('projects.customer_id', $customerId);
        }

        if ($month !== null && $month >= 1 && $month <= 12) {
            $query->whereMonth('projects.created_at', $month);
        }

        if (!empty($statusIds)) {
            $query->whereIn('projects.status_id', $statusIds);
        }

        $results = $query
            ->selectRaw('YEAR(projects.created_at) as year, COUNT(projects.id) as count')
            ->groupByRaw('YEAR(projects.created_at)')
            ->orderByRaw('YEAR(projects.created_at) ASC')
            ->get();

        $labels = [];
        $data = [];

        foreach ($results as $row) {
            $labels[] = (int) $row->year;
            $data[] = (int) $row->count;
        }

        return [
            'labels' => $labels,
            'data' => $data,
        ];
    }
}
