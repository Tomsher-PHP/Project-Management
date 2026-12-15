<?php

namespace Tests\Unit;

use App\Exports\ProjectReportExport;
use App\Models\Project;
use App\Models\ServiceType;
use App\Providers\AppServiceProvider;
use App\Services\Reports\ProjectReportService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Sheet;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ProjectReportServiceColumnTest extends TestCase
{
    public function test_service_column_is_placed_before_timeline_in_labels_and_export(): void
    {
        $service = new ProjectReportService();

        $labels = $service->getColumnLabels(false);
        $keys = array_keys($labels);

        $this->assertSame('Service', $labels['service']);
        $this->assertSame('Created At', $labels['created_at']);
        $serviceIndex = array_search('service', $keys, true);
        $timelineIndex = array_search('timeline', $keys, true);
        $this->assertNotFalse($serviceIndex);
        $this->assertNotFalse($timelineIndex);
        $this->assertSame($timelineIndex - 1, $serviceIndex);

        $exportColumns = ['project_name' => 'Project Name', 'service' => 'Service', 'timeline' => 'Timeline Name', 'created_at' => 'Created At'];

        $projectWithServices = new Project(['name' => 'Alpha']);
        $projectWithServices->created_at = Carbon::parse('2026-11-15 10:00:00', 'UTC');
        $projectWithServices->setRelation('serviceTypes', new EloquentCollection([
            new ServiceType(['name' => 'SEO']),
            new ServiceType(['name' => 'PPC']),
        ]));
        $projectWithServices->setRelation('reportTimelines', new EloquentCollection());

        $projectWithoutServices = new Project(['name' => 'Beta']);
        $projectWithoutServices->setRelation('serviceTypes', new EloquentCollection());
        $projectWithoutServices->setRelation('reportTimelines', new EloquentCollection());

        $export = new ProjectReportExport(
            new EloquentCollection([$projectWithServices, $projectWithoutServices]),
            $exportColumns,
            [],
            Carbon::parse('2026-12-13 12:00:00', 'UTC')
        );

        $rows = $export->collection();

        $this->assertSame('SEO, PPC', $rows[0]['Service']);
        $this->assertSame(AppServiceProvider::formatAppDate('2026-11-15', '-'), $rows[0]['Created At']);
        $this->assertSame('-', $rows[1]['Service']);
        $this->assertSame('-', $rows[1]['Created At']);
    }

    public function test_export_filter_summary_includes_created_date_range_and_timeline(): void
    {
        $export = new ProjectReportExport(
            new EloquentCollection(),
            ['project_name' => 'Project Name'],
            [
                'created_start_date' => '2026-11-01',
                'created_end_date' => '2026-11-30',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
            ],
            Carbon::parse('2026-12-13 12:00:00', 'UTC')
        );

        $spreadsheet = new Spreadsheet();
        $worksheet = $spreadsheet->getActiveSheet();
        $sheet = new Sheet($worksheet);

        $events = $export->registerEvents();
        $events[AfterSheet::class](new AfterSheet($sheet, $export));

        $this->assertSame('Created Date Range: 2026-11-01 - 2026-11-30', $worksheet->getCell('A2')->getValue());
        $this->assertSame('Timeline: 2026-12-01 - 2026-12-31', $worksheet->getCell('A3')->getValue());
    }
}
