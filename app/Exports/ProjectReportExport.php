<?php

namespace App\Exports;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ServiceType;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ProjectReportExport implements FromCollection, WithCustomStartCell, WithEvents, WithHeadings
{
    protected const MIN_COLUMN_WIDTH_INCHES = 1.45;

    protected const MAX_COLUMN_WIDTH_INCHES = 3.06;

    protected Collection $rows;

    protected array $columns;

    protected array $filters;

    protected array $filterSummary;

    protected Carbon $generatedAt;

    public function __construct(
        Collection $projects,
        array $columns,
        array $filters = [],
        ?Carbon $generatedAt = null
    ) {
        $this->rows = $this->buildRows($projects);
        $this->columns = $columns;
        $this->filters = $filters;
        $this->generatedAt = $generatedAt?->copy()
            ?? Carbon::now((string) config('constants.timezone', config('app.timezone')));
        $this->filterSummary = $this->buildFilterSummary();
    }

    public function collection(): Collection
    {
        return $this->rows->values()->map(function (array $row) {
            return collect($this->columns)
                ->mapWithKeys(function ($label, $key) use ($row) {
                    return [$label => $this->resolveColumnValue(
                        $row['project'],
                        $row['timeline'],
                        $key
                    )];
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
                $lastDataRow = $headerRow + $this->rows->count();

                $this->writeHeaderSection($sheet, $lastColumn);
                $this->styleTable($sheet, $lastColumn, $headerRow, $lastDataRow);
                $this->applyColumnLayout($sheet, $headerRow, $lastDataRow);
                $this->applyIndicatorStyles($sheet, $headerRow);
            },
        ];
    }

    protected function resolveColumnValue($project, $timeline, string $column): string
    {
        $metrics = $this->resolveTimelineMetrics($timeline);
        $progressPercentage = $this->calculateProgressPercentage(
            $metrics['estimated_seconds'],
            $metrics['actual_seconds']
        );
        $customerProgressPercentage = $this->calculateProgressPercentage(
            $metrics['customer_estimated_seconds'],
            $metrics['actual_seconds']
        );

        return match ($column) {
            'project_name' => $project->name ?? '-',
            'project_code' => $project->project_code ?: '-',
            'customer' => $project->customer?->name ?? '-',
            'sales_person' => $project->salesPerson?->name ?? '-',
            'service' => $project->serviceTypes->pluck('name')->filter()->implode(', ') ?: '-',
            'timeline' => $timeline?->name ?? '-',
            'timeline_status' => $timeline?->report_status_label ?? '-',
            'start_date' => AppServiceProvider::formatAppDate($timeline?->start_date, '-'),
            'end_date' => AppServiceProvider::formatAppDate($timeline?->end_date, '-'),
            'customer_end_date' => AppServiceProvider::formatAppDate($timeline?->customer_end_date, '-'),
            'estimated_hours' => $timeline ? formatSecondsToHoursMinutes($metrics['estimated_seconds']) : '-',
            'customer_estimated_hours' => $timeline ? formatSecondsToHoursMinutes($metrics['customer_estimated_seconds']) : '-',
            'actual_hours' => $timeline ? formatSecondsToHoursMinutes($metrics['actual_seconds']) : '-',
            'progress' => $timeline ? $progressPercentage . '%' : '-',
            'customer_progress' => $timeline ? $customerProgressPercentage . '%' : '-',
            'priority' => $this->resolvePriorityLabel($project->priority),
            'milestone_status' => sprintf(
                '%d / %d',
                (int) ($project->completed_milestones ?? 0),
                (int) ($project->total_milestones ?? 0)
            ),
            'status' => $project->projectStatus?->name ?? '-',
            'stage' => $project->projectStage?->name ?? '-',
            'created_at' => AppServiceProvider::formatAppDate($project->created_at, '-'),
            default => '-',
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
        $sheet->setCellValue('A1', 'Project Report');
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

        foreach ($columnKeys as $index => $columnKey) {
            $columnLetter = Coordinate::stringFromColumnIndex($index + 1);
            $range = "{$columnLetter}{$headerRow}:{$columnLetter}" . max($lastDataRow, $headerRow);

            $sheet->getStyle($range)->getAlignment()->setHorizontal(
                in_array($columnKey, ['start_date', 'end_date', 'customer_end_date', 'created_at', 'estimated_hours', 'customer_estimated_hours', 'actual_hours', 'progress', 'customer_progress', 'milestone_status'], true)
                    ? Alignment::HORIZONTAL_CENTER
                    : Alignment::HORIZONTAL_LEFT
            );
        }
    }

    protected function applyColumnLayout($sheet, int $headerRow, int $lastDataRow): void
    {
        $minWidth = $this->convertInchesToColumnWidth(self::MIN_COLUMN_WIDTH_INCHES);
        $maxWidth = $this->convertInchesToColumnWidth(self::MAX_COLUMN_WIDTH_INCHES);
        $wrapColumns = ['project_name', 'customer', 'sales_person', 'service', 'timeline', 'timeline_status', 'status', 'stage'];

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

    protected function applyIndicatorStyles($sheet, int $headerRow): void
    {
        $columnIndexes = array_flip(array_keys($this->columns));

        $this->rows->values()->each(function (array $exportRow, $index) use ($sheet, $headerRow, $columnIndexes) {
            $project = $exportRow['project'];
            $timeline = $exportRow['timeline'];
            $rowNumber = $headerRow + $index + 1;
            $metrics = $this->resolveTimelineMetrics($timeline);

            if ($timeline && isset($columnIndexes['actual_hours'])) {
                $actualHoursColumn = Coordinate::stringFromColumnIndex($columnIndexes['actual_hours'] + 1);
                $actualHoursColor = $metrics['actual_seconds'] <= $metrics['estimated_seconds'] ? '16A34A' : 'DC2626';

                $sheet->getStyle("{$actualHoursColumn}{$rowNumber}")->applyFromArray([
                    'font' => [
                        'bold' => true,
                        'color' => ['rgb' => $actualHoursColor],
                    ],
                ]);
            }

            if ($timeline && isset($columnIndexes['progress'])) {
                $this->applyProgressBadgeStyle(
                    $sheet,
                    Coordinate::stringFromColumnIndex($columnIndexes['progress'] + 1) . $rowNumber,
                    $metrics['estimated_seconds'],
                    $metrics['actual_seconds']
                );
            }

            if ($timeline && isset($columnIndexes['customer_progress'])) {
                $this->applyProgressBadgeStyle(
                    $sheet,
                    Coordinate::stringFromColumnIndex($columnIndexes['customer_progress'] + 1) . $rowNumber,
                    $metrics['customer_estimated_seconds'],
                    $metrics['actual_seconds']
                );
            }

            if (isset($columnIndexes['status'])) {
                $statusColumn = Coordinate::stringFromColumnIndex($columnIndexes['status'] + 1);
                $this->applyColorBadgeStyle(
                    $sheet,
                    "{$statusColumn}{$rowNumber}",
                    $project->projectStatus?->color
                );
            }

            if ($timeline && isset($columnIndexes['timeline_status'])) {
                $timelineStatusColumn = Coordinate::stringFromColumnIndex($columnIndexes['timeline_status'] + 1);
                $isActive = (int) ($timeline?->status ?? 0) === \App\Models\ProjectTimeline::STATUS_ACTIVE;

                $sheet->getStyle("{$timelineStatusColumn}{$rowNumber}")->applyFromArray([
                    'font' => [
                        'bold' => true,
                        'color' => ['rgb' => $isActive ? '166534' : '475569'],
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => $isActive ? 'DCFCE7' : 'F1F5F9'],
                    ],
                ]);
            }

            if (isset($columnIndexes['stage'])) {
                $stageColumn = Coordinate::stringFromColumnIndex($columnIndexes['stage'] + 1);
                $this->applyColorBadgeStyle(
                    $sheet,
                    "{$stageColumn}{$rowNumber}",
                    $project->projectStage?->color
                );
            }

            if (isset($columnIndexes['priority'])) {
                $priorityColumn = Coordinate::stringFromColumnIndex($columnIndexes['priority'] + 1);
                $this->applyPriorityStyle(
                    $sheet,
                    "{$priorityColumn}{$rowNumber}",
                    $project->priority
                );
            }
        });
    }

    protected function buildFilterSummary(): array
    {
        $summary = [];

        if (filled($this->filters['name'] ?? null)) {
            $summary['Name'] = trim((string) $this->filters['name']);
        }

        $createdDateSummary = $this->buildDateRangeSummary('created_start_date', 'created_end_date');

        if ($createdDateSummary !== null) {
            $summary['Created Date Range'] = $createdDateSummary;
        }

        $dateSummary = $this->buildDateRangeSummary();

        if ($dateSummary !== null) {
            $summary['Timeline'] = $dateSummary;
        }

        $projectFlows = $this->resolveProjectFlowLabels();

        if ($projectFlows !== []) {
            $summary['Project Flow'] = implode(', ', $projectFlows);
        }

        foreach (
            [
                'Project' => [Project::class, 'id'],
                'Customer' => [Customer::class, 'customer_id'],
                'Service Type' => [ServiceType::class, 'service_type_ids'],
                'Project Status' => [ProjectStatus::class, 'status_id'],
            ] as $label => [$modelClass, $requestKey]
        ) {
            $names = $this->resolveFilterNames($modelClass, $requestKey);

            if ($names !== []) {
                $summary[$label] = implode(', ', $names);
            }
        }

        $priorities = $this->resolvePriorityLabelsFromFilters();

        if ($priorities !== []) {
            $summary['Priority'] = implode(', ', $priorities);
        }

        return $summary;
    }

    protected function buildDateRangeSummary(string $startKey = 'start_date', string $endKey = 'end_date'): ?string
    {
        $startDate = $this->parseDateInput($this->filters[$startKey] ?? null);
        $endDate = $this->parseDateInput($this->filters[$endKey] ?? null);

        if ($startDate && $endDate) {
            if ($startDate->gt($endDate)) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }

            return AppServiceProvider::formatAppDate($startDate->toDateString())
                . ' - ' .
                AppServiceProvider::formatAppDate($endDate->toDateString());
        }

        $singleDate = $startDate ?? $endDate;

        return $singleDate
            ? AppServiceProvider::formatAppDate($singleDate->toDateString())
            : null;
    }

    protected function resolveProjectFlowLabels(): array
    {
        $selectedFlows = collect($this->filters['project_flow'] ?? [])
            ->flatten()
            ->map(fn($value) => trim((string) $value))
            ->filter()
            ->values();

        if ($selectedFlows->isEmpty()) {
            return [];
        }

        $flowLabels = collect(config('project_constants.project_flows', []));

        return $selectedFlows
            ->map(fn(string $flow) => $flowLabels->get($flow))
            ->filter(fn($label) => filled($label))
            ->unique()
            ->values()
            ->all();
    }

    protected function resolvePriorityLabelsFromFilters(): array
    {
        $selectedPriorities = collect($this->filters['priority'] ?? [])
            ->flatten()
            ->map(fn($value) => trim((string) $value))
            ->filter()
            ->values();

        if ($selectedPriorities->isEmpty()) {
            return [];
        }

        return $selectedPriorities
            ->map(fn(string $priority) => $this->resolvePriorityLabel($priority))
            ->filter(fn(string $label) => $label !== '-')
            ->unique()
            ->values()
            ->all();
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

    protected function resolvePriorityLabel(?string $priority): string
    {
        if (! filled($priority)) {
            return '-';
        }

        return config('project_constants.project_priorities.' . $priority . '.label')
            ?? ucfirst(str_replace('_', ' ', $priority));
    }

    protected function calculateProgressPercentage(int $estimatedSeconds, int $actualSeconds): string
    {
        $percentage = $estimatedSeconds > 0
            ? round(($actualSeconds / $estimatedSeconds) * 100, 2)
            : 0;

        return rtrim(rtrim(number_format((float) $percentage, 2, '.', ''), '0'), '.');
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

    protected function applyProgressBadgeStyle($sheet, string $cell, int $estimatedSeconds, int $actualSeconds): void
    {
        $progressPalette = $this->resolveProgressPalette($estimatedSeconds, $actualSeconds);

        $sheet->getStyle($cell)->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => $progressPalette['text']],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => $progressPalette['fill']],
            ],
        ]);
    }

    protected function resolveProgressPalette(int $estimatedSeconds, int $actualSeconds): array
    {
        if ($estimatedSeconds <= 0) {
            return [
                'fill' => 'E5E7EB',
                'text' => '475569',
            ];
        }

        $progressPercentage = $estimatedSeconds > 0
            ? ($actualSeconds / $estimatedSeconds) * 100
            : 0;

        return match (true) {
            $progressPercentage <= 90 => ['fill' => 'DCFCE7', 'text' => '16A34A'],
            $progressPercentage <= 100 => ['fill' => 'FFEDD5', 'text' => 'EA580C'],
            default => ['fill' => 'FEE2E2', 'text' => 'DC2626'],
        };
    }

    protected function applyPriorityStyle($sheet, string $cell, ?string $priority): void
    {
        $palette = $this->resolvePriorityPalette($priority);

        if ($palette === null) {
            return;
        }

        $sheet->getStyle($cell)->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => $palette['text']],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => $palette['fill']],
            ],
        ]);
    }

    protected function resolvePriorityPalette(?string $priority): ?array
    {
        if (! filled($priority)) {
            return null;
        }

        $configuredColor = (string) config('project_constants.project_priorities.' . $priority . '.color', '');

        return match ($configuredColor) {
            'red' => ['fill' => 'DC2626', 'text' => 'FFFFFF'],
            'orange' => ['fill' => 'F97316', 'text' => 'FFFFFF'],
            'yellow' => ['fill' => 'EAB308', 'text' => 'FFFFFF'],
            'green' => ['fill' => '22C55E', 'text' => 'FFFFFF'],
            default => ['fill' => 'E2E8F0', 'text' => '0F172A'],
        };
    }

    protected function applyColorBadgeStyle($sheet, string $cell, ?string $rawColor): void
    {
        $color = $this->normalizeHexColor($rawColor) ?? '94A3B8';

        $sheet->getStyle($cell)->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => $this->resolveContrastTextColor($color)],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => $color],
            ],
        ]);
    }

    protected function normalizeHexColor(?string $color): ?string
    {
        if (! is_string($color)) {
            return null;
        }

        $normalized = ltrim(trim($color), '#');

        if (preg_match('/^[0-9a-fA-F]{3}$/', $normalized) === 1) {
            return strtoupper(implode('', array_map(
                fn(string $char) => $char . $char,
                str_split($normalized)
            )));
        }

        if (preg_match('/^[0-9a-fA-F]{6}$/', $normalized) === 1) {
            return strtoupper($normalized);
        }

        return null;
    }

    protected function resolveContrastTextColor(string $hexColor): string
    {
        [$red, $green, $blue] = sscanf($hexColor, '%02x%02x%02x');

        $brightness = (($red * 299) + ($green * 587) + ($blue * 114)) / 1000;

        return $brightness >= 160 ? '0F172A' : 'FFFFFF';
    }

    protected function resolveTimelineMetrics($timeline): array
    {
        return [
            'estimated_seconds' => max(0, (int) ($timeline?->report_estimated_seconds ?? $timeline?->estimated_time_seconds ?? 0)),
            'customer_estimated_seconds' => max(0, (int) ($timeline?->report_customer_estimated_seconds ?? $timeline?->customer_estimate_seconds ?? 0)),
            'actual_seconds' => max(0, (int) ($timeline?->report_actual_seconds ?? $timeline?->actual_time_seconds ?? 0)),
        ];
    }

    protected function resolveColumnWidth(string $columnKey, float $minWidth, float $maxWidth): float
    {
        $values = $this->rows->map(fn(array $row) => $this->resolveColumnValue(
            $row['project'],
            $row['timeline'],
            $columnKey
        ))
            ->push($this->columns[$columnKey] ?? '')
            ->filter(fn($value) => is_string($value));

        $longestLength = $values
            ->map(fn(string $value) => mb_strlen(preg_replace('/\s+/', ' ', trim($value))))
            ->max() ?? 0;

        $calculatedWidth = $longestLength + 2;

        return max($minWidth, min($maxWidth, (float) $calculatedWidth));
    }

    protected function buildRows(Collection $projects): Collection
    {
        return $projects->values()->flatMap(function ($project) {
            $timelines = $project->relationLoaded('reportTimelines')
                ? $project->reportTimelines
                : collect();

            if ($timelines->isEmpty()) {
                return [[
                    'project' => $project,
                    'timeline' => null,
                ]];
            }

            return $timelines->map(fn($timeline) => [
                'project' => $project,
                'timeline' => $timeline,
            ]);
        });
    }

    protected function convertInchesToColumnWidth(float $inches): float
    {
        return round($inches * 9.14, 2);
    }
}
