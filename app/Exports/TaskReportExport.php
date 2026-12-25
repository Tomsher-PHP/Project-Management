<?php

namespace App\Exports;

use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectSprint;
use App\Models\Team;
use App\Models\TaskMode;
use App\Models\TaskStatus;
use App\Models\TaskType;
use App\Models\User;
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

class TaskReportExport implements FromCollection, WithCustomStartCell, WithEvents, WithHeadings
{
    protected const MIN_COLUMN_WIDTH_INCHES = 1.45;
    protected const MAX_COLUMN_WIDTH_INCHES = 3.06;

    protected Collection $tasks;
    protected array $columns;
    protected array $filters;
    protected array $filterSummary;
    protected array $taskMetricCache = [];
    protected array $maxColumnLengths = [];
    protected Carbon $generatedAt;

    public function __construct(
        Collection $tasks,
        array $columns,
        array $filters = [],
        ?Carbon $generatedAt = null
    ) {
        $this->tasks = $tasks->values();
        $this->columns = $columns;
        $this->filters = $filters;
        $this->generatedAt = $generatedAt?->copy()
            ?? Carbon::now((string) config('constants.timezone', config('app.timezone')));
        $this->filterSummary = $this->buildFilterSummary();
    }

    public function collection(): Collection
    {
        $this->maxColumnLengths = [];

        foreach ($this->columns as $key => $label) {
            $this->maxColumnLengths[$key] = mb_strlen(preg_replace('/\s+/', ' ', trim((string) $label)));
        }

        return $this->tasks->map(function ($task) {
            $row = [];

            foreach ($this->columns as $key => $label) {
                $value = $this->resolveColumnValue($task, $key);
                $row[$label] = $value;

                $length = mb_strlen(preg_replace('/\s+/', ' ', trim($value)));
                if ($length > ($this->maxColumnLengths[$key] ?? 0)) {
                    $this->maxColumnLengths[$key] = $length;
                }
            }

            return $row;
        });
    }

