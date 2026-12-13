<?php

namespace App\Services\Reports;

use App\Exports\BreakWorkReportExport;
use App\Models\BreakWorkRequest;
use App\Models\User;
use App\Services\Reports\Concerns\ResolvesTeamUserFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class BreakWorkReportService
{
    use ResolvesTeamUserFilters;

    protected const ALLOWED_PER_PAGE = [5, 10, 15, 20, 30, 50, 100, 250, 500];

    protected const EXPORTABLE_COLUMNS = [
        'user' => 'User',
        'work_date' => 'Work Date',
        'start_time' => 'Start Time',
        'end_time' => 'End Time',
        'duration' => 'Duration',
        'description' => 'Description',
        'status' => 'Request Status',
        'processing_status' => 'Processing Status',
        'approved_by' => 'Approved By',
        'approved_at' => 'Approved At',
        'requested_at' => 'Requested At',
    ];

    public function getColumnLabels(): array
    {
        return self::EXPORTABLE_COLUMNS;
    }

    public function getRequestStatusOptions(): array
    {
        return [
            BreakWorkRequest::STATUS_PENDING => 'Pending',
            BreakWorkRequest::STATUS_APPROVED => 'Approved',
            BreakWorkRequest::STATUS_REJECTED => 'Rejected',
            BreakWorkRequest::STATUS_CANCELLED => 'Cancelled',
        ];
    }

    public function getProcessingStatusOptions(): array
    {
        return [
            BreakWorkRequest::PROCESSING_STATUS_PENDING => 'Pending',
            BreakWorkRequest::PROCESSING_STATUS_PROCESSING => 'Processing',
            BreakWorkRequest::PROCESSING_STATUS_COMPLETED => 'Completed',
            BreakWorkRequest::PROCESSING_STATUS_FAILED => 'Failed',
        ];
    }

    public function resolvePerPage(Request $request): int
    {
        $defaultPerPage = (int) config('constants.per_page_count', 20);
        $perPage = (int) $request->input('per_page', $defaultPerPage);

        return in_array($perPage, self::ALLOWED_PER_PAGE, true)
            ? $perPage
            : $defaultPerPage;
    }

    public function baseQuery(Request $request, array $excludedFilters = []): Builder
    {
        $dateRange = $this->resolveWorkDateRange($request);
        $status = in_array('status', $excludedFilters, true)
            ? null
            : $this->resolveValidOption(
                $request->input('status'),
                BreakWorkRequest::STATUSES
            );
        $processingStatus = in_array('processing_status', $excludedFilters, true)
            ? null
            : $this->resolveValidOption(
                $request->input('processing_status'),
                BreakWorkRequest::PROCESSING_STATUSES
            );
        $userIds = in_array('user_id', $excludedFilters, true)
            || in_array('staff_id', $excludedFilters, true)
            || in_array('users', $excludedFilters, true)
            ? $this->getUserIdsForExcludedUserFilter($request)
            : $this->getScopedUserIds($request);

        $query = BreakWorkRequest::query()
            ->when($status !== null, function (Builder $q) use ($status) {
                $q->where('status', $status);
            })
            ->when($processingStatus !== null, function (Builder $q) use ($processingStatus) {
                $q->where('processing_status', $processingStatus);
            })
            ->when($dateRange['type'] === 'between', function (Builder $q) use ($dateRange) {
                $q->whereBetween('work_date', [
                    $dateRange['start']->toDateString(),
                    $dateRange['end']->toDateString(),
                ]);
            })
            ->when($dateRange['type'] === 'single', function (Builder $q) use ($dateRange) {
                $q->whereDate('work_date', $dateRange['date']->toDateString());
            });

        if ($userIds === []) {
            $query->whereRaw('1 = 0');
        } else {
            $query->whereIn('user_id', $userIds);
        }

        return $query;
    }

    public function filteredQuery(Request $request): Builder
    {
        return $this->baseQuery($request)
            ->with([
                'user:id,name',
                'approvedBy:id,name',
                'task:id,name',
            ])
            ->orderByDesc('work_date')
            ->orderByDesc('started_at')
            ->orderByDesc('id');
    }

    public function getReports(Request $request, int|string|null $perPage = null): LengthAwarePaginator
    {
        $resolvedPerPage = $perPage !== null && in_array((int) $perPage, self::ALLOWED_PER_PAGE, true)
            ? (int) $perPage
            : $this->resolvePerPage($request);

        return $this->filteredQuery($request)
            ->paginate($resolvedPerPage)
            ->withQueryString();
    }

    public function getTotalBreakWorkSeconds(Request $request): int
    {
        return (int) $this->baseQuery($request)
            ->where('status', BreakWorkRequest::STATUS_APPROVED)
            ->where('processing_status', BreakWorkRequest::PROCESSING_STATUS_COMPLETED)
            ->sum('duration_seconds');
    }

    public function getSummaryStats(Request $request): array
    {
        $baseQuery = $this->baseQuery($request);

        $totalBreakWorkSeconds = (int) (clone $baseQuery)
            ->where('status', BreakWorkRequest::STATUS_APPROVED)
            ->where('processing_status', BreakWorkRequest::PROCESSING_STATUS_COMPLETED)
            ->sum('duration_seconds');

        $activeUsers = (int) (clone $baseQuery)
            ->distinct('user_id')
            ->count('user_id');

        $totalRequests = (int) (clone $baseQuery)->count();

        $approvedRequests = (int) (clone $baseQuery)
            ->where('status', BreakWorkRequest::STATUS_APPROVED)
            ->count();

        return [
            'total_break_work_seconds' => $totalBreakWorkSeconds,
            'total_break_work_time' => formatSecondsToHMS($totalBreakWorkSeconds),
            'active_users' => $activeUsers,
            'total_requests' => $totalRequests,
            'approved_requests' => $approvedRequests,
        ];
    }

    public function getFilterUsers(Request $request): Collection
    {
        return $this->baseQuery($request, ['user_id', 'staff_id', 'users'])
            ->join('users', 'users.id', '=', 'break_work_requests.user_id')
            ->select('users.id', 'users.name')
            ->distinct()
            ->orderBy('users.name')
            ->get();
    }

    public function getTeamUserDependencies(Request $request): array
    {
        $teams = $this->getFilterTeams($request);
        $hasExplicitUserFilter = $this->hasExplicitUserFilter($request);

        return [
            'teams' => $teams->map(fn($team) => [
                'id' => $team->id,
                'name' => $team->name,
                'users' => $team->users->map(fn($user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                ])->values(),
            ])->values(),
            'hasExplicitUserFilter' => $hasExplicitUserFilter,
            'hasUserFilterAppliedParameter' => $request->has('user_filter_applied'),
        ];
    }

    public function export(Request $request)
    {
        if (! $this->canExport($request)) {
            throw ValidationException::withMessages([
                'export' => 'Select a Date Range of 31 days or less before exporting the Break-to-Work Report.',
            ]);
        }

        $columns = $this->resolveExportColumns($request);
        $generatedAt = now($this->getAppTimezone());

        return Excel::download(
            new BreakWorkReportExport(
                $this->filteredQuery($request)->get(),
                $columns,
                $this->resolveScopedFilters($request),
                $generatedAt
            ),
            $this->buildExportFilename($request->user()?->id, $generatedAt)
        );
    }

    public function canExport(Request $request): bool
    {
        $hasStart = $request->filled('start_date');
        $hasEnd = $request->filled('end_date');

        if (! $hasStart && ! $hasEnd) {
            return false;
        }

        $startDate = $hasStart ? $this->parseFilterDate($request->input('start_date')) : null;
        $endDate = $hasEnd ? $this->parseFilterDate($request->input('end_date')) : null;

        if (($hasStart && ! $startDate) || ($hasEnd && ! $endDate)) {
            return false;
        }

        if ($startDate && $endDate) {
            if ($startDate->gt($endDate)) {
                return false;
            }

            return $startDate->diffInDays($endDate) + 1 <= 31;
        }

        return true;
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

    public function resolveScopedFilters(Request $request): array
    {
        $filters = $request->all();
        $selectedUserIds = $this->getSanitizedSelectedUserIds($request);
        $accessibleTeamIds = $this->getFilterTeams($request)
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();
        $selectedTeamIds = array_values(array_intersect(
            $accessibleTeamIds,
            $this->getSelectedTeamIds($request)
        ));

        if ($request->has('user_id')) {
            $filters['user_id'] = $selectedUserIds;
        }

        if ($request->has('staff_id')) {
            $filters['staff_id'] = $selectedUserIds;
        }

        if ($request->has('teams') || $request->has('team_id')) {
            $filters['teams'] = $selectedTeamIds;
        }

        return $filters;
    }

    protected function buildExportFilename(?int $userId, Carbon $generatedAt): string
    {
        return sprintf(
            'break_work_report_%s_%s.xlsx',
            $userId ? 'user_' . $userId : 'system',
            $generatedAt->format('Ymd_His')
        );
    }

    protected function getSanitizedSelectedUserIds(Request $request): array
    {
        return array_values(array_intersect(
            $this->getScopedUserIds($request),
            $this->getSelectedUserIds($request)
        ));
    }

    protected function getAccessibleUserIds(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return User::query()
            ->accessibleBy($user)
            ->pluck('users.id')
            ->push($user->id)
            ->map(fn($id) => (int) $id)
            ->filter(fn(int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    protected function resolveWorkDateRange(Request $request): array
    {
        $startDate = $this->parseFilterDate($request->input('start_date'));
        $endDate = $this->parseFilterDate($request->input('end_date'));

        if ($startDate && $endDate) {
            if ($startDate->gt($endDate)) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }

            return [
                'type' => 'between',
                'start' => $startDate,
                'end' => $endDate,
            ];
        }

        if ($startDate || $endDate) {
            return [
                'type' => 'single',
                'date' => $startDate ?? $endDate,
            ];
        }

        return ['type' => null];
    }

    protected function parseFilterDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            $date = Carbon::createFromFormat('Y-m-d', trim($value));
        } catch (\Throwable) {
            return null;
        }

        return $date && $date->format('Y-m-d') === trim($value)
            ? $date
            : null;
    }

    protected function resolveValidOption(mixed $value, array $allowed): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return in_array($trimmed, $allowed, true) ? $trimmed : null;
    }

    protected function getAppTimezone(): string
    {
        return (string) config('constants.timezone', config('app.timezone'));
    }
}
