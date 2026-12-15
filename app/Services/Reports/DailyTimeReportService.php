<?php

namespace App\Services\Reports;

use App\Exports\DailyTimeReportExport;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\TaskTimeLog;
use App\Models\User;
use App\Models\UserShiftAssignment;
use App\Services\Reports\Concerns\ResolvesTeamUserFilters;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class DailyTimeReportService
{
    use ResolvesTeamUserFilters;

    protected const DATE_RANGE_REQUEST_KEY = 'daily_time_report.date_range';

    protected const EXPORTABLE_COLUMNS = [
        'user' => 'User',
        'date' => 'Date',
        'shift_name' => 'Shift Name',
        'shift_time_from' => 'Shift Start',
        'shift_time_to' => 'Shift End',
        'start_time' => 'Start Time',
        'end_time' => 'End Time',
        'worked_time' => 'Worked Hours',
        'shift_hour' => 'Shift Hours',
    ];

    public function getColumnLabels(): array
    {
        return self::EXPORTABLE_COLUMNS;
    }

    public function normalizeRequestFilters(Request $request): void
    {
        if (! $this->hasDateFilterSelection($request)) {
            return;
        }

        $dateRange = $this->resolveDateRange($request);
        $request->attributes->set(self::DATE_RANGE_REQUEST_KEY, $dateRange);

        $normalizedFilters = [];

        if ($request->filled('from_date') && $dateRange['start']) {
            $normalizedFilters['from_date'] = $dateRange['start']->toDateString();
        }

        if ($request->filled('to_date') && $dateRange['end']) {
            $normalizedFilters['to_date'] = $dateRange['end']->toDateString();
        }

        if ($normalizedFilters !== []) {
            $request->merge($normalizedFilters);
        }
    }

    public function getReportData(Request $request, int|string $perPage): array
    {
        $rows = $this->buildRows($request);

        return [
            'reports' => $this->paginateRows($rows, (int) $perPage, $request),
            'users' => $this->getFilterUsers($request),
            'teams' => $this->getFilterTeams($request),
            'shifts' => $this->getFilterShifts($request),
            'columns' => $this->getColumnLabels(),
            'summaryStats' => [
                'total_users' => $rows->pluck('user_id')->unique()->count(),
                'total_records' => $rows->count(),
                'total_worked_time' => formatSecondsToHMS(
                    (int) $rows->sum('total_worked_seconds')
                ),
            ],
            'canExport' => $this->hasAppliedFilters($request),
        ];
    }

    public function export(Request $request)
    {
        $this->normalizeRequestFilters($request);

        if (! $this->hasAppliedFilters($request)) {
            throw ValidationException::withMessages([
                'export' => 'Apply at least one filter before exporting the Daily Time Report.',
            ]);
        }

        $generatedAt = now((string) config('constants.timezone', config('app.timezone')));

        return Excel::download(
            new DailyTimeReportExport(
                $this->buildRows($request),
                $this->resolveExportColumns($request),
                $request->all(),
                $generatedAt
            ),
            $this->buildExportFilename($generatedAt)
        );
    }

    public function getFilterUsers(Request $request): Collection
    {
        $userIds = $this->getUserIdsForExcludedUserFilter($request);

        if ($userIds === []) {
            return collect();
        }

        return User::query()
            ->active()
            ->whereIn('id', $userIds)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();
    }

    public function hasAppliedFilters(Request $request): bool
    {
        $dateRange = $this->resolveDateRange($request);

        return $dateRange['start'] !== null
            || $dateRange['end'] !== null
            || $this->resolveSelectedUserIds($request) !== []
            || $this->isTeamsFilterApplied($request)
            || $this->resolveSelectedShiftIds($request) !== [];
    }

    public function resolveExportColumns(Request $request): array
    {
        return $this->resolveExportColumnsFromFilters($request->all());
    }

    public function resolveExportColumnsFromFilters(array $filters): array
    {
        $allowedColumns = $this->getColumnLabels();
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

        $columns = collect($allowedColumns)
            ->filter(fn($_label, $key) => $requestedLookup->has($key))
            ->all();

        return $columns !== [] ? $columns : $allowedColumns;
    }

    protected function buildRows(Request $request): Collection
    {
        $timezone = (string) config('constants.timezone', 'UTC');
        $dateFormat = (string) config('constants.date_format', 'Y-m-d');
        $timeFormat = (string) config('constants.time_format', 'H:i');
        $nowLocal = now($timezone);

        $dateRange = $this->resolveDateRange($request);
        $userIds = $this->getScopedUserIds($request);
        $selectedShiftIds = $this->resolveSelectedShiftIds($request);

        if ($userIds === [] || ! $dateRange['has_data']) {
            return collect();
        }

        $users = User::query()
            ->active()
            ->whereIn('id', $userIds)
            ->with(['shiftAssignments.weekends', 'primaryAttachment'])
            ->get()
            ->keyBy('id');

        $rangeStartLocal = $dateRange['start']?->copy()->startOfDay();
        $rangeEndExclusiveLocal = $dateRange['end']
            ? $dateRange['end']->copy()->addDay()->startOfDay()
            : $nowLocal->copy();

        $logsQuery = $this->getBaseLogsQuery($dateRange, $userIds, $nowLocal);

        $logs = $logsQuery->get();

        $aggregates = [];

        foreach ($logs as $log) {
            if (! $log->user || ! $log->started_at) {
                continue;
            }

            $startedAtLocal = $log->started_at->copy()->timezone($timezone);
            $endedAtLocal = $log->ended_at?->copy()->timezone($timezone);

            $cursor = $startedAtLocal->copy()->startOfDay();
            if ($rangeStartLocal && $cursor->lessThan($rangeStartLocal)) {
                $cursor = $rangeStartLocal->copy();
            }

            $effectiveEndLocal = $endedAtLocal
                ? ($endedAtLocal->lessThan($nowLocal) ? $endedAtLocal : $nowLocal->copy())
                : $nowLocal->copy();

            if ($dateRange['end']) {
                $rangeEndCapLocal = $dateRange['end']->isSameDay($nowLocal)
                    ? $nowLocal->copy()
                    : $rangeEndExclusiveLocal->copy();

                if ($effectiveEndLocal->greaterThan($rangeEndCapLocal)) {
                    $effectiveEndLocal = $rangeEndCapLocal;
                }
            }

            while ($cursor->lt($rangeEndExclusiveLocal) && $cursor->lt($effectiveEndLocal)) {
                $dayStartLocal = $cursor->copy();
                $dayEndLocal = $dayStartLocal->copy()->addDay();
                $dayEffectiveEndLocal = $dayStartLocal->isSameDay($nowLocal)
                    ? $nowLocal->copy()
                    : $dayEndLocal->copy();

                $segmentStart = $startedAtLocal->greaterThan($dayStartLocal)
                    ? $startedAtLocal
                    : $dayStartLocal->copy();

                $rawEnd = $endedAtLocal ?? $dayEffectiveEndLocal->copy();
                $segmentEnd = $rawEnd->lessThan($dayEffectiveEndLocal)
                    ? $rawEnd
                    : $dayEffectiveEndLocal->copy();

                if ($segmentEnd->greaterThan($segmentStart)) {
                    $rowKey = $log->user_id . '|' . $dayStartLocal->toDateString();

                    if (! isset($aggregates[$rowKey])) {
                        $userModel = $users->get($log->user_id) ?? $log->user;

                        $aggregates[$rowKey] = [
                            'user_id' => $log->user_id,
                            'user' => $userModel,
                            'date' => $dayStartLocal->copy(),
                            'earliest_start' => null,
                            'latest_end' => null,
                            'latest_activity_at' => null,
                            'total_worked_seconds' => 0,
                            'has_running' => false,
                        ];
                    }

                    if (! $log->is_running) {
                        $seconds = $segmentStart->diffInSeconds($segmentEnd);
                        if ($seconds > 0) {
                            $aggregates[$rowKey]['total_worked_seconds'] += $seconds;
                        }
                    }

                    if (
                        ! $aggregates[$rowKey]['earliest_start'] ||
                        $segmentStart->lessThan($aggregates[$rowKey]['earliest_start'])
                    ) {
                        $aggregates[$rowKey]['earliest_start'] = $segmentStart->copy();
                    }

                    if (
                        ! $aggregates[$rowKey]['latest_activity_at'] ||
                        $segmentEnd->greaterThan($aggregates[$rowKey]['latest_activity_at'])
                    ) {
                        $aggregates[$rowKey]['latest_activity_at'] = $segmentEnd->copy();
                    }

                    if ($log->is_running) {
                        $aggregates[$rowKey]['has_running'] = true;
                    } elseif (
                        ! $aggregates[$rowKey]['latest_end'] ||
                        $segmentEnd->greaterThan($aggregates[$rowKey]['latest_end'])
                    ) {
                        $aggregates[$rowKey]['latest_end'] = $segmentEnd->copy();
                    }
                }

                $cursor->addDay();
            }
        }

        $matrixStartDate = $rangeStartLocal?->copy();
        if (! $matrixStartDate) {
            $minLogDate = null;
            foreach ($logs as $log) {
                if ($log->started_at) {
                    $logStartLocal = $log->started_at->copy()->timezone($timezone)->startOfDay();
                    if (! $minLogDate || $logStartLocal->lessThan($minLogDate)) {
                        $minLogDate = $logStartLocal;
                    }
                }
            }
            $matrixStartDate = $minLogDate ?? $nowLocal->copy()->startOfDay();
        }

        $matrixEndDate = $dateRange['end']
            ? $dateRange['end']->copy()->startOfDay()
            : $nowLocal->copy()->startOfDay();

        if ($matrixEndDate->greaterThan($nowLocal->copy()->startOfDay())) {
            $matrixEndDate = $nowLocal->copy()->startOfDay();
        }

        if ($matrixStartDate->greaterThan($matrixEndDate)) {
            $matrixStartDate = $matrixEndDate->copy();
        }

        $matrixDates = [];
        $cursorDate = $matrixStartDate->copy();
        while ($cursorDate->lessThanOrEqualTo($matrixEndDate)) {
            $matrixDates[] = $cursorDate->copy();
            $cursorDate->addDay();
        }

        foreach ($userIds as $userId) {
            $user = $users->get($userId);
            if (! $user) {
                continue;
            }

            foreach ($matrixDates as $date) {
                $rowKey = $userId . '|' . $date->toDateString();

                if (! isset($aggregates[$rowKey])) {
                    $aggregates[$rowKey] = [
                        'user_id' => $userId,
                        'user' => $user,
                        'date' => $date->copy(),
                        'earliest_start' => null,
                        'latest_end' => null,
                        'latest_activity_at' => null,
                        'total_worked_seconds' => 0,
                        'has_running' => false,
                    ];
                }
            }
        }

        $leavesByUser = $this->getLeavesByUser($userIds, $matrixStartDate, $matrixEndDate);
        $holidays = $this->getHolidaysForRange($matrixStartDate, $matrixEndDate);

        $rows = collect($aggregates)->map(function (array $row) use ($dateFormat, $timeFormat, $leavesByUser, $holidays) {
            /** @var Carbon $selectedDate */
            $selectedDate = $row['date'];
            $user = $row['user'];
            $holiday = $this->resolveHolidayForUserOnDate($holidays, $user, $selectedDate);
            $holidayLabel = $holiday ? (trim((string) $holiday->name) ?: 'Public Holiday') : null;
            $leave = $this->resolveLeaveForDate($leavesByUser->get($row['user_id']), $selectedDate);
            $leaveLabel = $this->formatLeaveLabel($leave);
            $leaveColor = $leave?->leaveType?->color ?: null;
            $shiftDetails = $this->resolveShiftDetails(
                $user,
                $selectedDate,
                $row['earliest_start'],
                $row['latest_end'],
                $row['has_running'],
                $timeFormat,
                $leaveLabel,
                $holidayLabel
            );
            $totalWorkedSeconds = (int) $row['total_worked_seconds'];
            $hasWorkedTime = $totalWorkedSeconds > 0 || $row['earliest_start'] !== null;

            $totalWorkedTimeDisplay = '--';
            if ($totalWorkedSeconds > 0) {
                $totalWorkedTimeDisplay = formatSecondsToHMS($totalWorkedSeconds);
            } elseif ($row['earliest_start'] !== null) {
                $totalWorkedTimeDisplay = formatSecondsToHMS($totalWorkedSeconds);
            }

            return [
                'user_id' => $row['user_id'],
                'user' => $user,
                'user_name' => $user->name ?? 'Unknown',
                'date' => $selectedDate->format($dateFormat),
                'shift_id' => $shiftDetails['shift_id'],
                'shift_name' => $shiftDetails['shift_name'],
                'shift_color_code' => $shiftDetails['shift_color_code'],
                'shift_time_from' => $shiftDetails['shift_time_from'],
                'shift_time_to' => $shiftDetails['shift_time_to'],
                'start_time' => $row['earliest_start']
                    ? $row['earliest_start']->format($timeFormat)
                    : '--',
                'start_time_status' => $shiftDetails['start_time_status'],
                'end_time' => $row['has_running']
                    ? 'Running'
                    : ($row['latest_end'] ? $row['latest_end']->format($timeFormat) : '--'),
                'end_time_status' => $shiftDetails['end_time_status'],
                'shift_working_hour' => $shiftDetails['shift_working_hour'],
                'shift_working_seconds' => $shiftDetails['shift_working_seconds'],
                'is_holiday' => $shiftDetails['is_holiday'],
                'is_on_leave' => $shiftDetails['is_on_leave'],
                'leave_color' => $shiftDetails['is_holiday'] ? null : $leaveColor,
                'total_worked_time' => $totalWorkedTimeDisplay,
                'total_worked_seconds' => $totalWorkedSeconds,
                'worked_time_status' => $shiftDetails['is_holiday']
                    ? ($hasWorkedTime ? 'success' : null)
                    : ($shiftDetails['is_non_working_day']
                        ? 'success'
                        : ($shiftDetails['shift_working_seconds'] !== null
                            ? ($totalWorkedSeconds >= $shiftDetails['shift_working_seconds'] ? 'success' : 'danger')
                            : null)),
                'sort_date' => $selectedDate->toDateString(),
                'latest_activity_timestamp' => $row['latest_activity_at']?->getTimestamp() ?? 0,
                'earliest_start' => $row['earliest_start'],
                'latest_end' => $row['latest_end'],
                'has_running' => $row['has_running'],
            ];
        })
            ->when($selectedShiftIds !== [], function (Collection $rows) use ($selectedShiftIds) {
                return $rows->filter(fn(array $row) => in_array((int) ($row['shift_id'] ?? 0), $selectedShiftIds, true));
            })
            ->values();

        return $this->sortRows($rows, $request);
    }

    protected function sortRows(Collection $rows, Request $request): Collection
    {
        $sortBy = (string) $request->input('sort_by');
        $sortDir = strtolower((string) $request->input('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        if (! in_array($sortBy, ['user', 'date', 'start_time', 'end_time', 'worked_time'], true)) {
            return $rows->sort(function (array $left, array $right) {
                if ($left['sort_date'] !== $right['sort_date']) {
                    return strcmp($right['sort_date'], $left['sort_date']);
                }

                if ($left['latest_activity_timestamp'] !== $right['latest_activity_timestamp']) {
                    return $right['latest_activity_timestamp'] <=> $left['latest_activity_timestamp'];
                }

                return strcmp($left['user_name'], $right['user_name']);
            })->values()->map(function (array $row) {
                unset($row['sort_date'], $row['latest_activity_timestamp'], $row['earliest_start'], $row['latest_end'], $row['has_running']);

                return $row;
            });
        }

        $sorted = $rows->sort(function (array $left, array $right) use ($sortBy, $sortDir) {
            $comparison = $this->compareSortValues($left, $right, $sortBy);

            if ($comparison === 0) {
                if ($left['sort_date'] !== $right['sort_date']) {
                    $comparison = strcmp($right['sort_date'], $left['sort_date']);
                } else {
                    $comparison = strcasecmp((string) ($left['user_name'] ?? ''), (string) ($right['user_name'] ?? ''));
                }
            }

            return $sortDir === 'desc' ? -$comparison : $comparison;
        });

        return $sorted->values()->map(function (array $row) {
            unset($row['sort_date'], $row['latest_activity_timestamp'], $row['earliest_start'], $row['latest_end'], $row['has_running']);

            return $row;
        });
    }

    protected function compareSortValues(array $left, array $right, string $sortBy): int
    {
        switch ($sortBy) {
            case 'user':
                return strcasecmp((string) ($left['user_name'] ?? ''), (string) ($right['user_name'] ?? ''));

            case 'date':
                return strcmp((string) ($left['sort_date'] ?? ''), (string) ($right['sort_date'] ?? ''));

            case 'worked_time':
                return ((int) ($left['total_worked_seconds'] ?? 0)) <=> ((int) ($right['total_worked_seconds'] ?? 0));

            case 'start_time':
                $leftStart = $left['earliest_start']?->getTimestamp();
                $rightStart = $right['earliest_start']?->getTimestamp();

                if ($leftStart === null && $rightStart === null) {
                    return 0;
                }
                if ($leftStart === null) {
                    return 1;
                }
                if ($rightStart === null) {
                    return -1;
                }

                return $leftStart <=> $rightStart;

            case 'end_time':
                $leftEnd = ! empty($left['has_running'])
                    ? PHP_INT_MAX
                    : $left['latest_end']?->getTimestamp();
                $rightEnd = ! empty($right['has_running'])
                    ? PHP_INT_MAX
                    : $right['latest_end']?->getTimestamp();

                if ($leftEnd === null && $rightEnd === null) {
                    return 0;
                }
                if ($leftEnd === null) {
                    return 1;
                }
                if ($rightEnd === null) {
                    return -1;
                }

                return $leftEnd <=> $rightEnd;

            default:
                return 0;
        }
    }

    protected function getBaseLogsQuery(array $dateRange, array $userIds, Carbon $nowLocal)
    {
        $rangeEndExclusiveLocal = $dateRange['end']
            ? $dateRange['end']->copy()->addDay()->startOfDay()
            : $nowLocal->copy();

        $queryEndLocal = $dateRange['end'] && $dateRange['end']->isSameDay($nowLocal)
            ? $nowLocal->copy()
            : ($dateRange['end'] ? $rangeEndExclusiveLocal->copy() : $nowLocal->copy());

        $logsQuery = TaskTimeLog::query()
            ->whereIn('user_id', $userIds)
            ->where('started_at', '<=', $queryEndLocal->copy()->timezone('UTC'))
            ->with([
                'user' => function ($query) {
                    $query->select('id', 'name')
                        ->with(['shiftAssignments.weekends', 'primaryAttachment']);
                },
            ]);

        $rangeStartLocal = $dateRange['start']?->copy()->startOfDay();

        if ($rangeStartLocal) {
            $logsQuery->where(function ($query) use ($rangeStartLocal) {
                $query->whereNull('ended_at')
                    ->orWhere('ended_at', '>', $rangeStartLocal->copy()->timezone('UTC'));
            });
        }

        return $logsQuery;
    }

    public function getFilterShifts(Request $request): Collection
    {
        $userIds = $this->getAccessibleUserIds($request->user());

        if ($userIds === []) {
            return collect();
        }

        return UserShiftAssignment::query()
            ->whereIn('user_id', $userIds)
            ->whereNotNull('shift_id')
            ->select('shift_id', 'shift_name')
            ->get()
            ->map(fn(UserShiftAssignment $assignment) => (object) [
                'id' => (int) $assignment->shift_id,
                'name' => $assignment->shift_name,
            ])
            ->unique('id')
            ->sortBy('name')
            ->values();
    }

    protected function resolveShiftDetails(User $user, Carbon $selectedDate, ?Carbon $actualStart, ?Carbon $actualEnd, bool $hasRunning, string $timeFormat, ?string $leaveLabel = null, ?string $holidayLabel = null): array
    {
        $assignment = $this->resolveShiftAssignmentForDate($user, $selectedDate);
        $isHoliday = $holidayLabel !== null;
        $isOnLeave = ! $isHoliday && $leaveLabel !== null;

        if (! $assignment) {
            return [
                'shift_id' => null,
                'shift_name' => '--',
                'shift_color_code' => null,
                'shift_time_from' => '--',
                'shift_time_to' => '--',
                'shift_working_hour' => $isHoliday ? $holidayLabel : ($isOnLeave ? $leaveLabel : '--'),
                'shift_working_seconds' => null,
                'start_time_status' => $isHoliday ? ($actualStart ? 'success' : null) : 'success',
                'end_time_status' => $isHoliday ? ((! $hasRunning && $actualEnd) ? 'success' : null) : 'success',
                'is_holiday' => $isHoliday,
                'is_on_leave' => $isOnLeave,
                'is_non_working_day' => true,
            ];
        }

        $weekNumber = (int) ceil($selectedDate->day / 7);
        $isWeekend = $assignment->weekends
            ->where('weekday', $selectedDate->dayOfWeek)
            ->where('week_number', $weekNumber)
            ->isNotEmpty();

        $shiftStart = $this->resolveShiftBoundary($selectedDate, $assignment->time_from);
        $shiftEnd = $this->resolveShiftBoundary($selectedDate, $assignment->time_to);

        if ($shiftEnd->lessThanOrEqualTo($shiftStart)) {
            $shiftEnd->addDay();
        }

        if ($isHoliday) {
            $shiftWorkingHour = $holidayLabel;
            $workingSeconds = null;
        } elseif ($isOnLeave) {
            $shiftWorkingHour = $leaveLabel;
            $workingSeconds = null;
        } elseif ($isWeekend) {
            $shiftWorkingHour = 'Day Off';
            $workingSeconds = null;
        } else {
            $workingSeconds = max(
                0,
                $shiftStart->diffInSeconds($shiftEnd) - (int) ($assignment->break_duration ?? 0)
            );

            $shiftWorkingHour = formatSecondsToHMS($workingSeconds);
        }

        $baseShiftName = $assignment->shift_name ?: '--';
        $isNonWorkingDay = $isHoliday || $isOnLeave || $isWeekend;

        return [
            'shift_id' => $assignment->shift_id ? (int) $assignment->shift_id : null,
            'shift_name' => $isWeekend ? $baseShiftName . ' (Day Off)' : $baseShiftName,
            'shift_color_code' => $assignment->color_code ?: null,
            'shift_time_from' => $isWeekend ? '--' : $shiftStart->format($timeFormat),
            'shift_time_to' => $isWeekend ? '--' : $shiftEnd->format($timeFormat),
            'shift_working_hour' => $shiftWorkingHour,
            'shift_working_seconds' => $workingSeconds,
            'start_time_status' => $isHoliday
                ? ($actualStart ? 'success' : null)
                : ($isNonWorkingDay
                    ? 'success'
                    : ($actualStart
                        ? ($actualStart->lessThanOrEqualTo($shiftStart->copy()->addSeconds(60)) ? 'success' : 'danger')
                        : null)),
            'end_time_status' => $isHoliday
                ? ((! $hasRunning && $actualEnd) ? 'success' : null)
                : ($isNonWorkingDay
                    ? 'success'
                    : ((! $hasRunning && $actualEnd)
                        ? ($actualEnd->greaterThanOrEqualTo($shiftEnd) ? 'success' : 'danger')
                        : null)),
            'is_holiday' => $isHoliday,
            'is_on_leave' => $isOnLeave,
            'is_non_working_day' => $isNonWorkingDay,
        ];
    }

    protected function getHolidaysForRange(Carbon $startDate, Carbon $endDate): Collection
    {
        return Holiday::query()
            ->where('is_active', true)
            ->whereDate('from_date', '<=', $endDate->toDateString())
            ->whereDate('to_date', '>=', $startDate->toDateString())
            ->with([
                'users:id',
                'shifts:id',
            ])
            ->orderBy('id')
            ->get();
    }

    protected function resolveHolidayForUserOnDate(Collection $holidays, User $user, Carbon $selectedDate): ?Holiday
    {
        if ($holidays->isEmpty()) {
            return null;
        }

        $dateString = $selectedDate->toDateString();
        $timezone = (string) config('constants.timezone', 'UTC');

        return $holidays->first(function (Holiday $holiday) use ($user, $selectedDate, $dateString, $timezone) {
            $fromDate = $holiday->from_date?->toDateString();
            $toDate = $holiday->to_date?->toDateString();

            if ($fromDate === null || $toDate === null || $fromDate > $dateString || $toDate < $dateString) {
                return false;
            }

            if ($holiday->applied_to === 'all_users') {
                return true;
            }

            if ($holiday->applied_to === 'user') {
                return $holiday->users->contains('id', $user->id);
            }

            if ($holiday->applied_to === 'shift') {
                $holidayShiftIds = $holiday->shifts
                    ->pluck('id')
                    ->map(fn($id) => (int) $id)
                    ->filter(fn(int $id) => $id > 0)
                    ->all();

                if ($holidayShiftIds === []) {
                    return false;
                }

                if (! $user->relationLoaded('shiftAssignments')) {
                    return $holiday->appliesToUserOnDate($user, $selectedDate);
                }

                return $user->shiftAssignments->contains(function ($assignment) use ($selectedDate, $timezone, $holidayShiftIds) {
                    if (! in_array((int) $assignment->shift_id, $holidayShiftIds, true)) {
                        return false;
                    }

                    $dateFrom = $assignment->date_from
                        ? Carbon::parse($assignment->date_from, $timezone)->startOfDay()
                        : null;
                    $dateTo = $assignment->date_to
                        ? Carbon::parse($assignment->date_to, $timezone)->endOfDay()
                        : null;

                    if ($dateFrom && $selectedDate->lt($dateFrom)) {
                        return false;
                    }

                    if ($dateTo && $selectedDate->gt($dateTo)) {
                        return false;
                    }

                    return true;
                });
            }

            return false;
        });
    }

    protected function getLeavesByUser(array $userIds, Carbon $startDate, Carbon $endDate): Collection
    {
        if ($userIds === []) {
            return collect();
        }

        return LeaveRequest::query()
            ->with('leaveType:id,name,color')
            ->whereIn('user_id', $userIds)
            ->whereIn('status', ['pending', 'approved'])
            ->whereRaw(
                'DATE(COALESCE(approved_from_date, requested_from_date)) <= ?',
                [$endDate->toDateString()]
            )
            ->whereRaw(
                'DATE(COALESCE(approved_to_date, requested_to_date)) >= ?',
                [$startDate->toDateString()]
            )
            ->orderByRaw("CASE WHEN status = 'approved' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get()
            ->groupBy('user_id');
    }

    protected function resolveLeaveForDate(?Collection $userLeaves, Carbon $selectedDate): ?LeaveRequest
    {
        if (! $userLeaves || $userLeaves->isEmpty()) {
            return null;
        }

        $dateString = $selectedDate->toDateString();

        return $userLeaves->first(function (LeaveRequest $leave) use ($dateString) {
            $fromDate = ($leave->approved_from_date ?? $leave->requested_from_date)?->toDateString();
            $toDate = ($leave->approved_to_date ?? $leave->requested_to_date)?->toDateString();

            return $fromDate !== null
                && $toDate !== null
                && $fromDate <= $dateString
                && $toDate >= $dateString;
        });
    }

    protected function formatLeaveLabel(?LeaveRequest $leave): ?string
    {
        if (! $leave) {
            return null;
        }

        $leaveTypeName = trim((string) ($leave->leaveType?->name ?? ''));

        if ($leaveTypeName === '') {
            return 'On Leave';
        }

        $label = 'On ' . $leaveTypeName;

        if (! preg_match('/leave$/i', $leaveTypeName)) {
            $label .= ' Leave';
        }

        return $label;
    }

    protected function resolveShiftBoundary(Carbon $selectedDate, mixed $time): Carbon
    {
        $timeValue = $time instanceof Carbon
            ? $time->format('H:i:s')
            : Carbon::parse($time)->format('H:i:s');

        return $selectedDate->copy()->setTimeFromTimeString($timeValue);
    }

    protected function resolveShiftAssignmentForDate(User $user, Carbon $selectedDate)
    {
        if (! $user->relationLoaded('shiftAssignments')) {
            return null;
        }

        $timezone = (string) config('constants.timezone', 'UTC');

        return $user->shiftAssignments
            ->filter(function ($assignment) use ($selectedDate, $timezone) {
                $dateFrom = $assignment->date_from
                    ? Carbon::parse($assignment->date_from, $timezone)->startOfDay()
                    : null;
                $dateTo = $assignment->date_to
                    ? Carbon::parse($assignment->date_to, $timezone)->endOfDay()
                    : null;

                if ($dateFrom && $selectedDate->lt($dateFrom)) {
                    return false;
                }

                if ($dateTo && $selectedDate->gt($dateTo)) {
                    return false;
                }

                return true;
            })
            ->sortByDesc(fn($assignment) => $assignment->date_from ?? '')
            ->first();
    }

    protected function paginateRows(Collection $rows, int $perPage, Request $request): LengthAwarePaginator
    {
        $page = max(1, (int) $request->input('page', 1));
        $perPage = max(1, $perPage);
        $offset = ($page - 1) * $perPage;

        return new LengthAwarePaginator(
            $rows->slice($offset, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );
    }

    protected function getAccessibleUserIds(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $ids = User::query()
            ->active()
            ->accessibleBy($user)
            ->pluck('users.id');

        if ($user->is_active) {
            $ids->push($user->id);
        }

        return $ids
            ->map(fn($id) => (int) $id)
            ->filter(fn(int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    protected function buildExportFilename(Carbon $generatedAt): string
    {
        return sprintf(
            'daily_time_report_%s.xlsx',
            $generatedAt->format('Ymd_His')
        );
    }

    protected function resolveSelectedUserIds(Request $request): array
    {
        return $this->getSelectedUserIds($request);
    }

    protected function isTeamsFilterApplied(Request $request): bool
    {
        return $this->getSelectedTeamIds($request) !== []
            && ! $request->has('user_filter_applied')
            && ! $this->hasExplicitUserFilter($request);
    }

    protected function resolveSelectedShiftIds(Request $request): array
    {
        $value = $request->input('shift_id', []);

        if (! is_array($value)) {
            $value = [$value];
        }

        return collect($value)
            ->filter(fn($item) => filled($item))
            ->map(fn($item) => (int) $item)
            ->filter(fn(int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    protected function resolveDateRange(Request $request): array
    {
        $cachedDateRange = $request->attributes->get(self::DATE_RANGE_REQUEST_KEY);

        if (is_array($cachedDateRange)) {
            return [
                'start' => $cachedDateRange['start']?->copy(),
                'end' => $cachedDateRange['end']?->copy(),
                'has_data' => (bool) $cachedDateRange['has_data'],
            ];
        }

        $timezone = (string) config('constants.timezone', 'UTC');
        $today = now($timezone)->startOfDay();

        $startDate = $this->parseDate($request->input('from_date'));
        $endDate = $this->parseDate($request->input('to_date'));

        if (! $startDate && ! $endDate) {
            return [
                'start' => null,
                'end' => null,
                'has_data' => true,
            ];
        }

        if ($startDate && $endDate && $startDate->gt($endDate)) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        if ($startDate && ! $endDate) {
            $endDate = $startDate->copy();
        }

        if (! $startDate && $endDate) {
            $startDate = null;
        }

        if ($endDate && $endDate->gt($today)) {
            $endDate = $today->copy();
        }

        return [
            'start' => $startDate?->copy(),
            'end' => $endDate?->copy(),
            'has_data' => ! $startDate || ! $endDate || $startDate->lte($endDate),
        ];
    }

    protected function hasDateFilterSelection(Request $request): bool
    {
        return $request->filled('from_date') || $request->filled('to_date');
    }

    protected function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $rawValue = trim($value);
        $timezone = (string) config('constants.timezone', 'UTC');
        $formats = collect([
            (string) config('constants.date_format', 'Y-m-d'),
            'Y-m-d',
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
