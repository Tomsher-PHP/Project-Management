<?php

namespace Tests\Feature;

use App\Models\AgileMilestoneStatus;
use App\Models\AgileSprintStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ProjectMilestone;
use App\Models\ProjectSprint;
use App\Models\ProjectStatus;
use App\Models\ProjectTimeline;
use App\Models\Task;
use App\Models\TaskMode;
use App\Models\TaskStatus;
use App\Models\TaskType;
use App\Models\User;
use App\Services\ProjectServices;
use App\Services\ProjectSetupCompletionService;
use App\Services\Reports\MilestoneReportService;
use App\Services\Reports\SprintReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MilestoneBacklogSprintTest extends TestCase
{
    use RefreshDatabase;

    protected ProjectStatus $projectStatus;
    protected TaskType $taskType;
    protected TaskMode $taskMode;
    protected TaskStatus $agileStatus;
    protected TaskStatus $linearStatus;
    protected AgileMilestoneStatus $milestoneStatus;
    protected AgileSprintStatus $sprintStatus;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([
            'task.create',
            'task.edit',
            'task.view',
            'task.view_all_tasks',
            'task.move',
            'project.view',
            'project.view_all_projects',
            'project.edit',
            'project_milestone.delete',
            'project_sprint.edit',
            'project_sprint.delete',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->projectStatus = ProjectStatus::create([
            'name' => 'Open',
            'code' => 'open',
            'color' => '#6c757d',
            'type' => 'open',
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
            'is_system' => true,
        ]);

        $this->taskType = TaskType::create([
            'name' => 'Normal',
            'code' => 'normal',
            'color' => '#a9aaa9',
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
            'is_system' => true,
        ]);

        $this->taskMode = TaskMode::create([
            'name' => 'New',
            'code' => 'new',
            'color' => '#3B82F6',
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
            'is_system' => true,
        ]);

        $this->agileStatus = TaskStatus::create([
            'name' => 'Todo',
            'code' => 'todo',
            'color' => '#6c757d',
            'flow_type' => 'agile',
            'type' => 'pending',
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
            'is_system' => true,
        ]);

        $this->linearStatus = TaskStatus::create([
            'name' => 'Pending',
            'code' => 'pending',
            'color' => '#6c757d',
            'flow_type' => 'linear',
            'type' => 'pending',
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
            'is_system' => true,
        ]);

        $this->milestoneStatus = AgileMilestoneStatus::create([
            'name' => 'Open',
            'code' => 'open',
            'color' => '#22C55E',
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
            'is_system' => true,
        ]);

        $this->sprintStatus = AgileSprintStatus::create([
            'name' => 'Planned',
            'code' => 'planned',
            'color' => '#3B82F6',
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
            'is_system' => true,
        ]);
    }

    protected function createAuthorizedUser(array $permissions = []): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions ?: [
            'task.create',
            'task.edit',
            'task.view',
            'task.view_all_tasks',
            'task.move',
            'project.view',
            'project.view_all_projects',
            'project.edit',
            'project_milestone.delete',
            'project_sprint.edit',
            'project_sprint.delete',
        ]);

        return $user;
    }

    protected function createAgileProject(User $user, string $name = 'Agile Project'): array
    {
        static $counter = 1;
        $project = Project::create([
            'name' => $name,
            'project_code' => 'AGL-' . str_pad((string) $counter++, 4, '0', STR_PAD_LEFT),
            'project_flow' => 'agile',
            'status_id' => $this->projectStatus->id,
            'is_active' => true,
            'added_by' => $user->id,
        ]);

        $timeline = ProjectTimeline::create([
            'project_id' => $project->id,
            'name' => 'Main Timeline',
            'status' => ProjectTimeline::STATUS_ACTIVE,
            'sort_order' => 1,
            'is_default' => true,
            'added_by' => $user->id,
        ]);

        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'is_active' => true,
        ]);

        return [$project, $timeline];
    }

    protected function createMilestone(Project $project, string $name, int $order = 1): ProjectMilestone
    {
        return ProjectMilestone::create([
            'project_id' => $project->id,
            'name' => $name,
            'status_id' => $this->milestoneStatus->id,
            'sort_order' => $order,
            'is_backlog' => false,
            'is_system' => false,
        ]);
    }

    protected function createSprint(Project $project, ProjectMilestone $milestone, string $name, int $order = 1): ProjectSprint
    {
        return ProjectSprint::create([
            'project_id' => $project->id,
            'project_milestone_id' => $milestone->id,
            'name' => $name,
            'status_id' => $this->sprintStatus->id,
            'sort_order' => $order,
            'is_backlog' => false,
            'is_system' => false,
        ]);
    }

    public function test_task_creation_without_milestone_or_sprint_uses_unplanned_work_and_project_backlog(): void
    {
        $user = $this->createAuthorizedUser();
        [$project, $timeline] = $this->createAgileProject($user);
        $milestone = $this->createMilestone($project, 'Phase 1');

        $this->actingAs($user)
            ->postJson(route('tasks.store'), [
                'project_id' => $project->id,
                'project_timeline_id' => $timeline->id,
                'name' => 'Project Backlog Task',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i'),
            ])
            ->assertOk();

        $task = Task::where('name', 'Project Backlog Task')->firstOrFail();

        $this->assertTrue((bool) $task->projectMilestone->is_backlog);
        $this->assertSame('Unplanned Work', $task->projectMilestone->name);
        $this->assertTrue((bool) $task->projectSprint->is_backlog);
        $this->assertSame('Backlog', $task->projectSprint->name);
        $this->assertSame(0, $milestone->projectSprints()->count());
    }

    public function test_task_creation_with_milestone_without_sprint_lazily_creates_and_reuses_milestone_backlog(): void
    {
        $user = $this->createAuthorizedUser();
        [$project, $timeline] = $this->createAgileProject($user);
        $milestone1 = $this->createMilestone($project, 'Milestone 1', 1);
        $milestone2 = $this->createMilestone($project, 'Milestone 2', 2);

        $this->actingAs($user)
            ->postJson(route('tasks.store'), [
                'project_id' => $project->id,
                'project_timeline_id' => $timeline->id,
                'project_milestone_id' => $milestone1->id,
                'name' => 'M1 Backlog Task 1',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i'),
            ])
            ->assertOk();

        $task1 = Task::where('name', 'M1 Backlog Task 1')->firstOrFail();
        $this->assertSame($milestone1->id, $task1->project_milestone_id);
        $this->assertTrue((bool) $task1->projectSprint->is_backlog);
        $this->assertTrue((bool) $task1->projectSprint->is_system);
        $this->assertSame('Backlog', $task1->projectSprint->name);

        // Lazy: Milestone 2 and Unplanned Work should NOT be created yet
        $this->assertSame(0, $milestone2->projectSprints()->count());
        $this->assertDatabaseMissing('project_milestones', [
            'project_id' => $project->id,
            'is_backlog' => true,
        ]);

        // Second task in Milestone 1 reuses the same backlog sprint
        $this->actingAs($user)
            ->postJson(route('tasks.store'), [
                'project_id' => $project->id,
                'project_timeline_id' => $timeline->id,
                'project_milestone_id' => $milestone1->id,
                'name' => 'M1 Backlog Task 2',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i'),
            ])
            ->assertOk();

        $task2 = Task::where('name', 'M1 Backlog Task 2')->firstOrFail();
        $this->assertSame($task1->project_sprint_id, $task2->project_sprint_id);
        $this->assertSame(1, $milestone1->projectSprints()->where('is_backlog', true)->count());

        // Task in Milestone 2 creates its own independent backlog sprint
        $this->actingAs($user)
            ->postJson(route('tasks.store'), [
                'project_id' => $project->id,
                'project_timeline_id' => $timeline->id,
                'project_milestone_id' => $milestone2->id,
                'name' => 'M2 Backlog Task',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i'),
            ])
            ->assertOk();

        $task3 = Task::where('name', 'M2 Backlog Task')->firstOrFail();
        $this->assertSame($milestone2->id, $task3->project_milestone_id);
        $this->assertNotSame($task1->project_sprint_id, $task3->project_sprint_id);

        // Project-level Unplanned Work backlog still works independently
        $this->actingAs($user)
            ->postJson(route('tasks.store'), [
                'project_id' => $project->id,
                'project_timeline_id' => $timeline->id,
                'name' => 'Project Level Backlog Task',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i'),
            ])
            ->assertOk();

        $task4 = Task::where('name', 'Project Level Backlog Task')->firstOrFail();
        $this->assertTrue((bool) $task4->projectMilestone->is_backlog);
        $this->assertNotSame($task1->project_sprint_id, $task4->project_sprint_id);
        $this->assertNotSame($task3->project_sprint_id, $task4->project_sprint_id);
    }

    public function test_task_creation_with_regular_sprint_uses_selected_sprint(): void
    {
        $user = $this->createAuthorizedUser();
        [$project, $timeline] = $this->createAgileProject($user);
        $milestone = $this->createMilestone($project, 'Milestone 1');
        $sprint = $this->createSprint($project, $milestone, 'Sprint 1');

        $this->actingAs($user)
            ->postJson(route('tasks.store'), [
                'project_id' => $project->id,
                'project_timeline_id' => $timeline->id,
                'project_milestone_id' => $milestone->id,
                'project_sprint_id' => $sprint->id,
                'name' => 'Regular Sprint Task',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i'),
            ])
            ->assertOk();

        $task = Task::where('name', 'Regular Sprint Task')->firstOrFail();
        $this->assertSame($milestone->id, $task->project_milestone_id);
        $this->assertSame($sprint->id, $task->project_sprint_id);
        $this->assertSame(0, $milestone->projectSprints()->where('is_backlog', true)->count());
    }

    public function test_soft_deleted_milestone_backlog_sprint_is_restored_without_duplication(): void
    {
        $user = $this->createAuthorizedUser();
        [$project, $timeline] = $this->createAgileProject($user);
        $milestone = $this->createMilestone($project, 'Milestone 1');

        $projectServices = app(ProjectServices::class);
        $backlogSprint = $projectServices->findOrCreateBacklogSprint($project, $milestone);
        $backlogSprint->delete();
        $this->assertSoftDeleted('project_sprints', ['id' => $backlogSprint->id]);

        $this->actingAs($user)
            ->postJson(route('tasks.store'), [
                'project_id' => $project->id,
                'project_timeline_id' => $timeline->id,
                'project_milestone_id' => $milestone->id,
                'name' => 'Restored Backlog Task',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i'),
            ])
            ->assertOk();

        $task = Task::where('name', 'Restored Backlog Task')->firstOrFail();
        $this->assertSame($backlogSprint->id, $task->project_sprint_id);
        $this->assertNull($backlogSprint->fresh()->deleted_at);
        $this->assertSame(1, ProjectSprint::withTrashed()->where('project_milestone_id', $milestone->id)->where('is_backlog', true)->count());
    }

    public function test_invalid_deleted_and_cross_project_milestone_or_sprint_combinations_are_rejected(): void
    {
        $user = $this->createAuthorizedUser();
        [$project1, $timeline1] = $this->createAgileProject($user, 'Project 1');
        [$project2] = $this->createAgileProject($user, 'Project 2');

        $m1 = $this->createMilestone($project1, 'P1 M1', 1);
        $m2 = $this->createMilestone($project1, 'P1 M2', 2);
        $s2 = $this->createSprint($project1, $m2, 'P1 M2 S1');

        $deletedMilestone = $this->createMilestone($project1, 'Deleted M', 3);
        $deletedMilestone->delete();

        $otherProjectMilestone = $this->createMilestone($project2, 'P2 M1', 1);

        // Sprint does not belong to selected milestone
        $this->actingAs($user)
            ->postJson(route('tasks.store'), [
                'project_id' => $project1->id,
                'project_timeline_id' => $timeline1->id,
                'project_milestone_id' => $m1->id,
                'project_sprint_id' => $s2->id,
                'name' => 'Mismatched Task',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('project_sprint_id');

        // Deleted milestone cannot be selected
        $this->actingAs($user)
            ->postJson(route('tasks.store'), [
                'project_id' => $project1->id,
                'project_timeline_id' => $timeline1->id,
                'project_milestone_id' => $deletedMilestone->id,
                'name' => 'Deleted Milestone Task',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('project_milestone_id');

        // Cross-project milestone cannot be selected
        $this->actingAs($user)
            ->postJson(route('tasks.store'), [
                'project_id' => $project1->id,
                'project_timeline_id' => $timeline1->id,
                'project_milestone_id' => $otherProjectMilestone->id,
                'name' => 'Cross Project Milestone Task',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('project_milestone_id');
    }

    public function test_task_update_and_cross_project_move_support_milestone_without_sprint(): void
    {
        $user = $this->createAuthorizedUser();
        [$project1, $timeline1] = $this->createAgileProject($user, 'Source Project');
        [$project2, $timeline2] = $this->createAgileProject($user, 'Target Project');

        $m1 = $this->createMilestone($project1, 'M1');
        $s1 = $this->createSprint($project1, $m1, 'S1');
        $targetMilestone = $this->createMilestone($project2, 'Target M1');

        $task = Task::create([
            'project_id' => $project1->id,
            'project_timeline_id' => $timeline1->id,
            'project_milestone_id' => $m1->id,
            'project_sprint_id' => $s1->id,
            'name' => 'Movable Task',
            'status_id' => $this->agileStatus->id,
            'task_type_id' => $this->taskType->id,
            'task_mode_id' => $this->taskMode->id,
            'priority' => 'medium',
            'request_status' => 'approved',
        ]);

        // Update task to milestone without sprint
        $this->actingAs($user)
            ->putJson(route('projects.tasks.update', [$project1, $task]), [
                'name' => 'Movable Task',
                'project_milestone_id' => $m1->id,
                'project_sprint_id' => null,
                'task_type_id' => $this->taskType->id,
                'task_mode_id' => $this->taskMode->id,
                'priority' => 'medium',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i'),
                'estimated_time_minutes' => 30,
            ])
            ->assertOk();

        $task->refresh();
        $this->assertSame($m1->id, $task->project_milestone_id);
        $this->assertTrue((bool) $task->projectSprint->is_backlog);
        $this->assertNotSame($s1->id, $task->project_sprint_id);

        // Cross-project move to targetMilestone without sprint
        $this->actingAs($user)
            ->patchJson(route('projects.tasks.move', [$project1, $task]), [
                'move_to_another_project' => 1,
                'target_project_id' => $project2->id,
                'project_timeline_id' => $timeline2->id,
                'target_milestone_id' => $targetMilestone->id,
            ])
            ->assertOk();

        $task->refresh();
        $this->assertSame($project2->id, $task->project_id);
        $this->assertSame($targetMilestone->id, $task->project_milestone_id);
        $this->assertTrue((bool) $task->projectSprint->is_backlog);
    }

    public function test_parent_task_dropdown_and_subtask_placement_for_milestone_backlog(): void
    {
        $user = $this->createAuthorizedUser();
        [$project, $timeline] = $this->createAgileProject($user);
        $m1 = $this->createMilestone($project, 'M1', 1);
        $m2 = $this->createMilestone($project, 'M2', 2);

        // Fetching parent options for M2 before any backlog sprint exists must NOT create a backlog sprint
        $this->actingAs($user)
            ->getJson(route('tasks.quick-create-parent-options', [
                'project_id' => $project->id,
                'project_milestone_id' => $m2->id,
            ]))
            ->assertOk()
            ->assertJson(['status' => true, 'options' => []]);

        $this->assertSame(0, $m2->projectSprints()->count());

        // Create parent task in M1 backlog
        $this->actingAs($user)
            ->postJson(route('tasks.store'), [
                'project_id' => $project->id,
                'project_timeline_id' => $timeline->id,
                'project_milestone_id' => $m1->id,
                'name' => 'M1 Backlog Parent',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i'),
            ])
            ->assertOk();

        $parentTask = Task::where('name', 'M1 Backlog Parent')->firstOrFail();

        // Both parent dropdown endpoints return M1 Backlog Parent when M1 is selected without sprint
        $this->actingAs($user)
            ->getJson(route('tasks.quick-create-parent-options', [
                'project_id' => $project->id,
                'project_milestone_id' => $m1->id,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', (string) $parentTask->id);

        $this->actingAs($user)
            ->getJson(route('projects.tasks.parent-options', [
                'project' => $project->id,
                'project_milestone_id' => $m1->id,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', (string) $parentTask->id);

        // Unplanned Work dropdown should NOT return M1 Backlog Parent
        $this->actingAs($user)
            ->getJson(route('tasks.quick-create-parent-options', [
                'project_id' => $project->id,
            ]))
            ->assertOk()
            ->assertJsonCount(0, 'options');

        // Creating subtask under M1 Backlog Parent succeeds
        $this->actingAs($user)
            ->postJson(route('tasks.store'), [
                'project_id' => $project->id,
                'project_timeline_id' => $timeline->id,
                'project_milestone_id' => $m1->id,
                'parent_task_id' => $parentTask->id,
                'name' => 'M1 Backlog Child',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i'),
            ])
            ->assertOk();

        $childTask = Task::where('name', 'M1 Backlog Child')->firstOrFail();
        $this->assertSame($parentTask->project_sprint_id, $childTask->project_sprint_id);
    }

    public function test_milestone_deletion_allows_empty_backlog_and_blocks_non_empty_backlog_and_backlog_sprint_is_protected(): void
    {
        $user = $this->createAuthorizedUser();
        [$project, $timeline] = $this->createAgileProject($user);
        $milestone = $this->createMilestone($project, 'Deletable Milestone');

        $projectServices = app(ProjectServices::class);
        $backlogSprint = $projectServices->findOrCreateBacklogSprint($project, $milestone);

        // Backlog sprint cannot be manually deleted or edited
        $this->actingAs($user)
            ->deleteJson(route('projects.sprints.destroy', [$project, $backlogSprint]))
            ->assertUnprocessable();

        // Build Project Sprints modal payload excludes backlog sprint while milestone cards still render it
        $sprintIndexResponse = $this->actingAs($user)
            ->getJson(route('projects.milestones.sprints.index', [$project, $milestone, 'all' => 1]))
            ->assertOk();
        $this->assertSame([], $sprintIndexResponse->json('sprints'));
        $this->assertStringContainsString('Backlog', (string) $sprintIndexResponse->json('items_html'));

        // Create and soft-delete a task in the milestone's backlog
        $task = Task::create([
            'project_id' => $project->id,
            'project_timeline_id' => $timeline->id,
            'project_milestone_id' => $milestone->id,
            'project_sprint_id' => $backlogSprint->id,
            'name' => 'Blocking Task',
            'status_id' => $this->agileStatus->id,
            'request_status' => 'approved',
        ]);

        // Blocked while task is active
        $this->actingAs($user)
            ->deleteJson(route('projects.milestones.destroy', [$project, $milestone]))
            ->assertUnprocessable();

        // Still blocked while task is soft-deleted (restoration safety)
        $task->delete();
        $this->actingAs($user)
            ->deleteJson(route('projects.milestones.destroy', [$project, $milestone]))
            ->assertUnprocessable();

        // Force delete task so backlog is genuinely empty -> milestone & empty backlog sprint delete together
        $task->forceDelete();
        $this->actingAs($user)
            ->deleteJson(route('projects.milestones.destroy', [$project, $milestone]))
            ->assertOk();

        $this->assertSoftDeleted('project_milestones', ['id' => $milestone->id]);
        $this->assertSoftDeleted('project_sprints', ['id' => $backlogSprint->id]);
    }

    public function test_setup_completion_and_reports_exclude_milestone_backlog_sprints_while_preserving_linear_projects(): void
    {
        $user = $this->createAuthorizedUser();
        [$project, $timeline] = $this->createAgileProject($user);
        $milestone = $this->createMilestone($project, 'Milestone 1');

        $projectServices = app(ProjectServices::class);
        $projectServices->findOrCreateBacklogSprint($project, $milestone);

        $completion = app(ProjectSetupCompletionService::class)->calculate($project->fresh());
        $sprintParam = collect($completion['parameters'])->firstWhere('key', 'sprints');
        $this->assertFalse($sprintParam['completed']);

        $this->actingAs($user);
        $reportRequest = new \Illuminate\Http\Request(['project_id' => [$project->id]]);
        $reportRequest->setUserResolver(fn () => $user);
        $milestones = app(MilestoneReportService::class)->getMilestones($reportRequest, 15);
        $sprints = app(SprintReportService::class)->getSprints($reportRequest, 15);
        $this->assertSame(1, $milestones->total());
        $this->assertSame(0, $sprints->total());

        // Linear project ignores milestone/sprint
        $linearProject = Project::create([
            'name' => 'Linear Project',
            'project_code' => 'LIN-0001',
            'project_flow' => 'linear',
            'status_id' => $this->projectStatus->id,
            'is_active' => true,
            'added_by' => $user->id,
        ]);
        $linearTimeline = ProjectTimeline::create([
            'project_id' => $linearProject->id,
            'name' => 'Linear Timeline',
            'status' => ProjectTimeline::STATUS_ACTIVE,
            'sort_order' => 1,
            'is_default' => true,
            'added_by' => $user->id,
        ]);
        ProjectMember::create([
            'project_id' => $linearProject->id,
            'user_id' => $user->id,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->postJson(route('tasks.store'), [
                'project_id' => $linearProject->id,
                'project_timeline_id' => $linearTimeline->id,
                'name' => 'Linear Task',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i'),
            ])
            ->assertOk();

        $linearTask = Task::where('name', 'Linear Task')->firstOrFail();
        $this->assertNull($linearTask->project_milestone_id);
        $this->assertNull($linearTask->project_sprint_id);

        $linearPlacement = $projectServices->finalizeTaskPlacement($linearProject, $milestone->id, null);
        $this->assertNull($linearPlacement['project_milestone_id']);
        $this->assertNull($linearPlacement['project_sprint_id']);
    }
}
