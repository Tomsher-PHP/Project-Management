<?php

namespace App\Exports;

use App\Models\Department;
use App\Models\LeaveType;
use App\Models\Team;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\Reports\LeaveBalanceReportService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class LeaveBalanceReportExport implements FromQuery, WithCustomStartCell, WithEvents, WithHeadings, WithMapping
{
    protected const MIN_COLUMN_WIDTH_INCHES = 1.45;
    protected const MAX_COLUMN_WIDTH_INCHES = 3.06;

    protected const COLUMNS = [
        'user' => 'Users',
        'employee_code' => 'Employee Code',
        'team' => 'Team',
        'department' => 'Department',
        'leave_type' => 'Leave Type',
        'leave_period' => 'Leave Period',
        'allocated_days' => 'Allocated Days',
        'used_paid_days' => 'Used Paid Days',
        'used_unpaid_days' => 'Used Unpaid Days',
        'pending_days' => 'Pending Days',
        'available_balance' => 'Available Balance',
    ];

    protected array $filterSummary;
    protected Carbon $generatedAt;

    public function __construct(
        protected LeaveBalanceReportService $leaveBalanceReportService,
        protected array $filters = [],
        ?Carbon $generatedAt = null
    ) {
        $this->generatedAt = $generatedAt?->copy()
            ?? Carbon::now((string) config('constants.timezone', config('app.timezone')));
        $this->filterSummary = $this->buildFilterSummary();
    }

    public function query(): Builder
    {
        return $this->leaveBalanceReportService->getExportQuery($this->filters);
    }

    public function headings(): array
    {
        return array_values(self::COLUMNS);
    }

    public function startCell(): string
    {
        return 'A' . $this->tableStartRow();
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

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = $this->lastColumnLetter();
                $headerRow = $this->tableStartRow();
                $lastDataRow = max($headerRow, (int) $sheet->getHighestRow());

                $this->writeHeaderSection($sheet, $lastColumn);
                $this->styleTable($sheet, $lastColumn, $headerRow, $lastDataRow);
                $this->applyColumnLayout($sheet, $headerRow, $lastDataRow);
            },
        ];
    }

    protected function tableStartRow(): int
    {
        return count($this->filterSummary) + 4;
    }

    protected function lastColumnLetter(): string
    {
        return Coordinate::stringFromColumnIndex(count(self::COLUMNS));
    }

    protected function writeHeaderSection($sheet, string $lastColumn): void
    {
        $sheet->setCellValue('A1', 'Leave Balance Report');
        $sheet->mergeCells("A1:{$lastColumn}1");

        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 16,
                'color' => ['rgb' => '0F172A'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(28);

        $row = 2;

        foreach ($this->filterSummary as $label => $value) {
            $sheet->setCellValue("A{$row}", $label . ':');
            $sheet->setCellValue("B{$row}", $value);
            $sheet->mergeCells("B{$row}:{$lastColumn}{$row}");

            $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
                'font' => [
                    'size' => 10,
                    'color' => ['rgb' => '334155'],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ]);

            $sheet->getStyle("A{$row}")->getFont()->setBold(true);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;
        }

        $sheet->setCellValue("A{$row}", 'Generated At:');
        $sheet->setCellValue("B{$row}", $this->generatedAtLabel());
        $sheet->mergeCells("B{$row}:{$lastColumn}{$row}");

        $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
            'font' => [
                'size' => 10,
                'color' => ['rgb' => '475569'],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $sheet->getRowDimension($row)->setRowHeight(20);

        $spacerRow = $row + 1;
        $sheet->getRowDimension($spacerRow)->setRowHeight(10);
    }

    protected function styleTable($sheet, string $lastColumn, int $headerRow, int $lastDataRow): void
    {
        $headerRange = "A{$headerRow}:{$lastColumn}{$headerRow}";

        $sheet->getStyle($headerRange)->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 11,
                'color' => ['rgb' => '0F172A'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E8EEF9'],
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
                'bottom' => [
                    'borderStyle' => Border::BORDER_MEDIUM,
                    'color' => ['rgb' => '94A3B8'],
                ],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        $sheet->getRowDimension($headerRow)->setRowHeight(24);

        if ($lastDataRow > $headerRow) {
            $bodyRange = 'A' . ($headerRow + 1) . ":{$lastColumn}{$lastDataRow}";

            $sheet->getStyle($bodyRange)->applyFromArray([
                'font' => [
                    'size' => 10,
                    'color' => ['rgb' => '1E293B'],
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'E2E8F0'],
                    ],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ]);

            for ($row = $headerRow + 1; $row <= $lastDataRow; $row++) {
                $sheet->getRowDimension($row)->setRowHeight(22);

                if ((($row - $headerRow) % 2) === 0) {
                    $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()
                        ->setRGB('F8FAFC');
                }
            }
        }

        $sheet->freezePane('A' . ($headerRow + 1));

        $centeredColumns = [
            'leave_period',
            'allocated_days',
            'used_paid_days',
            'used_unpaid_days',
            'pending_days',
            'available_balance',
        ];

        foreach (array_keys(self::COLUMNS) as $index => $columnKey) {
            $columnLetter = Coordinate::stringFromColumnIndex($index + 1);
            $range = "{$columnLetter}{$headerRow}:{$columnLetter}" . max($lastDataRow, $headerRow);

            $sheet->getStyle($range)->getAlignment()->setHorizontal(
                in_array($columnKey, $centeredColumns, true)
                    ? Alignment::HORIZONTAL_CENTER
                    : Alignment::HORIZONTAL_LEFT
            );
        }
    }

    protected function applyColumnLayout($sheet, int $headerRow, int $lastDataRow): void
    {
        $minWidth = $this->convertInchesToColumnWidth(self::MIN_COLUMN_WIDTH_INCHES);
        $maxWidth = $this->convertInchesToColumnWidth(self::MAX_COLUMN_WIDTH_INCHES);

        foreach (array_keys(self::COLUMNS) as $index => $columnKey) {
            $columnLetter = Coordinate::stringFromColumnIndex($index + 1);
            $longestLength = 0;

            for ($row = $headerRow; $row <= $lastDataRow; $row++) {
                $cellValue = (string) $sheet->getCell("{$columnLetter}{$row}")->getValue();
                $length = mb_strlen(preg_replace('/\s+/', ' ', trim($cellValue)));
                if ($length > $longestLength) {
                    $longestLength = $length;
                }
            }

            $width = max($minWidth, min($maxWidth, (float) ($longestLength + 2)));

            $sheet->getColumnDimension($columnLetter)->setAutoSize(false);
            $sheet->getColumnDimension($columnLetter)->setWidth($width);

            if (in_array($columnKey, ['user', 'team', 'department', 'leave_type', 'leave_period'], true)) {
                $sheet->getStyle("{$columnLetter}{$headerRow}:{$columnLetter}" . max($headerRow, $lastDataRow))
                    ->getAlignment()
                    ->setWrapText(true);
            }
        }
    }

    protected function buildFilterSummary(): array
    {
        $summary = [];
        $periodType = $this->filters['period_type'] ?? LeaveBalanceReportService::PERIOD_CURRENT;

        $summary['Leave Period'] = $periodType === LeaveBalanceReportService::PERIOD_CUSTOM
            ? 'Custom Date Range'
            : 'Current Leave Period';

        if ($periodType === LeaveBalanceReportService::PERIOD_CUSTOM) {
            $dateFrom = $this->parseDateInput($this->filters['date_from'] ?? null);
            $dateTo = $this->parseDateInput($this->filters['date_to'] ?? null);

            if ($dateFrom) {
                $summary['Date From'] = AppServiceProvider::formatAppDate($dateFrom->toDateString());
            }

            if ($dateTo) {
                $summary['Date To'] = AppServiceProvider::formatAppDate($dateTo->toDateString());
            }
        }

        $userNames = $this->resolveModelNames(User::class, 'employee_id');
        if ($userNames !== []) {
            $summary['Users'] = implode(', ', $userNames);
        }

        $teamNames = $this->resolveModelNames(Team::class, 'team_id');
        if ($teamNames !== []) {
            $summary['Teams'] = implode(', ', $teamNames);
        }

        $departmentNames = $this->resolveModelNames(Department::class, 'department_id');
        if ($departmentNames !== []) {
            $summary['Departments'] = implode(', ', $departmentNames);
        }

        $leaveTypeNames = $this->resolveModelNames(LeaveType::class, 'leave_type_id');
        if ($leaveTypeNames !== []) {
            $summary['Leave Types'] = implode(', ', $leaveTypeNames);
        }

        return $summary;
    }

    /**
     * @param class-string<\Illuminate\Database\Eloquent\Model> $modelClass
     */
    protected function resolveModelNames(string $modelClass, string $filterKey): array
    {
        $selectedIds = $this->resolveFilterIds([$filterKey]);

        if ($selectedIds->isEmpty()) {
            return [];
        }

        $namesById = $modelClass::query()
            ->whereIn('id', $selectedIds)
            ->pluck('name', 'id');

        return $selectedIds
            ->map(fn (int $id) => $namesById->get($id))
            ->filter(fn ($name) => filled($name))
            ->unique()
            ->values()
            ->all();
    }

    protected function resolveFilterIds(array $keys): Collection
    {
        return collect($keys)
            ->flatMap(function (string $key) {
                $value = $this->filters[$key] ?? [];

                return is_array($value) ? $value : [$value];
            })
            ->filter(fn ($value) => filled($value))
            ->map(fn ($value) => (int) $value)
            ->filter(fn (int $value) => $value > 0)
            ->unique()
            ->values();
    }

    protected function generatedAtLabel(): string
    {
        return sprintf(
            '%s, %s',
            AppServiceProvider::formatAppDate($this->generatedAt),
            AppServiceProvider::formatAppTime($this->generatedAt),
        );
    }

    protected function parseDateInput(mixed $value): ?Carbon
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

    protected function convertInchesToColumnWidth(float $inches): float
    {
        return round($inches * 9.14, 2);
    }
}
