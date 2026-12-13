<?php

namespace App\Exports;

use App\Models\BreakWorkRequest;
use App\Models\Team;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class BreakWorkReportExport extends StringValueBinder implements FromCollection, WithCustomStartCell, WithCustomValueBinder, WithEvents, WithHeadings
{
    protected const MIN_COLUMN_WIDTH_INCHES = 1.45;
    protected const MAX_COLUMN_WIDTH_INCHES = 3.06;

    protected Collection $reports;
    protected array $columns;
    protected array $filters;
    protected array $filterSummary;
    protected Carbon $generatedAt;

    public function __construct(Collection $reports, array $columns, array $filters = [], ?Carbon $generatedAt = null)
    {
        $this->reports = $reports->values();
        $this->columns = $columns;
        $this->filters = $filters;
        $this->generatedAt = $generatedAt?->copy()
            ?? Carbon::now((string) config('constants.timezone', config('app.timezone')));
        $this->filterSummary = $this->buildFilterSummary();
    }

    public function collection()
    {
        return $this->reports->map(function ($report) {
            return collect($this->columns)
                ->mapWithKeys(function ($label, $key) use ($report) {
                    return [$label => $this->resolveColumnValue($report, $key)];
                })
                ->all();
        });
    }

    public function headings(): array
    {
        return array_values($this->columns);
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
                $lastDataRow = $headerRow + $this->reports->count();

                $this->writeHeaderSection($sheet, $lastColumn);
                $this->styleTable($sheet, $lastColumn, $headerRow, $lastDataRow);
                $this->applyColumnLayout($sheet, $headerRow, $lastDataRow);
            },
        ];
    }

    protected function resolveColumnValue($report, string $column): string
    {
        $dateFormat = (string) config('constants.date_format', 'Y-m-d');

        return match ($column) {
            'user' => $report->user?->name ?? '-',
            'work_date' => $report->work_date?->format($dateFormat) ?? '--',
            'start_time' => AppServiceProvider::formatAppTime($report->started_at),
            'end_time' => AppServiceProvider::formatAppTime($report->ended_at),
            'duration' => formatSecondsToHMS((int) $report->duration_seconds),
            'description' => filled($report->description) ? (string) $report->description : '--',
            'status' => $this->formatRequestStatus($report->status),
            'processing_status' => $this->formatProcessingStatus($report->processing_status),
            'approved_by' => $report->approvedBy?->name ?? '--',
            'approved_at' => AppServiceProvider::formatAppDateTime($report->approved_at),
            'requested_at' => AppServiceProvider::formatAppDateTime($report->created_at),
            default => '--',
        };
    }

    protected function formatRequestStatus(?string $status): string
    {
        return match ($status) {
            BreakWorkRequest::STATUS_PENDING => 'Pending',
            BreakWorkRequest::STATUS_APPROVED => 'Approved',
            BreakWorkRequest::STATUS_REJECTED => 'Rejected',
            BreakWorkRequest::STATUS_CANCELLED => 'Cancelled',
            default => filled($status) ? ucfirst((string) $status) : '--',
        };
    }

    protected function formatProcessingStatus(?string $status): string
    {
        return match ($status) {
            BreakWorkRequest::PROCESSING_STATUS_PENDING => 'Pending',
            BreakWorkRequest::PROCESSING_STATUS_PROCESSING => 'Processing',
            BreakWorkRequest::PROCESSING_STATUS_COMPLETED => 'Completed',
            BreakWorkRequest::PROCESSING_STATUS_FAILED => 'Failed',
            default => filled($status) ? ucfirst((string) $status) : '--',
        };
    }

    protected function tableStartRow(): int
    {
        return count($this->filterSummary) + 4;
    }

    protected function lastColumnLetter(): string
    {
        return Coordinate::stringFromColumnIndex(max(count($this->columns), 1));
    }

    protected function writeHeaderSection($sheet, string $lastColumn): void
    {
        $sheet->setCellValue('A1', 'Break-to-Work Report');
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
            if ($lastColumn === 'A') {
                $sheet->setCellValue("A{$row}", $label . ': ' . $value);
            } else {
                $sheet->setCellValue("A{$row}", $label . ':');
                $sheet->setCellValue("B{$row}", $value);
                $sheet->mergeCells("B{$row}:{$lastColumn}{$row}");
            }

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

        if ($lastColumn === 'A') {
            $sheet->setCellValue("A{$row}", 'Generated At: ' . $this->generatedAtLabel());
        } else {
            $sheet->setCellValue("A{$row}", 'Generated At:');
            $sheet->setCellValue("B{$row}", $this->generatedAtLabel());
            $sheet->mergeCells("B{$row}:{$lastColumn}{$row}");
        }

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

        $columnKeys = array_keys($this->columns);
        $centeredColumns = [
            'work_date',
            'start_time',
            'end_time',
            'duration',
            'status',
            'processing_status',
            'approved_at',
            'requested_at',
        ];

        foreach ($columnKeys as $index => $columnKey) {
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
        $wrapColumns = ['user', 'description', 'approved_by'];

        foreach (array_keys($this->columns) as $index => $columnKey) {
            $columnLetter = Coordinate::stringFromColumnIndex($index + 1);
            $width = $this->resolveColumnWidth($columnKey, $minWidth, $maxWidth);

            $sheet->getColumnDimension($columnLetter)->setAutoSize(false);
            $sheet->getColumnDimension($columnLetter)->setWidth($width);

            if (in_array($columnKey, $wrapColumns, true)) {
                $sheet->getStyle("{$columnLetter}{$headerRow}:{$columnLetter}" . max($headerRow, $lastDataRow))
                    ->getAlignment()
                    ->setWrapText(true);
            }
        }
    }

    protected function buildFilterSummary(): array
    {
        $summary = [];

        $dateSummary = $this->buildDateRangeSummary();

        if ($dateSummary !== null) {
            $summary['Date Range'] = $dateSummary;
        }

        $teamNames = $this->resolveFilterNames(Team::class, 'teams');
        if ($teamNames !== []) {
            $summary['Teams'] = implode(', ', $teamNames);
        }

        $userNames = $this->resolveFilterNames(User::class, 'user_id');
        if ($userNames !== []) {
            $summary['Users'] = implode(', ', $userNames);
        }

        $status = $this->filters['status'] ?? null;
        if (is_string($status) && in_array(trim($status), BreakWorkRequest::STATUSES, true)) {
            $summary['Request Status'] = $this->formatRequestStatus(trim($status));
        }

        $processingStatus = $this->filters['processing_status'] ?? null;
        if (is_string($processingStatus) && in_array(trim($processingStatus), BreakWorkRequest::PROCESSING_STATUSES, true)) {
            $summary['Processing Status'] = $this->formatProcessingStatus(trim($processingStatus));
        }

        return $summary;
    }

    protected function buildDateRangeSummary(): ?string
    {
        $dateFormat = (string) config('constants.date_format', 'Y-m-d');
        $startDate = $this->parseDateInput($this->filters['start_date'] ?? null);
        $endDate = $this->parseDateInput($this->filters['end_date'] ?? null);

        if ($startDate && $endDate) {
            return $startDate->format($dateFormat) . ' - ' . $endDate->format($dateFormat);
        }

        $singleDate = $startDate ?? $endDate;

        return $singleDate ? $singleDate->format($dateFormat) : null;
    }

    protected function resolveFilterNames(string $modelClass, string $requestKey): array
    {
        $selectedIds = collect($this->filters[$requestKey] ?? [])
            ->flatten()
            ->filter(fn($value) => filled($value))
            ->map(fn($value) => (int) $value)
            ->filter(fn(int $value) => $value > 0)
            ->values();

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

    protected function resolveColumnWidth(string $columnKey, float $minWidth, float $maxWidth): float
    {
        $values = $this->reports->map(fn($report) => $this->resolveColumnValue($report, $columnKey))
            ->push($this->columns[$columnKey] ?? '')
            ->filter(fn($value) => is_string($value));

        $longestLength = $values
            ->map(fn(string $value) => mb_strlen(preg_replace('/\s+/', ' ', trim($value))))
            ->max() ?? 0;

        $calculatedWidth = $longestLength + 2;

        return max($minWidth, min($maxWidth, (float) $calculatedWidth));
    }

    protected function convertInchesToColumnWidth(float $inches): float
    {
        return round($inches * 9.14, 2);
    }
}
