<?php

namespace Tests\Unit;

use App\Exports\TimeTrackingReportExport;
use App\Models\TaskTimeLog;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Sheet;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class TimeTrackingReportExportTest extends TestCase
{
    public function test_running_timer_displays_running_in_end_time_and_styles_green_in_export(): void
    {
        $runningLog = new TaskTimeLog([
            'started_at' => Carbon::parse('2026-12-13 09:00:00', 'UTC'),
            'ended_at' => null,
            'duration_seconds' => 0,
            'is_running' => true,
        ]);

        $completedLog = new TaskTimeLog([
            'started_at' => Carbon::parse('2026-12-13 10:00:00', 'UTC'),
            'ended_at' => Carbon::parse('2026-12-13 11:30:00', 'UTC'),
            'duration_seconds' => 5400,
            'is_running' => false,
        ]);

        $columns = [
            'start_time' => 'Start Time',
            'end_time' => 'End Time',
            'duration' => 'Duration',
        ];

        $export = new TimeTrackingReportExport(
            collect([$runningLog, $completedLog]),
            $columns,
            [],
            Carbon::parse('2026-12-13 12:00:00', 'UTC')
        );

        $rows = $export->collection();

        $this->assertSame('Running', $rows[0]['End Time']);
        $this->assertNotSame('Running', $rows[1]['End Time']);
        $this->assertNotSame('-', $rows[1]['End Time']);

        $spreadsheet = new Spreadsheet();
        $worksheet = $spreadsheet->getActiveSheet();
        $headerRow = 4; // count($filterSummary) + 4 = 0 + 4

        $worksheet->fromArray($export->headings(), null, 'A' . $headerRow);
        $worksheet->fromArray($rows->map(fn ($row) => array_values($row))->all(), null, 'A' . ($headerRow + 1));

        $sheet = new Sheet($worksheet);

        $events = $export->registerEvents();
        $events[AfterSheet::class](new AfterSheet($sheet, $export));

        $runningEndTimeFont = $worksheet->getStyle('B' . ($headerRow + 1))->getFont();
        $this->assertTrue($runningEndTimeFont->getBold());
        $this->assertSame('166534', $runningEndTimeFont->getColor()->getRGB());

        $completedEndTimeFont = $worksheet->getStyle('B' . ($headerRow + 2))->getFont();
        $this->assertFalse($completedEndTimeFont->getBold());
        $this->assertSame('1E293B', $completedEndTimeFont->getColor()->getRGB());
    }
}
