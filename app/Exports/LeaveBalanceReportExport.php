<?php

namespace App\Exports;

use App\Models\Department;
use App\Models\LeaveType;
use App\Models\Team;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\Reports\LeaveBalanceReportService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class LeaveBalanceReportExport implements FromArray, WithCustomStartCell, WithEvents, WithHeadings
{
    protected array $filterSummary;
    protected Carbon $generatedAt;
    protected Collection $leaveTypeColumns;
    protected array $exportRows = [];
    protected array $cellRecords = [];

    public function __construct(
        protected LeaveBalanceReportService $leaveBalanceReportService,
        protected array $filters = [],
        ?Carbon $generatedAt = null
    ) {
        $this->generatedAt = $generatedAt?->copy()
            ?? Carbon::now((string) config('constants.timezone', config('app.timezone')));
        $this->filterSummary = $this->buildFilterSummary();
        $this->prepareExportData();
    }

    public function headings(): array
    {
        return array_merge(
            ['#', 'Users', 'Leave Period'],
            $this->leaveTypeColumns->pluck('name')->all()
        );
    }

    public function array(): array
    {
        return $this->exportRows;
    }

    public function startCell(): string
    {
        return 'A' . $this->tableStartRow();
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

    protected function prepareExportData(): void
    {
        $rows = $this->leaveBalanceReportService
            ->getExportQuery($this->filters)
            ->get()
            ->map(fn(object $row) => $this->leaveBalanceReportService->formatReportRow($row));

        $this->leaveTypeColumns = $rows
            ->unique('leave_type_id')
            ->map(static fn(object $row): object => (object) [
                'id' => $row->leave_type_id,
                'name' => $row->leave_type_name ?: 'N/A',
            ])
            ->values();

        $groupedEmployees = $rows->groupBy('user_id');
        $exportRows = [];
        $cellRecords = [];
        $rowNumber = 0;

        foreach ($groupedEmployees as $employeeRows) {
            $rowNumber++;
            $firstRow = $employeeRows->first();
            $employeeName = $firstRow->employee_name ?: 'N/A';
            $employeeCode = $firstRow->employee_code ?: 'N/A';
            $leaveTypesById = $employeeRows->keyBy('leave_type_id');

            $row = [
                $rowNumber,
                "{$employeeName}\n{$employeeCode}",
                $this->formatLeavePeriodCell($employeeRows, $firstRow),
            ];
            $rowRecords = [];

            foreach ($this->leaveTypeColumns as $colOffset => $leaveTypeCol) {
                $cellRecord = $leaveTypesById->get($leaveTypeCol->id);
                $row[] = $cellRecord
                    ? $this->formatLeaveTypeCell($cellRecord)
                    : 'N/A';
                $rowRecords[$colOffset] = $cellRecord;
            }

            $exportRows[] = $row;
            $cellRecords[] = $rowRecords;
        }

        $this->exportRows = $exportRows;
        $this->cellRecords = $cellRecords;
    }

    protected function formatLeavePeriodCell(Collection $employeeRows, object $firstRow): string
    {
        $distinctPeriods = $employeeRows->pluck('leave_period_label')->unique()->values();

        if ($distinctPeriods->count() === 1) {
            $singlePeriod = (string) $distinctPeriods->first();

            return ($firstRow->has_balance_record && $singlePeriod !== 'N/A')
                ? $singlePeriod
                : 'N/A';
        }

        return $employeeRows
            ->map(static function (object $periodRow): string {
                $typeName = $periodRow->leave_type_name ?: 'N/A';
                $periodLabel = ($periodRow->has_balance_record && $periodRow->leave_period_label !== 'N/A')
                    ? $periodRow->leave_period_label
                    : 'N/A';

                return "{$typeName}: {$periodLabel}";
            })
            ->implode("\n");
    }

    protected function formatLeaveTypeCell(object $cellRecord): string
    {
        $lines = [
            'Allocated: ' . $this->formatDays($cellRecord->allocated_days),
            'Used Paid: ' . $this->formatDays($cellRecord->used_paid_days),
            'Used Unpaid: ' . $this->formatDays($cellRecord->used_unpaid_days),
            'Pending: ' . $this->formatDays($cellRecord->pending_days),
            'Balance: ' . $this->formatDays($cellRecord->available_balance),
        ];

        $balanceMeta = $this->resolveBalanceMeta($cellRecord);
        if ($balanceMeta['status'] !== null) {
            $lines[] = $balanceMeta['status'];
        }

        return implode("\n", $lines);
    }

    protected function resolveMetricColor(float $value, string $positiveHex): string
    {
        return $value > 0 ? $positiveHex : '94A3B8';
    }

    protected function resolveBalanceMeta(object $record): array
    {
        $allocated = (float) $record->allocated_days;
        $balance = (float) $record->available_balance;
        $hasBalance = (bool) $record->has_balance_record;

        if (! $hasBalance) {
            return ['color' => '94A3B8', 'status' => 'Not Allocated'];
        }

        if ($balance > 0) {
            return ['color' => '059669', 'status' => null];
        }

        if ($balance < 0) {
            return ['color' => 'DC2626', 'status' => null];
        }

        if ($allocated > 0) {
            return ['color' => 'DC2626', 'status' => 'Fully Utilised'];
        }

        return ['color' => '94A3B8', 'status' => null];
    }

    protected function buildLeaveTypeRichText(object $cellRecord): RichText
    {
        $richText = new RichText();

        $metrics = [
            ['Allocated: ', $this->formatDays($cellRecord->allocated_days), $this->resolveMetricColor((float) $cellRecord->allocated_days, '2563EB'), false],
            ["\nUsed Paid: ", $this->formatDays($cellRecord->used_paid_days), $this->resolveMetricColor((float) $cellRecord->used_paid_days, '7C3AED'), false],
            ["\nUsed Unpaid: ", $this->formatDays($cellRecord->used_unpaid_days), $this->resolveMetricColor((float) $cellRecord->used_unpaid_days, 'DC2626'), false],
            ["\nPending: ", $this->formatDays($cellRecord->pending_days), $this->resolveMetricColor((float) $cellRecord->pending_days, 'D97706'), false],
        ];

        $balanceMeta = $this->resolveBalanceMeta($cellRecord);
        $metrics[] = ["\nBalance: ", $this->formatDays($cellRecord->available_balance), $balanceMeta['color'], true];

        foreach ($metrics as [$label, $value, $colorHex, $isBold]) {
            $labelRun = $richText->createTextRun($label);
            $labelRun->getFont()->setName('Calibri')->setSize(10)->setBold($isBold)->getColor()->setRGB('1E293B');

            $valueRun = $richText->createTextRun($value);
            $valueRun->getFont()->setName('Calibri')->setSize(10)->setBold($isBold)->getColor()->setRGB($colorHex);
        }

        if ($balanceMeta['status'] !== null) {
            $statusRun = $richText->createTextRun("\n" . $balanceMeta['status']);
            $statusRun->getFont()->setName('Calibri')->setSize(9)->setItalic(true)->getColor()->setRGB($balanceMeta['color']);
        }

        return $richText;
    }

    protected function formatDays(float|int|string $value): string
    {
        $formatted = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

        return $formatted === '-0' || $formatted === '' ? '0' : $formatted;
    }

    protected function tableStartRow(): int
    {
        return count($this->filterSummary) + 4;
    }

    protected function lastColumnLetter(): string
    {
        $columnCount = 3 + $this->leaveTypeColumns->count();

        return Coordinate::stringFromColumnIndex($columnCount);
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
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        $sheet->getRowDimension($headerRow)->setRowHeight(24);
        $sheet->getStyle("A{$headerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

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
                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                    'vertical' => Alignment::VERTICAL_TOP,
                    'wrapText' => true,
                ],
            ]);

            $sheet->getStyle('A' . ($headerRow + 1) . ":A{$lastDataRow}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $columnCount = 3 + $this->leaveTypeColumns->count();

            for ($row = $headerRow + 1; $row <= $lastDataRow; $row++) {
                $rowIdx = $row - ($headerRow + 1);
                $rowRecords = $this->cellRecords[$rowIdx] ?? [];

                foreach ($rowRecords as $colOffset => $cellRecord) {
                    if ($cellRecord === null) {
                        continue;
                    }

                    $colLetter = Coordinate::stringFromColumnIndex(4 + $colOffset);
                    $coordinate = "{$colLetter}{$row}";
                    $sheet->getCell($coordinate)->setValue($this->buildLeaveTypeRichText($cellRecord));

                    $balanceMeta = $this->resolveBalanceMeta($cellRecord);
                    if ($balanceMeta['status'] !== null) {
                        $sheet->getComment($coordinate)->getText()->createTextRun('Status: ' . $balanceMeta['status']);
                    }
                }

                $maxLines = 1;

                for ($colIdx = 1; $colIdx <= $columnCount; $colIdx++) {
                    $colLetter = Coordinate::stringFromColumnIndex($colIdx);
                    $cellText = (string) $sheet->getCell("{$colLetter}{$row}")->getValue();
                    $lineCount = substr_count($cellText, "\n") + 1;
                    if ($lineCount > $maxLines) {
                        $maxLines = $lineCount;
                    }
                }

                $sheet->getRowDimension($row)->setRowHeight(max(24, $maxLines * 15 + 8));

                if ((($row - $headerRow) % 2) === 0) {
                    $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()
                        ->setRGB('F8FAFC');
                }
            }
        }

        // Freeze header row plus # and Users columns (matching sticky Users column on web)
        $sheet->freezePane('C' . ($headerRow + 1));
    }

    protected function applyColumnLayout($sheet, int $headerRow, int $lastDataRow): void
    {
        $columnCount = 3 + $this->leaveTypeColumns->count();

        for ($colIdx = 1; $colIdx <= $columnCount; $colIdx++) {
            $columnLetter = Coordinate::stringFromColumnIndex($colIdx);
            $sheet->getColumnDimension($columnLetter)->setAutoSize(false);

            if ($colIdx === 1) {
                // "#" column
                $sheet->getColumnDimension($columnLetter)->setWidth(7);
                continue;
            }

            $longestLine = 0;

            for ($row = $headerRow; $row <= $lastDataRow; $row++) {
                $cellValue = (string) $sheet->getCell("{$columnLetter}{$row}")->getValue();
                foreach (explode("\n", $cellValue) as $line) {
                    $length = mb_strlen(trim($line));
                    if ($length > $longestLine) {
                        $longestLine = $length;
                    }
                }
            }

            $minWidth = $colIdx === 2 ? 22.0 : ($colIdx === 3 ? 26.0 : 20.0);
            $maxWidth = $colIdx === 3 ? 42.0 : 32.0;
            $width = max($minWidth, min($maxWidth, (float) ($longestLine + 4)));

            $sheet->getColumnDimension($columnLetter)->setWidth($width);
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
            ->map(fn(int $id) => $namesById->get($id))
            ->filter(fn($name) => filled($name))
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
            ->filter(fn($value) => filled($value))
            ->map(fn($value) => (int) $value)
            ->filter(fn(int $value) => $value > 0)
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
}
