<?php

namespace Tests\Feature;

use App\Exports\ProjectReportExport;
use App\Models\Project;
use App\Models\ProjectTimeline;
use App\Models\User;
use App\Services\Reports\ProjectReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProjectReportCreatedDateFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ProjectReportService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['is_super_admin' => false]);
        Permission::firstOrCreate(['name' => 'reports.project_view', 'guard_name' => 'web']);
        $this->user->givePermissionTo('reports.project_view');
        $this->actingAs($this->user);
        $this->service = app(ProjectReportService::class);
    }

    public function test_created_date_range_filter_includes_boundaries_and_projects_without_timelines(): void
    {
        $projectA = $this->createProjectWithCreatedAt('Project A', '2026-11-26 12:00:00');
        $this->createTimeline($projectA, '2026-12-01', '2026-12-31');

        $projectB = $this->createProjectWithCreatedAt('Project B', '2026-10-31 23:59:59');
        $this->createTimeline($projectB, '2026-11-01', '2026-11-30');

        $projectC = $this->createProjectWithCreatedAt('Project C', '2026-11-01 00:00:00');
        $this->createTimeline($projectC, '2026-11-05', '2026-12-15');

        $projectD = $this->createProjectWithCreatedAt('Project D', '2026-11-30 23:59:59');
        $this->createTimeline($projectD, '2026-12-05', '2026-12-31');

        $projectE = $this->createProjectWithCreatedAt('Project E', '2026-12-01 00:00:00');
        $this->createTimeline($projectE, '2026-12-05', '2026-12-31');

        $projectF = $this->createProjectWithCreatedAt('Project F', '2026-11-20 10:00:00');

        $request = Request::create('/reports/projects-report', 'GET', [
            'created_start_date' => '2026-11-01',
            'created_end_date' => '2026-11-30',
        ]);

        $listingIds = $this->service->getProjects($request, 20)->pluck('id')->all();
        $stats = $this->service->getStats($request);
        $exportProjects = $this->service->exportProjects($request);
        $exportRows = (new ProjectReportExport($exportProjects, $this->service->resolveExportColumns($request)))->collection();

        $expectedIds = [$projectA->id, $projectC->id, $projectD->id, $projectF->id];
        sort($expectedIds);
        sort($listingIds);

        $this->assertSame($expectedIds, $listingIds);
        $this->assertSame(4, $stats['total']);
        $this->assertCount(4, $exportRows);
    }

    public function test_created_date_range_and_timeline_filters_work_independently_and_combined(): void
    {
        $bothMatch = $this->createProjectWithCreatedAt('Both Match', '2026-11-15 09:00:00');
        $this->createTimeline($bothMatch, '2026-11-10', '2026-12-10');

        $onlyCreatedMatch = $this->createProjectWithCreatedAt('Only Created Match', '2026-11-20 09:00:00');
        $this->createTimeline($onlyCreatedMatch, '2027-01-01', '2027-01-31');

        $onlyTimelineMatch = $this->createProjectWithCreatedAt('Only Timeline Match', '2026-10-10 09:00:00');
        $this->createTimeline($onlyTimelineMatch, '2026-11-10', '2026-11-25');

        $timelineOnlyRequest = Request::create('/reports/projects-report', 'GET', [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);
        $timelineOnlyIds = $this->service->getProjects($timelineOnlyRequest, 20)->pluck('id')->sort()->values()->all();
        $this->assertSame(
            collect([$bothMatch->id, $onlyTimelineMatch->id])->sort()->values()->all(),
            $timelineOnlyIds
        );

        $combinedRequest = Request::create('/reports/projects-report', 'GET', [
            'created_start_date' => '2026-11-01',
            'created_end_date' => '2026-11-30',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);
        $combinedIds = $this->service->getProjects($combinedRequest, 20)->pluck('id')->all();
        $this->assertSame([$bothMatch->id], $combinedIds);
        $this->assertSame(1, $this->service->getStats($combinedRequest)['total']);
        $this->assertCount(1, $this->service->exportProjects($combinedRequest));
    }

    public function test_incomplete_or_invalid_created_date_range_does_not_apply_filter(): void
    {
        $novProject = $this->createProjectWithCreatedAt('Nov Project', '2026-11-10 10:00:00');
        $octProject = $this->createProjectWithCreatedAt('Oct Project', '2026-10-10 10:00:00');

        $singleBoundary = Request::create('/reports/projects-report', 'GET', [
            'created_start_date' => '2026-11-01',
        ]);
        $this->assertSame(2, $this->service->getStats($singleBoundary)['total']);

        $reversedRange = Request::create('/reports/projects-report', 'GET', [
            'created_start_date' => '2026-11-30',
            'created_end_date' => '2026-11-01',
        ]);
        $this->assertSame(2, $this->service->getStats($reversedRange)['total']);

        $invalidFormat = Request::create('/reports/projects-report', 'GET', [
            'created_start_date' => '2026-02-31',
            'created_end_date' => '2026-11-30',
        ]);
        $this->assertSame(2, $this->service->getStats($invalidFormat)['total']);

        $this->assertCount(2, collect([$novProject, $octProject]));
    }

    public function test_project_report_page_renders_created_date_range_first_and_reset_clears_filters(): void
    {
        $response = $this->get(route('reports.projects', [
            'created_start_date' => '2026-11-01',
            'created_end_date' => '2026-11-30',
        ]));

        $response->assertOk();
        $response->assertSee('Created Date Range');
        $response->assertSee('name="created_start_date"', false);
        $response->assertSee('name="created_end_date"', false);
        $response->assertSee('Timeline');
        $response->assertSee('href="' . route('reports.projects') . '"', false);

        $content = $response->getContent();
        $this->assertLessThan(
            strpos($content, 'label="Timeline"') ?: strpos($content, '>Timeline<') ?: strpos($content, 'name="start_date"'),
            strpos($content, 'Created Date Range')
        );
    }

    private function createProjectWithCreatedAt(string $name, string $createdAt): Project
    {
        $project = Project::factory()->create([
            'name' => $name,
            'added_by' => $this->user->id,
            'is_system' => false,
        ]);

        DB::table('projects')
            ->where('id', $project->id)
            ->update(['created_at' => $createdAt]);

        return $project->fresh();
    }

    private function createTimeline(Project $project, string $startDate, string $endDate): ProjectTimeline
    {
        return ProjectTimeline::create([
            'project_id' => $project->id,
            'name' => 'Main Timeline',
            'type' => ProjectTimeline::DEFAULT_TYPE,
            'status' => ProjectTimeline::STATUS_ACTIVE,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'estimated_time_seconds' => 3600,
            'actual_time_seconds' => 0,
            'sort_order' => 1,
            'created_by' => $this->user->id,
        ]);
    }
}
