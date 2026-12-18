<?php

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Task;
use App\Models\TaskAssignmentLog;
use App\Models\TaskStatus;
use App\Models\TaskTimeLog;
use App\Models\User;
use App\Services\Reports\ProductivityReportService;
use App\Services\Reports\TaskReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TaskReportProductivityUserFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $contributorA;

    private User $contributorB;

    private User $nonContributorAssignee;

    private ProjectStatus $projectStatus;

    private Project $project;

    private Project $otherProject;

    private Project $systemProject;

    private TaskStatus $completedStatus;

    private TaskStatus $openStatus;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Configuration::create([
            'company_name' => 'Test Company',
            'email' => 'admin@example.com',
        ]);

        foreach (['reports.task_view', 'reports.task_export', 'reports.productivity_view', 'task.view_all_tasks'] as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $this->admin = User::factory()->create([
            'is_super_admin' => true,
            'is_active' => true,
        ]);

        $this->contributorA = User::factory()->create([
            'is_super_admin' => false,
            'is_active' => true,
        ]);

        $this->contributorB = User::factory()->create([
            'is_super_admin' => false,
            'is_active' => true,
        ]);

        $this->nonContributorAssignee = User::factory()->create([
            'is_super_admin' => false,
            'is_active' => true,
        ]);

        $this->projectStatus = ProjectStatus::create([
            'name' => 'Active',
            'slug' => 'active',
            'color' => '#10B981',
            'is_default' => true,
        ]);

        $this->project = Project::factory()->create([
            'name' => 'Alpha Project',
            'status_id' => $this->projectStatus->id,
            'added_by' => $this->admin->id,
            'is_system' => false,
        ]);

        $this->otherProject = Project::factory()->create([
            'name' => 'Beta Project',
            'status_id' => $this->projectStatus->id,
            'added_by' => $this->admin->id,
            'is_system' => false,
        ]);

        $this->systemProject = Project::factory()->create([
            'name' => 'System Project',
            'status_id' => $this->projectStatus->id,
            'added_by' => $this->admin->id,
            'is_system' => true,
        ]);

        $this->completedStatus = TaskStatus::create([
            'name' => 'Completed',
            'code' => 'completed',
            'color' => '#10B981',
            'is_completed' => true,
        ]);

        $this->openStatus = TaskStatus::create([
            'name' => 'Open',
            'code' => 'open',
            'color' => '#3B82F6',
            'is_completed' => false,
        ]);
    }

    private function logTime(Task $task, User $user, int $durationSeconds, bool $isApproved = true, bool $isRunning = false): void
    {
        TaskTimeLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'started_at' => Carbon::create(2026, 12, 10, 9, 0, 0, 'UTC'),
            'ended_at' => $isRunning ? null : Carbon::create(2026, 12, 10, 9, 0, 0, 'UTC')->addSeconds(max(1, $durationSeconds)),
            'duration_seconds' => $durationSeconds,
            'is_approved' => $isApproved,
            'is_running' => $isRunning,
        ]);
    }

    public function test_productivity_count_matches_task_report_drill_down_across_eligibility_and_timezone_boundaries(): void
    {
        config(['constants.timezone' => 'Asia/Dubai']); // UTC+4

        // 1. Multi-contributor task reassigned to nonContributorAssignee, with multiple approved logs for A and 1 for B
        $sharedTask = Task::create([
            'name' => 'Shared Reassigned Task',
            'project_id' => $this->project->id,
            'status_id' => $this->completedStatus->id,
            'current_assignee_id' => $this->nonContributorAssignee->id,
            'request_status' => Task::REQUEST_APPROVED,
            'completed_at' => Carbon::create(2026, 12, 10, 12, 0, 0, 'UTC'),
            'added_by' => $this->admin->id,
        ]);
        $this->logTime($sharedTask, $this->contributorA, 1800, true, false);
        $this->logTime($sharedTask, $this->contributorA, 900, true, false);
        $this->logTime($sharedTask, $this->contributorB, 1200, true, false);

        // 2. Timezone boundary task: 2026-11-30 21:00 UTC == 2026-12-01 01:00 Asia/Dubai (IN range for Dec 2026)
        $tzIncludedTask = Task::create([
            'name' => 'Timezone Start Boundary Task',
            'project_id' => $this->project->id,
            'status_id' => $this->completedStatus->id,
            'current_assignee_id' => $this->contributorA->id,
            'request_status' => Task::REQUEST_APPROVED,
            'completed_at' => Carbon::create(2026, 11, 30, 21, 0, 0, 'UTC'),
            'added_by' => $this->admin->id,
        ]);
        $this->logTime($tzIncludedTask, $this->contributorA, 600, true, false);

        // 3. Timezone boundary task: 2026-12-31 20:30 UTC == 2027-01-01 00:30 Asia/Dubai (OUT of range for Dec 2026)
        $tzExcludedTask = Task::create([
            'name' => 'Timezone End Boundary Task',
            'project_id' => $this->project->id,
            'status_id' => $this->completedStatus->id,
            'current_assignee_id' => $this->contributorA->id,
            'request_status' => Task::REQUEST_APPROVED,
            'completed_at' => Carbon::create(2026, 12, 31, 20, 30, 0, 'UTC'),
            'added_by' => $this->admin->id,
        ]);
        $this->logTime($tzExcludedTask, $this->contributorA, 600, true, false);

        // 4. Other project task (used to verify project_ids filter)
        $otherProjectTask = Task::create([
            'name' => 'Other Project Task',
            'project_id' => $this->otherProject->id,
            'status_id' => $this->completedStatus->id,
            'current_assignee_id' => $this->contributorA->id,
            'request_status' => Task::REQUEST_APPROVED,
            'completed_at' => Carbon::create(2026, 12, 12, 10, 0, 0, 'UTC'),
            'added_by' => $this->admin->id,
        ]);
        $this->logTime($otherProjectTask, $this->contributorA, 600, true, false);

        // 5. Ineligible tasks that must be excluded from BOTH reports:
        // 5a. Unapproved log only
        $unapprovedTask = Task::create([
            'name' => 'Unapproved Log Task',
            'project_id' => $this->project->id,
            'status_id' => $this->completedStatus->id,
            'current_assignee_id' => $this->contributorA->id,
            'request_status' => Task::REQUEST_APPROVED,
            'completed_at' => Carbon::create(2026, 12, 10, 12, 0, 0, 'UTC'),
            'added_by' => $this->admin->id,
        ]);
        $this->logTime($unapprovedTask, $this->contributorA, 1800, false, false);

        // 5b. Running log only
        $runningTask = Task::create([
            'name' => 'Running Log Task',
            'project_id' => $this->project->id,
            'status_id' => $this->completedStatus->id,
            'current_assignee_id' => $this->contributorA->id,
            'request_status' => Task::REQUEST_APPROVED,
            'completed_at' => Carbon::create(2026, 12, 10, 12, 0, 0, 'UTC'),
            'added_by' => $this->admin->id,
        ]);
        $this->logTime($runningTask, $this->contributorA, 1800, true, true);

        // 5c. Zero-duration log only
        $zeroTask = Task::create([
            'name' => 'Zero Duration Task',
            'project_id' => $this->project->id,
            'status_id' => $this->completedStatus->id,
            'current_assignee_id' => $this->contributorA->id,
            'request_status' => Task::REQUEST_APPROVED,
            'completed_at' => Carbon::create(2026, 12, 10, 12, 0, 0, 'UTC'),
            'added_by' => $this->admin->id,
        ]);
        $this->logTime($zeroTask, $this->contributorA, 0, true, false);

        // 5d. System project task
        $systemTask = Task::create([
            'name' => 'System Project Task',
            'project_id' => $this->systemProject->id,
            'status_id' => $this->completedStatus->id,
            'current_assignee_id' => $this->contributorA->id,
            'request_status' => Task::REQUEST_APPROVED,
            'completed_at' => Carbon::create(2026, 12, 10, 12, 0, 0, 'UTC'),
            'added_by' => $this->admin->id,
        ]);
        $this->logTime($systemTask, $this->contributorA, 600, true, false);

        // 5e. Break task
        $breakTask = Task::create([
            'name' => 'Break Task',
            'project_id' => $this->project->id,
            'status_id' => $this->completedStatus->id,
            'current_assignee_id' => $this->contributorA->id,
            'request_type' => Task::REQUEST_TYPE_BREAK,
            'request_status' => Task::REQUEST_APPROVED,
            'completed_at' => Carbon::create(2026, 12, 10, 12, 0, 0, 'UTC'),
            'added_by' => $this->admin->id,
        ]);
        $this->logTime($breakTask, $this->contributorA, 600, true, false);

        // 5f. Rejected task
        $rejectedTask = Task::create([
            'name' => 'Rejected Task',
            'project_id' => $this->project->id,
            'status_id' => $this->completedStatus->id,
            'current_assignee_id' => $this->contributorA->id,
            'request_status' => Task::REQUEST_REJECTED,
            'completed_at' => Carbon::create(2026, 12, 10, 12, 0, 0, 'UTC'),
            'added_by' => $this->admin->id,
        ]);
        $this->logTime($rejectedTask, $this->contributorA, 600, true, false);

        // 5g. Soft-deleted task
        $deletedTask = Task::create([
            'name' => 'Deleted Task',
            'project_id' => $this->project->id,
            'status_id' => $this->completedStatus->id,
            'current_assignee_id' => $this->contributorA->id,
            'request_status' => Task::REQUEST_APPROVED,
            'completed_at' => Carbon::create(2026, 12, 10, 12, 0, 0, 'UTC'),
            'added_by' => $this->admin->id,
        ]);
        $this->logTime($deletedTask, $this->contributorA, 600, true, false);
        $deletedTask->delete();

        // 5h. Open (non-completed) task
        $openTask = Task::create([
            'name' => 'Open Task',
            'project_id' => $this->project->id,
            'status_id' => $this->openStatus->id,
            'current_assignee_id' => $this->contributorA->id,
            'request_status' => Task::REQUEST_APPROVED,
            'completed_at' => Carbon::create(2026, 12, 10, 12, 0, 0, 'UTC'),
            'added_by' => $this->admin->id,
        ]);
        $this->logTime($openTask, $this->contributorA, 600, true, false);

        // Verify Productivity Report counts (all projects)
        $productivityResponse = $this->actingAs($this->admin)->get(route('reports.productivity', [
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
        ]));

        $productivityResponse->assertOk();
        $rows = $productivityResponse->viewData('reports')->getCollection()->keyBy('user_id');

        $this->assertSame(3, $rows[$this->contributorA->id]['completed_tasks_count']);
        $this->assertSame(1, $rows[$this->contributorB->id]['completed_tasks_count']);
        $this->assertFalse($rows->has($this->nonContributorAssignee->id));

        // Verify Task Report drill-down for contributorA matches count (3) with pagination & export
        $drillDownParamsA = [
            'productivity_user_id' => [$this->contributorA->id],
            'status_id' => [$this->completedStatus->id],
            'completed_start_date' => '2026-12-01',
            'completed_end_date' => '2026-12-31',
            'per_page' => 1,
        ];

        $taskReportA = $this->actingAs($this->admin)->get(route('reports.tasks', $drillDownParamsA));
        $taskReportA->assertOk();
        $taskReportA->assertViewHas('tasks', fn($tasks) => $tasks->total() === 3);

        // Verify TaskReportService::exportTasks respects productivity_user_id
        $exportRequest = Request::create('/reports/tasks/export', 'GET', $drillDownParamsA);
        $exportRequest->setUserResolver(fn() => $this->admin);
        $taskReportService = app(TaskReportService::class);
        $taskReportService->normalizeRequestFilters($exportRequest);
        $exportedTasks = $taskReportService->exportTasks($exportRequest);
        $this->assertCount(3, $exportedTasks);
        $this->assertEqualsCanonicalizing(
            ['Shared Reassigned Task', 'Timezone Start Boundary Task', 'Other Project Task'],
            $exportedTasks->pluck('name')->all()
        );

        // Verify project-filtered Productivity Report matches project-filtered Task Report drill-down (2)
        $prodProjectResponse = $this->actingAs($this->admin)->get(route('reports.productivity', [
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
            'project_ids' => [$this->project->id],
        ]));
        $prodProjectResponse->assertOk();
        $projectRows = $prodProjectResponse->viewData('reports')->getCollection()->keyBy('user_id');
        $this->assertSame(2, $projectRows[$this->contributorA->id]['completed_tasks_count']);

        $taskProjectReport = $this->actingAs($this->admin)->get(route('reports.tasks', [
            'productivity_user_id' => [$this->contributorA->id],
            'status_id' => [$this->completedStatus->id],
            'completed_start_date' => '2026-12-01',
            'completed_end_date' => '2026-12-31',
            'project_ids' => [$this->project->id],
        ]));
        $taskProjectReport->assertOk();
        $taskProjectReport->assertViewHas('tasks', fn($tasks) => $tasks->total() === 2);

        // Verify existing current_assignee_id filter remains unaffected
        $assigneeReport = $this->actingAs($this->admin)->get(route('reports.tasks', [
            'current_assignee_id' => [$this->nonContributorAssignee->id],
            'status_id' => [$this->completedStatus->id],
        ]));
        $assigneeReport->assertOk();
        $assigneeReport->assertSee('Shared Reassigned Task');
    }

    public function test_non_admin_user_visibility_matches_between_productivity_and_task_reports(): void
    {
        $this->contributorA->givePermissionTo(['reports.task_view', 'reports.productivity_view']);

        // Task created by contributorA (added_by) with approved time log
        $createdByATask = Task::create([
            'name' => 'Created By Contributor A',
            'project_id' => $this->project->id,
            'status_id' => $this->completedStatus->id,
            'current_assignee_id' => $this->nonContributorAssignee->id,
            'request_status' => Task::REQUEST_APPROVED,
            'completed_at' => Carbon::create(2026, 12, 10, 12, 0, 0, 'UTC'),
            'added_by' => $this->contributorA->id,
        ]);
        $this->logTime($createdByATask, $this->contributorA, 1200, true, false);
        TaskAssignmentLog::create([
            'task_id' => $createdByATask->id,
            'user_id' => $this->contributorA->id,
            'assigned_by' => $this->admin->id,
            'assigned_at' => Carbon::create(2026, 12, 10, 8, 0, 0, 'UTC'),
            'worked_time_seconds' => 1200,
        ]);

        // Task contributorA has NO access to
        $privateTask = Task::create([
            'name' => 'Private Other Task',
            'project_id' => $this->otherProject->id,
            'status_id' => $this->completedStatus->id,
            'current_assignee_id' => $this->contributorB->id,
            'request_status' => Task::REQUEST_APPROVED,
            'completed_at' => Carbon::create(2026, 12, 10, 12, 0, 0, 'UTC'),
            'added_by' => $this->admin->id,
        ]);
        $this->logTime($privateTask, $this->contributorB, 1200, true, false);

        $productivityResponse = $this->actingAs($this->contributorA)->get(route('reports.productivity', [
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
        ]));

        $productivityResponse->assertOk();
        $rows = $productivityResponse->viewData('reports')->getCollection()->keyBy('user_id');
        $this->assertSame(1, $rows[$this->contributorA->id]['completed_tasks_count']);
        $this->assertFalse($rows->has($this->contributorB->id));

        $taskReportResponse = $this->actingAs($this->contributorA)->get(route('reports.tasks', [
            'productivity_user_id' => [$this->contributorA->id],
            'status_id' => [$this->completedStatus->id],
            'completed_start_date' => '2026-12-01',
            'completed_end_date' => '2026-12-31',
        ]));

        $taskReportResponse->assertOk();
        $taskReportResponse->assertViewHas('tasks', fn($tasks) => $tasks->total() === 1);
        $taskReportResponse->assertSee('Created By Contributor A');
        $taskReportResponse->assertDontSee('Private Other Task');
    }
}
