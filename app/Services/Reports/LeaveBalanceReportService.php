<?php

namespace App\Services\Reports;

use App\Models\Department;
use App\Models\LeaveType;
use App\Models\Team;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveBalanceReportService
{
    public const PERIOD_CURRENT = 'current';
    public const PERIOD_CUSTOM = 'custom';

    protected const ALLOWED_PER_PAGE = [5, 10, 15, 20, 30, 50, 100, 250, 500];

    /**
     * Retrieve Leave Balance Report rows paginated by user for the given filters.
     */
    public function getReportData(array $filters = []): LengthAwarePaginator
    {
        $perPage = $this->resolvePerPage($filters);
        $userSortDir = ($filters['sort_by'] ?? null) === 'user'
            && strtolower((string) ($filters['sort_dir'] ?? 'asc')) === 'desc'
            ? 'desc'
            : 'asc';

        $baseQuery = $this->buildReportQuery($filters);

        $paginator = DB::query()
            ->fromSub($baseQuery, 'report_rows')
            ->select('report_rows.user_id', 'report_rows.employee_name')
            ->groupBy('report_rows.user_id', 'report_rows.employee_name')
            ->orderBy('report_rows.employee_name', $userSortDir)
            ->orderBy('report_rows.user_id', $userSortDir)
            ->paginate($perPage);

        $pageUserIds = $paginator->getCollection()
            ->pluck('user_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($pageUserIds === []) {
            $paginator->setCollection(collect());

            return $paginator;
        }

        $rowsQuery = $this->buildReportQuery($filters)
            ->whereIn('users.id', $pageUserIds);
        $this->applySorting($rowsQuery, $filters);

        $paginator->setCollection(
            $rowsQuery->get()->map(fn (object $row) => $this->formatReportRow($row))
        );

        return $paginator;
    }

    /**
     * Format a single raw report row for table display or export.
     */
    public function formatReportRow(object $row): object
    {
        $hasBalance = (bool) $row->has_balance_record;

        $row->allocated_days = round((float) $row->allocated_days, 2);
        $row->used_paid_days = round((float) $row->used_paid_days, 2);
        $row->used_unpaid_days = round((float) $row->used_unpaid_days, 2);
        $row->pending_days = round((float) $row->pending_days, 2);
        $row->available_balance = round((float) $row->available_balance, 2);
        $row->partial_overlap_count = (int) ($row->partial_overlap_count ?? 0);
        $row->has_partial_overlap = $row->partial_overlap_count > 0;
        $row->has_balance_record = $hasBalance;
        $row->team_names = $row->team_names ?: null;
        $row->leave_period_label = $hasBalance && $row->valid_from && $row->valid_to
            ? Carbon::parse($row->valid_from)->format('d M Y')
                . ' - '
                . Carbon::parse($row->valid_to)->format('d M Y')
            : 'N/A';

        return $row;
    }

    /**
     * Build the ordered query used for exporting all matching report rows.
     */
    public function getExportQuery(array $filters = []): Builder
    {
        $query = $this->buildReportQuery($filters);
        $this->applySorting($query, $filters);

        return $query;
    }

    /**
     * Apply sorting to the report query.
     */
    protected function applySorting(Builder $query, array $filters): void
    {
        $sortBy = $filters['sort_by'] ?? null;
        $sortDir = strtolower((string) ($filters['sort_dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';

        if ($sortBy === 'user') {
            $query->orderBy('users.name', $sortDir)
                ->orderBy('users.id', $sortDir)
                ->orderBy('leave_types.sort_order')
                ->orderBy('leave_types.name');

            return;
        }

        $query->orderBy('users.name')
            ->orderBy('users.id')
            ->orderBy('leave_types.sort_order')
            ->orderBy('leave_types.name');
    }

    /**
     * Retrieve organisation-wide summary statistics for the complete filtered dataset.
     */
    public function getSummaryStats(array $filters = []): array
    {
        $query = $this->buildReportQuery($filters);

        $stats = DB::query()
            ->fromSub($query, 'report_rows')
            ->selectRaw('
                COUNT(DISTINCT report_rows.user_id) AS total_active_employees,
                COALESCE(SUM(report_rows.allocated_days), 0) AS total_allocated_days,
                COALESCE(SUM(report_rows.used_paid_days), 0) AS total_used_paid_days,
                COALESCE(SUM(report_rows.used_unpaid_days), 0) AS total_used_unpaid_days,
                COALESCE(SUM(report_rows.pending_days), 0) AS total_pending_days,
                COALESCE(SUM(report_rows.available_balance), 0) AS total_available_balance,
                COALESCE(SUM(report_rows.partial_overlap_count), 0) AS total_partial_overlap_requests
            ')
            ->first();

        return [
            'total_active_employees' => (int) ($stats->total_active_employees ?? 0),
            'total_allocated_days' => round((float) ($stats->total_allocated_days ?? 0), 2),
            'total_used_paid_days' => round((float) ($stats->total_used_paid_days ?? 0), 2),
            'total_used_unpaid_days' => round((float) ($stats->total_used_unpaid_days ?? 0), 2),
            'total_pending_days' => round((float) ($stats->total_pending_days ?? 0), 2),
            'total_available_balance' => round((float) ($stats->total_available_balance ?? 0), 2),
            'total_partial_overlap_requests' => (int) ($stats->total_partial_overlap_requests ?? 0),
        ];
    }

    /**
     * Retrieve filter dropdown options for employees, teams, departments, and leave types.
     */
    public function getFilterOptions(): array
    {
        $employees = User::query()
            ->where('is_active', true)
            ->where('delete_status', false)
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name']);

        $teams = Team::query()
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name']);

        $departments = Department::query()
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name']);

        $leaveTypes = LeaveType::query()
            ->where('is_active', true)
            ->where('status', true)
            ->whereNull('deleted_at')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return [
            'employees' => $employees,
            'teams' => $teams,
            'departments' => $departments,
            'leave_types' => $leaveTypes,
        ];
    }

    /**
     * Build the base SQL query combining Active Employees x Relevant Leave Types
     * with currently applicable balances, aggregated usage, and pending leave.
     */
    public function buildReportQuery(array $filters = []): Builder
    {
        $period = $this->resolvePeriod($filters);
        $today = Carbon::today()->toDateString();

        $relevantLeaveTypeIds = $this->resolveRelevantLeaveTypeIds($period, $today);
        $teamSubquery = $this->buildTeamNamesSubquery();
        $usageSubquery = $this->buildUsageSubquery($period, $today);
        $pendingSubquery = $this->buildPendingSubquery($period, $today);

        $query = DB::table('users')
            ->crossJoin('leave_types')
            ->leftJoin('user_details', 'user_details.user_id', '=', 'users.id')
            ->leftJoin('departments', 'departments.id', '=', 'user_details.department_id')
            ->leftJoinSub($teamSubquery, 'user_teams', function ($join) {
                $join->on('user_teams.user_id', '=', 'users.id');
            })
            ->leftJoin('user_leave_balances as ulb', function ($join) use ($period, $today) {
                if ($period['type'] === self::PERIOD_CUSTOM) {
                    $dateFrom = $period['date_from'];
                    $dateTo = $period['date_to'];

                    $join->on('ulb.id', '=', DB::raw('(
                        SELECT ulb_match.id
                        FROM user_leave_balances AS ulb_match
                        WHERE ulb_match.user_id = users.id
                          AND ulb_match.leave_type_id = leave_types.id
                          AND ulb_match.status = 1
                          AND ulb_match.deleted_at IS NULL
                          AND DATE(ulb_match.valid_from) <= ?
                          AND DATE(ulb_match.valid_to) >= ?
                        ORDER BY
                          CASE WHEN DATE(ulb_match.valid_from) <= ? AND DATE(ulb_match.valid_to) >= ? THEN 0 ELSE 1 END ASC,
                          ulb_match.valid_to DESC,
                          ulb_match.id DESC
                        LIMIT 1
                    )'));
                    $join->addBinding([$dateTo, $dateFrom, $today, $today], 'where');
                } else {
                    $join->on('ulb.user_id', '=', 'users.id')
                        ->on('ulb.leave_type_id', '=', 'leave_types.id')
                        ->where('ulb.status', '=', 1)
                        ->whereNull('ulb.deleted_at')
                        ->whereDate('ulb.valid_from', '<=', $today)
                        ->whereDate('ulb.valid_to', '>=', $today);
                }
            })
            ->leftJoinSub($usageSubquery, 'leave_usage', function ($join) {
                $join->on('leave_usage.user_id', '=', 'users.id')
                    ->on('leave_usage.leave_type_id', '=', 'leave_types.id');
            })
            ->leftJoinSub($pendingSubquery, 'leave_pending', function ($join) {
                $join->on('leave_pending.user_id', '=', 'users.id')
                    ->on('leave_pending.leave_type_id', '=', 'leave_types.id');
            })
            ->where('users.is_active', true)
            ->where('users.delete_status', false)
            ->whereNull('users.deleted_at')
            ->whereNull('leave_types.deleted_at')
            ->selectRaw('
                users.id AS user_id,
                users.name AS employee_name,
                user_details.employee_id AS employee_code,
                user_details.department_id AS department_id,
                departments.name AS department_name,
                user_teams.team_names AS team_names,
                leave_types.id AS leave_type_id,
                leave_types.name AS leave_type_name,
                leave_types.code AS leave_type_code,
                leave_types.color AS leave_type_color,
                ulb.valid_from AS valid_from,
                ulb.valid_to AS valid_to,
                CASE WHEN ulb.id IS NOT NULL THEN 1 ELSE 0 END AS has_balance_record,
                COALESCE(ulb.opening_balance, 0) + COALESCE(ulb.carry_forward_balance, 0) AS allocated_days,
                COALESCE(leave_usage.used_paid_days, 0) AS used_paid_days,
                COALESCE(leave_usage.used_unpaid_days, 0) AS used_unpaid_days,
                COALESCE(leave_usage.partial_overlap_count, 0) AS partial_overlap_count,
                COALESCE(leave_pending.pending_days, 0) AS pending_days,
                COALESCE(ulb.current_balance, 0) AS available_balance
            ');

        if ($relevantLeaveTypeIds === []) {
            $query->whereRaw('1 = 0');
        } else {
            $query->whereIn('leave_types.id', $relevantLeaveTypeIds);
        }

        $this->applyFilters($query, $filters);

        return $query;
    }

    /**
     * Resolve and validate the reporting period mode and optional custom date bounds.
     */
    protected function resolvePeriod(array $filters): array
    {
        $periodType = strtolower(trim((string) ($filters['period_type'] ?? self::PERIOD_CURRENT)));

        if (!in_array($periodType, [self::PERIOD_CURRENT, self::PERIOD_CUSTOM], true)) {
            $periodType = self::PERIOD_CURRENT;
        }

        if ($periodType === self::PERIOD_CURRENT) {
            return [
                'type' => self::PERIOD_CURRENT,
                'date_from' => null,
                'date_to' => null,
            ];
        }

        $rawFrom = trim((string) ($filters['date_from'] ?? ''));
        $rawTo = trim((string) ($filters['date_to'] ?? ''));

        if ($rawFrom === '' || $rawTo === '') {
            throw ValidationException::withMessages([
                'date_from' => 'Both start date and end date are required for a custom date range.',
            ]);
        }

        try {
            $from = Carbon::parse($rawFrom)->startOfDay();
            $to = Carbon::parse($rawTo)->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'date_from' => 'Invalid custom date range provided.',
            ]);
        }

        if ($from->gt($to)) {
            throw ValidationException::withMessages([
                'date_from' => 'The start date must be before or equal to the end date.',
            ]);
        }

        return [
            'type' => self::PERIOD_CUSTOM,
            'date_from' => $from->toDateString(),
            'date_to' => $to->toDateString(),
        ];
    }

    /**
     * Resolve pagination size from filters.
     */
    protected function resolvePerPage(array $filters): int
    {
        $defaultPerPage = (int) config('constants.per_page_count', 20);
        $perPage = (int) ($filters['per_page'] ?? $defaultPerPage);

        return in_array($perPage, self::ALLOWED_PER_PAGE, true)
            ? $perPage
            : $defaultPerPage;
    }

    /**
     * Determine relevant leave types: all active leave types plus any non-deleted
     * historical leave types that have balances or requests in the reporting period.
     *
     * @return array<int, int>
     */
    protected function resolveRelevantLeaveTypeIds(array $period, string $today): array
    {
        $activeIds = DB::table('leave_types')
            ->where('is_active', true)
            ->where('status', true)
            ->whereNull('deleted_at')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $balanceTypeQuery = DB::table('user_leave_balances')
            ->where('status', 1)
            ->whereNull('deleted_at');

        if ($period['type'] === self::PERIOD_CUSTOM) {
            $balanceTypeQuery->whereDate('valid_from', '<=', $period['date_to'])
                ->whereDate('valid_to', '>=', $period['date_from']);
        } else {
            $balanceTypeQuery->whereDate('valid_from', '<=', $today)
                ->whereDate('valid_to', '>=', $today);
        }

        $balanceTypeIds = $balanceTypeQuery
            ->distinct()
            ->pluck('leave_type_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $requestTypeQuery = DB::table('leave_requests')
            ->whereNull('deleted_at')
            ->whereIn('status', ['approved', 'pending']);

        if ($period['type'] === self::PERIOD_CUSTOM) {
            $dateFrom = $period['date_from'];
            $dateTo = $period['date_to'];

            $requestTypeQuery->where(function ($q) use ($dateFrom, $dateTo) {
                $q->where(function ($approved) use ($dateFrom, $dateTo) {
                    $approved->where('status', 'approved')
                        ->whereDate('approved_from_date', '<=', $dateTo)
                        ->whereDate('approved_to_date', '>=', $dateFrom);
                })->orWhere(function ($pending) use ($dateFrom, $dateTo) {
                    $pending->where('status', 'pending')
                        ->whereDate('requested_from_date', '<=', $dateTo)
                        ->whereDate('requested_to_date', '>=', $dateFrom);
                });
            });
        } else {
            $requestTypeQuery->whereExists(function ($sub) use ($today) {
                $sub->selectRaw('1')
                    ->from('user_leave_balances as ulb_rt')
                    ->whereColumn('ulb_rt.user_id', 'leave_requests.user_id')
                    ->whereColumn('ulb_rt.leave_type_id', 'leave_requests.leave_type_id')
                    ->where('ulb_rt.status', 1)
                    ->whereNull('ulb_rt.deleted_at')
                    ->whereDate('ulb_rt.valid_from', '<=', $today)
                    ->whereDate('ulb_rt.valid_to', '>=', $today);
            });
        }

        $requestTypeIds = $requestTypeQuery
            ->distinct()
            ->pluck('leave_type_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $candidateIds = array_values(array_unique(array_merge(
            $activeIds,
            $balanceTypeIds,
            $requestTypeIds
        )));

        if ($candidateIds === []) {
            return [];
        }

        return DB::table('leave_types')
            ->whereIn('id', $candidateIds)
            ->whereNull('deleted_at')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Pre-aggregate active team names per user so multi-team membership never duplicates rows.
     */
    protected function buildTeamNamesSubquery(): Builder
    {
        return DB::table('team_user as tu')
            ->join('teams as t', function ($join) {
                $join->on('t.id', '=', 'tu.team_id')
                    ->whereNull('t.deleted_at');
            })
            ->whereNull('tu.deleted_at')
            ->where('tu.is_active', true)
            ->groupBy('tu.user_id')
            ->selectRaw("
                tu.user_id,
                GROUP_CONCAT(DISTINCT t.name ORDER BY t.name SEPARATOR ', ') AS team_names
            ");
    }

    /**
     * Pre-aggregate approved paid and unpaid leave days per (user_id, leave_type_id).
     *
     * In Custom Date Range mode, only requests fully contained within date_from..date_to
     * are included in used_paid_days/used_unpaid_days; partially overlapping requests are
     * counted separately in partial_overlap_count so they can be disclosed without proration.
     */
    protected function buildUsageSubquery(array $period, string $today): Builder
    {
        $query = DB::table('leave_requests as lr')
            ->where('lr.status', 'approved')
            ->whereNull('lr.deleted_at')
            ->whereNotNull('lr.approved_from_date')
            ->whereNotNull('lr.approved_to_date')
            ->groupBy('lr.user_id', 'lr.leave_type_id');

        if ($period['type'] === self::PERIOD_CUSTOM) {
            $dateFrom = $period['date_from'];
            $dateTo = $period['date_to'];

            return $query
                ->whereDate('lr.approved_from_date', '<=', $dateTo)
                ->whereDate('lr.approved_to_date', '>=', $dateFrom)
                ->selectRaw(
                    'lr.user_id,
                    lr.leave_type_id,
                    COALESCE(SUM(CASE WHEN lr.approved_from_date >= ? AND lr.approved_to_date <= ? THEN lr.paid_days ELSE 0 END), 0) AS used_paid_days,
                    COALESCE(SUM(CASE WHEN lr.approved_from_date >= ? AND lr.approved_to_date <= ? THEN lr.unpaid_days ELSE 0 END), 0) AS used_unpaid_days,
                    COALESCE(SUM(CASE WHEN lr.approved_from_date < ? OR lr.approved_to_date > ? THEN 1 ELSE 0 END), 0) AS partial_overlap_count',
                    [$dateFrom, $dateTo, $dateFrom, $dateTo, $dateFrom, $dateTo]
                );
        }

        // Current Leave Period: match against each user's & leave type's active validity period.
        return $query
            ->selectRaw('
                lr.user_id,
                lr.leave_type_id,
                COALESCE(SUM(lr.paid_days), 0) AS used_paid_days,
                COALESCE(SUM(lr.unpaid_days), 0) AS used_unpaid_days,
                0 AS partial_overlap_count
            ')
            ->join('user_leave_balances as ulb_u', function ($join) use ($today) {
                $join->on('ulb_u.user_id', '=', 'lr.user_id')
                    ->on('ulb_u.leave_type_id', '=', 'lr.leave_type_id')
                    ->where('ulb_u.status', '=', 1)
                    ->whereNull('ulb_u.deleted_at')
                    ->whereDate('ulb_u.valid_from', '<=', $today)
                    ->whereDate('ulb_u.valid_to', '>=', $today);
            })
            ->whereColumn('lr.approved_from_date', '<=', 'ulb_u.valid_to')
            ->whereColumn('lr.approved_to_date', '>=', 'ulb_u.valid_from');
    }

    /**
     * Pre-aggregate pending leave duration per (user_id, leave_type_id).
     */
    protected function buildPendingSubquery(array $period, string $today): Builder
    {
        $query = DB::table('leave_requests as lr')
            ->where('lr.status', 'pending')
            ->whereNull('lr.deleted_at')
            ->groupBy('lr.user_id', 'lr.leave_type_id')
            ->selectRaw('
                lr.user_id,
                lr.leave_type_id,
                COALESCE(SUM(lr.duration), 0) AS pending_days
            ');

        if ($period['type'] === self::PERIOD_CUSTOM) {
            $query->whereDate('lr.requested_from_date', '<=', $period['date_to'])
                ->whereDate('lr.requested_to_date', '>=', $period['date_from']);

            return $query;
        }

        // Current Leave Period: match against each user's & leave type's active validity period.
        return $query->join('user_leave_balances as ulb_p', function ($join) use ($today) {
            $join->on('ulb_p.user_id', '=', 'lr.user_id')
                ->on('ulb_p.leave_type_id', '=', 'lr.leave_type_id')
                ->where('ulb_p.status', '=', 1)
                ->whereNull('ulb_p.deleted_at')
                ->whereDate('ulb_p.valid_from', '<=', $today)
                ->whereDate('ulb_p.valid_to', '>=', $today);
        })
            ->whereColumn('lr.requested_from_date', '<=', 'ulb_p.valid_to')
            ->whereColumn('lr.requested_to_date', '>=', 'ulb_p.valid_from');
    }

    /**
     * Apply employee, team, department, and leave type filters.
     */
    protected function applyFilters(Builder $query, array $filters): void
    {
        $employeeIds = $this->normalizeIdFilter($filters['employee_id'] ?? null);
        if ($employeeIds !== []) {
            $query->whereIn('users.id', $employeeIds);
        }

        $departmentIds = $this->normalizeIdFilter($filters['department_id'] ?? null);
        if ($departmentIds !== []) {
            $query->whereIn('user_details.department_id', $departmentIds);
        }

        $leaveTypeIds = $this->normalizeIdFilter($filters['leave_type_id'] ?? null);
        if ($leaveTypeIds !== []) {
            $query->whereIn('leave_types.id', $leaveTypeIds);
        }

        $teamIds = $this->normalizeIdFilter($filters['team_id'] ?? null);
        if ($teamIds !== []) {
            $query->whereExists(function ($sub) use ($teamIds) {
                $sub->selectRaw('1')
                    ->from('team_user as tu_filter')
                    ->join('teams as t_filter', function ($join) {
                        $join->on('t_filter.id', '=', 'tu_filter.team_id')
                            ->whereNull('t_filter.deleted_at');
                    })
                    ->whereColumn('tu_filter.user_id', 'users.id')
                    ->whereIn('tu_filter.team_id', $teamIds)
                    ->whereNull('tu_filter.deleted_at')
                    ->where('tu_filter.is_active', true);
            });
        }
    }

    /**
     * Normalize a scalar or array ID filter into an array of positive integers.
     *
     * @return array<int, int>
     */
    protected function normalizeIdFilter(mixed $value): array
    {
        if ($value === null || $value === '' || $value === []) {
            return [];
        }

        $items = is_array($value) ? $value : [$value];

        return array_values(array_unique(array_filter(
            array_map(static fn ($id) => is_numeric($id) ? (int) $id : 0, $items),
            static fn (int $id) => $id > 0
        )));
    }
}
