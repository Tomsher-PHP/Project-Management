<?php

namespace Tests\Unit;

use App\Exports\ProjectReportExport;
use App\Models\Project;
use App\Models\ServiceType;
use App\Services\Reports\ProjectReportService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ProjectReportServiceColumnTest extends TestCase
{
    public function test_service_column_is_placed_before_timeline_in_labels_and_export(): void
    {
        $service = new ProjectReportService();

        $labels = $service->getColumnLabels(false);
        $keys = array_keys($labels);

        $this->assertSame('Service', $labels['service']);
        $serviceIndex = array_search('service', $keys, true);
        $timelineIndex = array_search('timeline', $keys, true);
        $this->assertNotFalse($serviceIndex);
        $this->assertNotFalse($timelineIndex);
        $this->assertSame($timelineIndex - 1, $serviceIndex);

        $exportColumns = ['project_name' => 'Project Name', 'service' => 'Service', 'timeline' => 'Timeline Name'];

        $projectWithServices = new Project(['name' => 'Alpha']);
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
        $this->assertSame('-', $rows[1]['Service']);
    }
}
