<?php

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Task;
use App\Models\TaskStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TaskReportExportLimitTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $restrictedUser;

    private Project $project;

    private TaskStatus $openStatus;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Configuration::create([
            'company_name' => 'Test Company',
            'email' => 'admin@example.com',
        ]);

        foreach (['reports.task_view', 'reports.task_export', 'task.view_all_tasks'] as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $this->admin = User::factory()->create([
            'is_super_admin' => true,
            'is_active' => true,
        ]);

        $this->restrictedUser = User::factory()->create([
            'is_super_admin' => false,
            'is_active' => true,
        ]);
        $this->restrictedUser->givePermissionTo(['reports.task_view']);

        $projectStatus = ProjectStatus::create([
            'name' => 'Active',
            'color' => '#22c55e',
            'is_active' => true,
        ]);

        $this->project = Project::create([
            'name' => 'Report Export Project',
            'project_code' => 'PRJ00101',
            'status_id' => $projectStatus->id,
            'added_by' => $this->admin->id,
        ]);

        $this->openStatus = TaskStatus::create([
            'name' => 'Open',
            'code' => 'open',
            'type' => TaskStatus::TYPE_ACTIVE,
            'color' => '#3b82f6',
            'is_active' => true,
        ]);
    }

    public function test_unfiltered_export_is_rejected_and_button_is_disabled_in_ui(): void
    {
        Task::create([
            'name' => 'Task One',
            'code' => 'TSK-001',
            'project_id' => $this->project->id,
            'status_id' => $this->openStatus->id,
            'current_assignee_id' => $this->admin->id,
            'added_by' => $this->admin->id,
        ]);

        $reportResponse = $this->actingAs($this->admin)->get(route('reports.tasks'));
        $reportResponse->assertOk();
        $reportResponse->assertDontSee('Apply at least one report filter to enable Excel export.');
        $reportResponse->assertSee('title="Apply at least one filter to export (up to 2,000 records)."', false);

        $exportResponse = $this->actingAs($this->admin)->get(route('reports.task.export', [
            'user_filter_applied' => '0',
            'visible_columns' => 'task,project,status',
        ]));

        $exportResponse->assertRedirect(route('reports.tasks', ['user_filter_applied' => '0']));
        $exportResponse->assertSessionHas('warning', 'Please apply at least one filter before exporting the Task Report.');
    }

    public function test_empty_filtered_results_are_rejected_and_disabled_in_ui(): void
    {
        $reportResponse = $this->actingAs($this->admin)->get(route('reports.tasks', [
            'project_ids' => [$this->project->id],
        ]));
        $reportResponse->assertOk();
        $reportResponse->assertSee('No matching tasks are available to export.');

        $exportResponse = $this->actingAs($this->admin)->get(route('reports.task.export', [
            'project_ids' => [$this->project->id],
        ]));

        $exportResponse->assertRedirect(route('reports.tasks', [
            'project_ids' => [$this->project->id],
        ]));
        $exportResponse->assertSessionHas('warning', 'No matching tasks are available to export.');
    }

    public function test_excel_export_blocks_above_configured_limit_and_warns_with_actual_count(): void
    {
        Config::set('constants.task_report_excel_export_limit', 2);

        foreach (range(1, 3) as $index) {
            Task::create([
                'name' => "Task {$index}",
                'code' => "TSK-00{$index}",
                'project_id' => $this->project->id,
                'status_id' => $this->openStatus->id,
                'current_assignee_id' => $this->admin->id,
                'added_by' => $this->admin->id,
            ]);
        }

        $reportResponse = $this->actingAs($this->admin)->get(route('reports.tasks', [
            'project_ids' => [$this->project->id],
        ]));
        $reportResponse->assertOk();
        $reportResponse->assertSee('Excel export is limited to 2 records, but your current filters match 3 records.');

        $exportResponse = $this->actingAs($this->admin)->get(route('reports.task.export', [
            'project_ids' => [$this->project->id],
        ]));

        $exportResponse->assertRedirect(route('reports.tasks', [
            'project_ids' => [$this->project->id],
        ]));
        $exportResponse->assertSessionHas(
            'warning',
            'Excel export is limited to 2 records, but your current filters match 3 records. Please narrow your filters.'
        );
    }

    public function test_excel_export_succeeds_within_limit_and_respects_permissions(): void
    {
        Config::set('constants.task_report_excel_export_limit', 5);

        $visibleTask = Task::create([
            'name' => 'Visible Task',
            'code' => 'TSK-201',
            'project_id' => $this->project->id,
            'status_id' => $this->openStatus->id,
            'current_assignee_id' => $this->restrictedUser->id,
            'added_by' => $this->admin->id,
        ]);

        Task::create([
            'name' => 'Hidden Task',
            'code' => 'TSK-202',
            'project_id' => $this->project->id,
            'status_id' => $this->openStatus->id,
            'current_assignee_id' => $this->admin->id,
            'added_by' => $this->admin->id,
        ]);

        $forbiddenResponse = $this->actingAs($this->restrictedUser)->get(route('reports.task.export', [
            'project_ids' => [$this->project->id],
        ]));
        $forbiddenResponse->assertRedirect();

        $this->restrictedUser->givePermissionTo('reports.task_export');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $xlsxResponse = $this->actingAs($this->restrictedUser)->get(route('reports.task.export', [
            'project_ids' => [$this->project->id],
            'visible_columns' => 'task,project',
        ]));
        $xlsxResponse->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $xlsxResponse->headers->get('Content-Disposition'));
    }
}
