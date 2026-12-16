<?php

namespace App\Http\Controllers;

use App\Exports\LeaveBalanceReportExport;
use App\Services\Reports\LeaveBalanceReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LeaveReportController extends Controller
{
    protected string $pageTitle;

    public function __construct(
        protected LeaveBalanceReportService $leaveBalanceReportService
    ) {
        $this->pageTitle = 'Leave Balance Report';
    }

    /**
     * Display the Leave Balance Report.
     */
    public function leaveBalance(Request $request): View
    {
        $user = auth()->user();

        abort_unless(
            $user && ($user->is_super_admin || $user->can('reports.leave_balance_view')),
            403
        );

        view()->share([
            'pageTitle' => $this->pageTitle,
        ]);

        $filters = $this->validateAndBuildFilters($request);

        $reports = $this->leaveBalanceReportService
            ->getReportData($filters)
            ->withQueryString();

        $summaryStats = $this->leaveBalanceReportService->getSummaryStats($filters);
        $filterOptions = $this->leaveBalanceReportService->getFilterOptions();
        $perPage = $reports->perPage();
        $canExport = (bool) ($user->is_super_admin || $user->can('reports.leave_balance_export'));

        return view('leave-reports.leave-balance', compact(
            'reports',
            'summaryStats',
            'filterOptions',
            'filters',
            'perPage',
            'canExport'
        ));
    }

    /**
     * Export all matching Leave Balance Report rows to Excel.
     */
    public function leaveBalanceExport(Request $request): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless(
            $user && ($user->is_super_admin || $user->can('reports.leave_balance_export')),
            403
        );

        $filters = $this->validateAndBuildFilters($request);
        $filename = 'leave-balance-report-' . now()->format('Y-m-d') . '.xlsx';

        return Excel::download(
            new LeaveBalanceReportExport($this->leaveBalanceReportService, $filters),
            $filename
        );
    }

    /**
     * Validate request parameters and normalize Leave Balance Report filters.
     */
    protected function validateAndBuildFilters(Request $request): array
    {
        $validated = $request->validate([
            'period_type' => ['nullable', Rule::in([
                LeaveBalanceReportService::PERIOD_CURRENT,
                LeaveBalanceReportService::PERIOD_CUSTOM,
            ])],
            'date_from' => [
                'nullable',
                'required_if:period_type,' . LeaveBalanceReportService::PERIOD_CUSTOM,
                'date',
            ],
            'date_to' => [
                'nullable',
                'required_if:period_type,' . LeaveBalanceReportService::PERIOD_CUSTOM,
                'date',
                'after_or_equal:date_from',
            ],
            'employee_id' => ['nullable'],
            'team_id' => ['nullable'],
            'department_id' => ['nullable'],
            'leave_type_id' => ['nullable'],
            'per_page' => ['nullable', 'integer'],
            'sort_by' => ['nullable', 'string'],
            'sort_dir' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        return [
            'period_type' => $validated['period_type'] ?? LeaveBalanceReportService::PERIOD_CURRENT,
            'date_from' => $validated['date_from'] ?? null,
            'date_to' => $validated['date_to'] ?? null,
            'employee_id' => $request->input('employee_id'),
            'team_id' => $request->input('team_id'),
            'department_id' => $request->input('department_id'),
            'leave_type_id' => $request->input('leave_type_id'),
            'per_page' => $validated['per_page'] ?? config('constants.per_page_count', 20),
            'sort_by' => $validated['sort_by'] ?? null,
            'sort_dir' => $validated['sort_dir'] ?? 'asc',
        ];
    }
}
