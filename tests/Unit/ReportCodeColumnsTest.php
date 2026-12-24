<?php

namespace Tests\Unit;

use App\Exports\MilestoneReportExport;
use App\Exports\ProjectReportExport;
use App\Exports\SprintReportExport;
use App\Exports\TaskReportExport;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectSprint;
use App\Models\Task;
use App\Services\Reports\MilestoneReportService;
use App\Services\Reports\ProjectReportService;
use App\Services\Reports\SprintReportService;
use App\Services\Reports\TaskReportService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportCodeColumnsTest extends TestCase
{
    public function test_project_report_includes_project_code_after_project_name_in_export_only(): void
    {
        $service = new ProjectReportService();

        $customizeColumns = $service->getColumnLabels(false);
        $this->assertArrayNotHasKey('project_code', $customizeColumns);

        $exportColumns = $service->getExportColumnLabels();
        $keys = array_keys($exportColumns);
        $projectNameIndex = array_search('project_name', $keys, true);
        $projectCodeIndex = array_search('project_code', $keys, true);

        $this->assertNotFalse($projectNameIndex);
        $this->assertSame($projectNameIndex + 1, $projectCodeIndex);
        $this->assertSame('Project Code', $exportColumns['project_code']);

        $resolvedWithProject = $service->resolveExportColumnsFromFilters([
            'visible_columns' => ['project_name', 'status'],
        ]);
        $this->assertSame(['project_name', 'project_code', 'status'], array_keys($resolvedWithProject));

        $resolvedWithoutProject = $service->resolveExportColumnsFromFilters([
            'visible_columns' => ['status'],
        ]);
        $this->assertSame(['status'], array_keys($resolvedWithoutProject));

        $project = new Project([
            'name' => 'Alpha Project',
            'project_code' => 'PRJ00123',
        ]);
        $project->setRelation('serviceTypes', new EloquentCollection());
        $project->setRelation('reportTimelines', new EloquentCollection());

        $rows = (new ProjectReportExport(
            new EloquentCollection([$project]),
            $resolvedWithProject,
            [],
            Carbon::parse('2026-12-24 12:00:00', 'UTC')
        ))->collection();

        $this->assertSame(['Project Name', 'Project Code', 'Status'], array_keys($rows[0]));
        $this->assertSame('Alpha Project', $rows[0]['Project Name']);
        $this->assertSame('PRJ00123', $rows[0]['Project Code']);
    }

    public function test_milestone_report_includes_project_code_after_project_in_export_only(): void
    {
        $service = new MilestoneReportService();

        $customizeColumns = $service->getColumnLabels();
        $this->assertArrayNotHasKey('project_code', $customizeColumns);

        $resolved = $service->resolveExportColumnsFromFilters([
            'visible_columns' => ['milestone', 'project', 'status'],
        ]);
        $this->assertSame(['milestone', 'project', 'project_code', 'status'], array_keys($resolved));

        $project = new Project([
            'name' => 'Beta Project',
            'project_code' => 'PRJ00456',
        ]);
        $milestone = new ProjectMilestone(['name' => 'Phase 1']);
        $milestone->setRelation('project', $project);

        $rows = (new MilestoneReportExport(
            new EloquentCollection([$milestone]),
            $resolved,
            [],
            Carbon::parse('2026-12-24 12:00:00', 'UTC')
        ))->collection();

        $this->assertSame(['Milestone', 'Project', 'Project Code', 'Status'], array_keys($rows[0]));
        $this->assertSame('Beta Project', $rows[0]['Project']);
        $this->assertSame('PRJ00456', $rows[0]['Project Code']);
    }

    public function test_sprint_report_includes_project_code_after_project_in_export_only(): void
    {
        $service = new SprintReportService();

        $customizeColumns = $service->getColumnLabels();
        $this->assertArrayNotHasKey('project_code', $customizeColumns);

        $resolved = $service->resolveExportColumnsFromFilters([
            'visible_columns' => ['sprint', 'project', 'status'],
        ]);
        $this->assertSame(['sprint', 'project', 'project_code', 'status'], array_keys($resolved));

        $project = new Project([
            'name' => 'Gamma Project',
            'project_code' => 'PRJ00789',
        ]);
        $sprint = new ProjectSprint(['name' => 'Sprint 1']);
        $sprint->setRelation('project', $project);

        $rows = (new SprintReportExport(
            new EloquentCollection([$sprint]),
            $resolved,
            [],
            Carbon::parse('2026-12-24 12:00:00', 'UTC')
        ))->collection();

        $this->assertSame(['Sprint', 'Project', 'Project Code', 'Status'], array_keys($rows[0]));
        $this->assertSame('Gamma Project', $rows[0]['Project']);
        $this->assertSame('PRJ00789', $rows[0]['Project Code']);
    }

    public function test_task_report_includes_task_code_and_project_code_after_names_in_export_only(): void
    {
        $service = new TaskReportService();

        $customizeColumns = $service->getColumnLabels();
        $this->assertArrayNotHasKey('task_code', $customizeColumns);
        $this->assertArrayNotHasKey('project_code', $customizeColumns);

        $resolved = $service->resolveExportColumnsFromFilters([
            'visible_columns' => ['task', 'project', 'status'],
        ]);
        $this->assertSame(['task', 'task_code', 'project', 'project_code', 'status'], array_keys($resolved));

        $project = new Project([
            'name' => 'Delta Project',
            'project_code' => 'PRJ00999',
        ]);
        $task = new Task([
            'name' => 'Build Report',
            'code' => 'TSK-042',
        ]);
        $task->setRelation('project', $project);

        $rows = (new TaskReportExport(
            new EloquentCollection([$task]),
            $resolved,
            [],
            Carbon::parse('2026-12-24 12:00:00', 'UTC')
        ))->collection();

        $this->assertSame(['Task', 'Task Code', 'Project', 'Project Code', 'Status'], array_keys($rows[0]));
        $this->assertSame('Build Report', $rows[0]['Task']);
        $this->assertSame('TSK-042', $rows[0]['Task Code']);
        $this->assertSame('Delta Project', $rows[0]['Project']);
        $this->assertSame('PRJ00999', $rows[0]['Project Code']);
    }
}