    public function resolveRowArray($task): array
    {
        $row = [];

        foreach (array_keys($this->columns) as $key) {
            $row[] = $this->resolveColumnValue($task, $key);
        }

        return $row;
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
                $lastDataRow = $headerRow + $this->tasks->count();

                $this->writeHeaderSection($sheet, $lastColumn);
                $this->styleTable($sheet, $lastColumn, $headerRow, $lastDataRow);
                $this->applyColumnLayout($sheet, $headerRow, $lastDataRow);
                $this->applyIndicatorStyles($sheet, $headerRow);
            },
        ];
    }

    protected function resolveColumnValue($task, string $column): string
    {
        $metrics = $this->resolveTaskMetrics($task);

        return match ($column) {
            'task' => $task->name ?? '-',
            'task_code' => $task->code ?: '-',
            'parent_task' => $task->parentTask?->name ?? '-',
            'project' => $task->project?->name ?? '-',
            'project_code' => $task->project?->project_code ?: '-',
            'milestone' => $task->projectMilestone?->name ?? '-',
            'sprint' => $task->projectSprint?->name ?? '-',
            'status' => $task->status?->name ?? '-',
            'type' => $task->taskType?->name ?? '-',
            'mode' => $task->taskMode?->name ?? '-',
            'priority' => $this->resolvePriorityLabel($task->priority),
            'assignee' => $task->currentAssignee?->name ?? '-',
            'due_date' => $this->formatDateTime($task->due_date_time),
            'completed_at' => $this->formatDateTime($task->completed_at),
            'estimated' => formatSecondsToHoursMinutes($metrics['estimated_seconds']),
            'actual' => formatSecondsToHoursMinutes($metrics['actual_seconds']),
            'progress' => $this->calculateProgressPercentage(
                $metrics['estimated_seconds'],
                $metrics['actual_seconds']
            ) . '%',
            'billable' => $task->is_billable ? 'Yes' : 'No',
            'created_at' => $this->formatDateTime($task->created_at),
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
        $sheet->setCellValue('A1', 'Task Report');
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

        $centerAlignedColumns = [
            'due_date',
            'completed_at',
            'estimated',
            'actual',
            'progress',
            'billable',
            'created_at',
        ];

        foreach (array_keys($this->columns) as $index => $columnKey) {
            $columnLetter = Coordinate::stringFromColumnIndex($index + 1);
            $range = "{$columnLetter}{$headerRow}:{$columnLetter}" . max($lastDataRow, $headerRow);

            $sheet->getStyle($range)->getAlignment()->setHorizontal(
                in_array($columnKey, $centerAlignedColumns, true)
                    ? Alignment::HORIZONTAL_CENTER
                    : Alignment::HORIZONTAL_LEFT
            );
        }
    }

    protected function applyColumnLayout($sheet, int $headerRow, int $lastDataRow): void
    {
        $minWidth = $this->convertInchesToColumnWidth(self::MIN_COLUMN_WIDTH_INCHES);
        $maxWidth = $this->convertInchesToColumnWidth(self::MAX_COLUMN_WIDTH_INCHES);
        $wrapColumns = [
            'task',
            'parent_task',
            'project',
            'milestone',
            'sprint',
            'status',
            'type',
            'mode',
            'priority',
            'assignee',
        ];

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

        $this->tasks->each(function ($task, $index) use ($sheet, $headerRow, $columnIndexes) {
            $rowNumber = $headerRow + $index + 1;
            $metrics = $this->resolveTaskMetrics($task);

            if (isset($columnIndexes['actual'])) {
                $actualColumn = Coordinate::stringFromColumnIndex($columnIndexes['actual'] + 1);
                $actualColor = $metrics['actual_seconds'] <= $metrics['estimated_seconds'] ? '16A34A' : 'DC2626';

                $sheet->getStyle("{$actualColumn}{$rowNumber}")->applyFromArray([
                    'font' => [
                        'bold' => true,
                        'color' => ['rgb' => $actualColor],
                    ],
                ]);
            }

            if (isset($columnIndexes['due_date'])) {
                $dueDateColumn = Coordinate::stringFromColumnIndex($columnIndexes['due_date'] + 1);
                $dueDateColor = match (taskDueColor(
                    $task->due_date_time,
                    $task->estimated_time_seconds,
                    $task
                )) {
                    'orange' => 'EAB308',
                    'red' => 'DD3333',
                    default => null,
                };

                if ($dueDateColor) {
                    $sheet->getStyle("{$dueDateColumn}{$rowNumber}")->applyFromArray([
                        'font' => [
                            'bold' => true,
                            'color' => ['rgb' => $dueDateColor],
                        ],
                    ]);
                }
            }

            if (isset($columnIndexes['completed_at'])) {
                $completedAtColumn = Coordinate::stringFromColumnIndex($columnIndexes['completed_at'] + 1);
                $isCompleted = (bool) $task->status?->is_completed;
                $wasCompletedLate = $isCompleted
                    && $task->completed_at
                    && $task->due_date_time
                    && $task->completed_at->gt($task->due_date_time);
                $completedAtColor = $wasCompletedLate ? 'DC2626' : '16A34A';

                $sheet->getStyle("{$completedAtColumn}{$rowNumber}")->getFont()
                    ->getColor()
                    ->setRGB($completedAtColor);
            }

            if (isset($columnIndexes['progress'])) {
                $progressColumn = Coordinate::stringFromColumnIndex($columnIndexes['progress'] + 1);
                $progressPalette = $this->resolveProgressPalette(
                    $metrics['estimated_seconds'],
                    $metrics['actual_seconds']
                );

                $sheet->getStyle("{$progressColumn}{$rowNumber}")->applyFromArray([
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

            if (isset($columnIndexes['status'])) {
                $statusColumn = Coordinate::stringFromColumnIndex($columnIndexes['status'] + 1);
                $this->applyColorBadgeStyle(
                    $sheet,
                    "{$statusColumn}{$rowNumber}",
                    $task->status?->color
                );
            }

            if (isset($columnIndexes['type'])) {
                $typeColumn = Coordinate::stringFromColumnIndex($columnIndexes['type'] + 1);
                $this->applyColorBadgeStyle(
                    $sheet,
                    "{$typeColumn}{$rowNumber}",
                    $task->taskType?->color
                );
            }

            if (isset($columnIndexes['mode'])) {
                $modeColumn = Coordinate::stringFromColumnIndex($columnIndexes['mode'] + 1);
                $this->applyColorBadgeStyle(
                    $sheet,
                    "{$modeColumn}{$rowNumber}",
                    $task->taskMode?->color
                );
            }

            if (isset($columnIndexes['priority'])) {
                $priorityColumn = Coordinate::stringFromColumnIndex($columnIndexes['priority'] + 1);
                $this->applyColorBadgeStyle(
                    $sheet,
                    "{$priorityColumn}{$rowNumber}",
                    $this->resolvePriorityColor($task->priority)
                );
            }
        });
    }

    protected function buildFilterSummary(): array
    {
        $summary = [];

        $dateSummary = $this->buildDateRangeSummary();

        if ($dateSummary !== null) {
            $summary['Created Date Range'] = $dateSummary;
        }

        foreach (
            [
                'Project' => [Project::class, 'project_id', true],
                'Milestone' => [ProjectMilestone::class, 'project_milestone_id', true],
                'Sprint' => [ProjectSprint::class, 'project_sprint_id', true],
                'Teams' => [Team::class, ['teams', 'team_id'], true],
                'Assignee' => [User::class, ['current_assignee_id', 'assignees'], true],
                'Status' => [TaskStatus::class, 'status_id', true],
                'Task Type' => [TaskType::class, 'task_type_id', true],
                'Task Mode' => [TaskMode::class, 'task_mode_id', true],
            ] as $label => [$modelClass, $requestKey, $useTrashed]
        ) {
            $names = $this->resolveFilterNames($modelClass, $requestKey, $useTrashed);

            if ($names !== []) {
                $summary[$label] = implode(', ', $names);
            }
        }

        $priorityLabels = $this->resolvePriorityLabelsFromFilters();

        if ($priorityLabels !== []) {
            $summary['Priority'] = implode(', ', $priorityLabels);
        }

        return $summary;
    }

    protected function buildDateRangeSummary(): ?string
    {
        $startDate = $this->parseDateInput($this->filters['start_date'] ?? null);
        $endDate = $this->parseDateInput($this->filters['end_date'] ?? null);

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

    protected function resolveFilterNames(string $modelClass, string|array $requestKeys, bool $useTrashed = false): array
    {
        $selectedIds = $this->resolveFilterIds((array) $requestKeys);

        if ($selectedIds->isEmpty()) {
            return [];
        }

        $query = $modelClass::query();

        if ($useTrashed && method_exists($query->getModel(), 'bootSoftDeletes')) {
            $query->withTrashed();
        }

        $namesById = $query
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

    protected function resolvePriorityLabel(?string $priority): string
    {
        if (! filled($priority)) {
            return '-';
        }

        return config('project_constants.task_priorities.' . $priority . '.label')
            ?? ucfirst(str_replace('_', ' ', $priority));
    }

    protected function resolvePriorityColor(?string $priority): ?string
    {
        if (! filled($priority)) {
            return null;
        }

        return config('project_constants.task_priorities.' . $priority . '.color');
    }

    protected function formatDateTime($value): string
    {
        if (! $value) {
            return '-';
        }

        return sprintf(
            '%s %s',
            AppServiceProvider::formatAppDate($value),
            AppServiceProvider::formatAppTime($value),
        );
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

    protected function resolveProgressPalette(int $estimatedSeconds, int $actualSeconds): array
    {
        if ($estimatedSeconds <= 0) {
            return [
                'fill' => 'E5E7EB',
                'text' => '475569',
            ];
        }

        $progressPercentage = ($actualSeconds / $estimatedSeconds) * 100;

        return match (true) {
            $progressPercentage <= 90 => ['fill' => 'DCFCE7', 'text' => '16A34A'],
            $progressPercentage <= 100 => ['fill' => 'FFEDD5', 'text' => 'EA580C'],
            default => ['fill' => 'FEE2E2', 'text' => 'DC2626'],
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

        $namedColors = [
            'red' => 'DC2626',
            'orange' => 'EA580C',
            'blue' => '2563EB',
            'green' => '16A34A',
            'yellow' => 'CA8A04',
            'gray' => '64748B',
            'grey' => '64748B',
            'slate' => '475569',
            'purple' => '7C3AED',
            'indigo' => '4F46E5',
            'pink' => 'DB2777',
        ];

        if (isset($namedColors[strtolower($normalized)])) {
            return $namedColors[strtolower($normalized)];
        }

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

    protected function resolveTaskMetrics($task): array
    {
        $cacheKey = (string) ($task->id ?? spl_object_id($task));

        if (isset($this->taskMetricCache[$cacheKey])) {
            return $this->taskMetricCache[$cacheKey];
        }

        return $this->taskMetricCache[$cacheKey] = [
            'estimated_seconds' => (int) ($task->estimated_time_seconds ?? 0),
            'derived_seconds' => (int) ($task->derived_time_seconds ?? 0),
            'actual_seconds' => (int) ($task->actual_time_seconds ?? 0),
        ];
    }

    protected function resolveColumnWidth(string $columnKey, float $minWidth, float $maxWidth): float
    {
        if (isset($this->maxColumnLengths[$columnKey])) {
            $longestLength = $this->maxColumnLengths[$columnKey];
        } else {
            $values = $this->tasks->map(fn($task) => $this->resolveColumnValue($task, $columnKey))
                ->push($this->columns[$columnKey] ?? '')
                ->filter(fn($value) => is_string($value));

            $longestLength = $values
                ->map(fn(string $value) => mb_strlen(preg_replace('/\s+/', ' ', trim($value))))
                ->max() ?? 0;
        }

        $calculatedWidth = $longestLength + 2;

        return max($minWidth, min($maxWidth, (float) $calculatedWidth));
    }

    protected function convertInchesToColumnWidth(float $inches): float
    {
        return round($inches * 9.14, 2);
    }
}
