<?php

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectSprint;
use App\Models\ProjectStatus;
use App\Models\Task;
use App\Models\TaskStatus;
use App\Models\TaskTimeLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TimeTrackingReportProjectFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ProjectStatus $projectStatus;

    private TaskStatus $taskStatus;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Configuration::create([
            'company_name' => 'Test Company',
            'email' => 'admin@example.com',
        ]);

        foreach (['reports.time_tracking_view', 'reports.time_tracking_export'] as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $this->user = User::factory()->create([
            'is_super_admin' => false,
            'is_active' => true,
        ]);
        $this->user->givePermissionTo(['reports.time_tracking_view', 'reports.time_tracking_export']);

        $this->projectStatus = ProjectStatus::create([
            'name' => 'Active',
            'slug' => 'active',
            'color' => '#10B981',
            'is_default' => true,
        ]);

        $this->taskStatus = TaskStatus::create([
            'name' => 'In Progress',
            'code' => 'in_progress',
            'color' => '#3B82F6',
            'is_default' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function createProjectWithLog(string $projectName, int $durationSeconds, ?string $milestoneName = null, ?string $sprintName = null): array
    {
        $project = Project::factory()->create([
            'name' => $projectName,
            'status_id' => $this->projectStatus->id,
            'added_by' => $this->user->id,
            'is_system' => false,
        ]);

        $milestone = null;
        $sprint = null;

        if ($milestoneName !== null) {
            $milestone = ProjectMilestone::create([
                'project_id' => $project->id,
                'name' => $milestoneName,
                'added_by' => $this->user->id,
            ]);
        }

        if ($sprintName !== null && $milestone !== null) {
            $sprint = ProjectSprint::create([
                'project_id' => $project->id,
                'project_milestone_id' => $milestone->id,
                'name' => $sprintName,
                'added_by' => $this->user->id,
            ]);
        }

        $task = Task::create([
            'name' => "{$projectName} Task",
            'project_id' => $project->id,
            'project_milestone_id' => $milestone?->id,
            'project_sprint_id' => $sprint?->id,
            'status_id' => $this->taskStatus->id,
            'request_status' => Task::REQUEST_APPROVED,
            'added_by' => $this->user->id,
        ]);

        TaskTimeLog::create([
            'task_id' => $task->id,
            'user_id' => $this->user->id,
            'started_at' => Carbon::create(2026, 12, 10, 9, 0, 0, 'UTC'),
            'ended_at' => Carbon::create(2026, 12, 10, 9, 0, 0, 'UTC')->addSeconds($durationSeconds),
            'duration_seconds' => $durationSeconds,
            'is_approved' => true,
        ]);

        return compact('project', 'milestone', 'sprint', 'task');
    }

    public function test_initial_load_does_not_populate_project_milestone_or_sprint_options(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 10, 0, 0, 'UTC'));

        $this->createProjectWithLog('Alpha Project', 3600, 'Alpha Milestone', 'Alpha Sprint');

        $response = $this->actingAs($this->user)->get(route('reports.time_tracking'));

        $response->assertOk();
        $response->assertViewMissing('projects');
        $response->assertViewHas('selectedProjects', fn($selected) => $selected->isEmpty());
        $response->assertViewHas('projectMilestones', fn($milestones) => $milestones->isEmpty());
        $response->assertViewHas('projectSprints', fn($sprints) => $sprints->isEmpty());
        $response->assertSee('name="project_ids[]"', false);
        $response->assertSee('class="tom-select-lazy w-full"', false);
    }

    public function test_filter_projects_endpoint_requires_permission_and_supports_search(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 10, 0, 0, 'UTC'));

        $this->createProjectWithLog('Apollo CRM', 1800);
        $this->createProjectWithLog('Zephyr Billing', 1800);

        $unauthorized = User::factory()->create([
            'is_super_admin' => false,
            'is_active' => true,
        ]);

        $this->actingAs($unauthorized)
            ->getJson(route('reports.time_tracking.filter_projects', ['q' => 'Apollo']))
            ->assertForbidden();

        $response = $this->actingAs($this->user)
            ->getJson(route('reports.time_tracking.filter_projects', ['q' => 'Apollo']));

        $response->assertOk();
        $response->assertJsonCount(1);
        $response->assertJsonFragment([
            'text' => 'Apollo CRM',
        ]);
    }

    public function test_multiple_project_ids_filter_records_total_seconds_cascading_filters_and_export(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 10, 0, 0, 'UTC'));

        $alpha = $this->createProjectWithLog('Alpha Project', 3600, 'Alpha M1', 'Alpha S1');
        $beta = $this->createProjectWithLog('Beta Project', 1800, 'Beta M1', 'Beta S1');
        $gamma = $this->createProjectWithLog('Gamma Project', 7200, 'Gamma M1', 'Gamma S1');

        $selectedIds = [$alpha['project']->id, $beta['project']->id];

        $response = $this->actingAs($this->user)->get(route('reports.time_tracking', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'project_ids' => $selectedIds,
        ]));

        $response->assertOk();
        $response->assertViewHas('totalSeconds', 5400.0);
        $response->assertViewHas('selectedProjects', fn($selected) => $selected->pluck('id')->all() === $selectedIds);
        $response->assertSee('<option value="' . $alpha['project']->id . '" selected>', false);
        $response->assertSee('<option value="' . $beta['project']->id . '" selected>', false);
        $response->assertDontSee('Gamma Project Task');

        // Milestones load only when projects are selected
        $this->actingAs($this->user)
            ->getJson(route('reports.time_tracking.filter_milestones', [
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
            ]))
            ->assertOk()
            ->assertJson(['milestones' => []]);

        $milestoneResponse = $this->actingAs($this->user)
            ->getJson(route('reports.time_tracking.filter_milestones', [
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'project_ids' => $selectedIds,
            ]));

        $milestoneResponse->assertOk();
        $milestoneResponse->assertJsonCount(2, 'milestones');

        // Sprints load only when both project_ids and project_milestone_id are selected
        $this->actingAs($this->user)
            ->getJson(route('reports.time_tracking.filter_sprints', [
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'project_ids' => $selectedIds,
            ]))
            ->assertOk()
            ->assertJson(['sprints' => []]);

        $sprintResponse = $this->actingAs($this->user)
            ->getJson(route('reports.time_tracking.filter_sprints', [
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'project_ids' => $selectedIds,
                'project_milestone_id' => [$alpha['milestone']->id],
            ]));

        $sprintResponse->assertOk();
        $sprintResponse->assertJsonCount(1, 'sprints');
        $sprintResponse->assertJsonFragment(['id' => $alpha['sprint']->id]);
    }
}
