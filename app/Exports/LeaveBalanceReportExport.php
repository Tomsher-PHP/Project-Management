<?php

namespace App\Exports;

use App\Services\Reports\LeaveBalanceReportService;
use Illuminate\Database\Query\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LeaveBalanceReportExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithStyles
{
    public function __construct(
        protected LeaveBalanceReportService $leaveBalanceReportService,
        protected array $filters = []
    ) {
    }

    public function query(): Builder
    {
        return $this->leaveBalanceReportService->getExportQuery($this->filters);
    }

    public function headings(): array
    {
        return [
            'Employee',
            'Employee Code',
            'Team',
            'Department',
            'Leave Type',
            'Leave Period',
            'Allocated Days',
            'Used Paid Days',
            'Used Unpaid Days',
            'Pending Days',
            'Available Balance',
        ];
    }

    /**
     * @param object $row
     */
    public function map($row): array
    {
        $formatted = $this->leaveBalanceReportService->formatReportRow(clone $row);

        return [
            $formatted->employee_name ?: 'N/A',
            $formatted->employee_code ?: 'N/A',
            $formatted->team_names ?: 'N/A',
            $formatted->department_name ?: 'N/A',
            $formatted->leave_type_name ?: 'N/A',
            $formatted->leave_period_label ?: 'N/A',
            (float) $formatted->allocated_days,
            (float) $formatted->used_paid_days,
            (float) $formatted->used_unpaid_days,
            (float) $formatted->pending_days,
            (float) $formatted->available_balance,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => [
                    'bold' => true,
                ],
            ],
        ];
    }
}
