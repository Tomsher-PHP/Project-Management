<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStageHistory;
use App\Models\ProjectStatus;
use App\Models\StageTemplate;
use App\Models\User;
use App\Services\ProjectStageRoadmapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProjectStageTransitionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        $compiledViewsPath = sys_get_temp_dir() . '/pm_test_views';
        if (! is_dir($compiledViewsPath)) {
            mkdir($compiledViewsPath, 0777, true);
        }
        putenv("VIEW_COMPILED_PATH={$compiledViewsPath}");
        $_ENV['VIEW_COMPILED_PATH'] = $compiledViewsPath;
        $_SERVER['VIEW_COMPILED_PATH'] = $compiledViewsPath;

        parent::setUp();
    }

    private function createUserWithPermissions(array $permissions): User
    {
        $user = User::factory()->create();

        foreach ($permissions as $permissionName) {
            Permission::firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
            $user->givePermissionTo($permissionName);
        }

        return $user;
    }

    private function seedRoadmapProject(): array
    {
        $status = ProjectStatus::create([
            'name' => 'In Progress',
            'code' => ProjectStatus::generateUniqueCode(),
            'color' => '#3B82F6',
            'type' => 'in_progress',
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'customer_code' => 'CUST200',
            'name' => 'Roadmap Customer',
            'email' => 'roadmap@example.com',
            'is_active' => true,
        ]);

        $stage1 = ProjectStage::create(['name' => 'Planning', 'code' => ProjectStage::generateUniqueCode(), 'color' => '#111111', 'sort_order' => 1, 'is_active' => true]);
        $stage2 = ProjectStage::create(['name' => 'Design', 'code' => ProjectStage::generateUniqueCode(), 'color' => '#222222', 'sort_order' => 2, 'is_active' => true]);
        $stage3 = ProjectStage::create(['name' => 'Development', 'code' => ProjectStage::generateUniqueCode(), 'color' => '#333333', 'sort_order' => 3, 'is_active' => true]);
        $stage4 = ProjectStage::create(['name' => 'Testing', 'code' => ProjectStage::generateUniqueCode(), 'color' => '#444444', 'sort_order' => 4, 'is_active' => true]);
        $outsideStage = ProjectStage::create(['name' => 'Unrelated Stage', 'code' => ProjectStage::generateUniqueCode(), 'color' => '#555555', 'sort_order' => 5, 'is_active' => true]);

        $template = StageTemplate::create([
            'name' => 'Delivery Roadmap',
            'is_default' => true,
            'is_active' => true,
        ]);
        $template->items()->create(['project_stage_id' => $stage1->id, 'sort_order' => 1]);
        $template->items()->create(['project_stage_id' => $stage2->id, 'sort_order' => 2]);
        $template->items()->create(['project_stage_id' => $stage3->id, 'sort_order' => 3]);
        $template->items()->create(['project_stage_id' => $stage4->id, 'sort_order' => 4]);

        $altTemplate = StageTemplate::create([
            'name' => 'Alt Roadmap',
            'is_default' => false,
            'is_active' => true,
        ]);
        $altTemplate->items()->create(['project_stage_id' => $outsideStage->id, 'sort_order' => 1]);

        $project = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Transition Test Project',
            'customer_id' => $customer->id,
            'project_flow' => 'agile',
            'priority' => 'medium',
            'status_id' => $status->id,
            'project_stage_id' => null,
        ]);

        app(ProjectStageRoadmapService::class)->allocateTemplate($project, $template->id);

        return compact('project', 'customer', 'status', 'stage1', 'stage2', 'stage3', 'stage4', 'outsideStage', 'template', 'altTemplate');
    }

    public function test_roadmap_stage_transitions_skip_backward_mandatory_remarks_and_template_lock(): void
    {
        $data = $this->seedRoadmapProject();
        $project = $data['project'];
        $user = $this->createUserWithPermissions(['project.view', 'project.view_all_projects', 'project.edit']);
        $today = now(config('constants.timezone'))->toDateString();

        // Header shows "Not Started" initially and excludes outsideStage
        $this->actingAs($user)
            ->get(route('projects.edit', $project))
            ->assertOk()
            ->assertSee('Not Started')
            ->assertSee('Planning')
            ->assertDontSee('Unrelated Stage');

        // 1. Initial selection (first stage) without remarks succeeds
        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $data['stage1']->id,
                'change_date' => $today,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame($data['stage1']->id, $project->fresh()->project_stage_id);
        $this->assertSame(1, ProjectStageHistory::where('project_id', $project->id)->count());

        // Template is now locked
        $this->actingAs($user)
            ->putJson(route('projects.settings.stage_template.update', $project), [
                'stage_template_id' => $data['altTemplate']->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['stage_template_id']);

        // 2. Forward skip (stage1 -> stage3, bypassing stage2) requires remarks
        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $data['stage3']->id,
                'change_date' => $today,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['remarks']);

        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $data['stage3']->id,
                'change_date' => $today,
                'remarks' => 'Skipping design per client request',
            ])
            ->assertOk();

        // Only actual transition recorded (no artificial record for stage2)
        $this->assertSame($data['stage3']->id, $project->fresh()->project_stage_id);
        $this->assertSame(2, ProjectStageHistory::where('project_id', $project->id)->count());
        $this->assertCount(4, $project->stageRoadmaps()->get());

        // 3. Normal forward progression (stage3 -> stage4) without remarks succeeds
        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $data['stage4']->id,
                'change_date' => $today,
            ])
            ->assertOk();

        $this->assertSame($data['stage4']->id, $project->fresh()->project_stage_id);

        // 4. Backward movement to previously skipped stage (stage4 -> stage2) requires remarks
        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $data['stage2']->id,
                'change_date' => $today,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['remarks']);

        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $data['stage2']->id,
                'change_date' => $today,
                'remarks' => 'Revisiting skipped design stage',
            ])
            ->assertOk();

        $this->assertSame($data['stage2']->id, $project->fresh()->project_stage_id);
        $this->assertSame(4, ProjectStageHistory::where('project_id', $project->id)->count());
    }

    public function test_invalid_transitions_and_permissions_are_rejected(): void
    {
        $data = $this->seedRoadmapProject();
        $project = $data['project'];
        $today = now(config('constants.timezone'))->toDateString();

        // Permission check
        $viewOnlyUser = $this->createUserWithPermissions(['project.view', 'project.view_all_projects']);
        $this->actingAs($viewOnlyUser)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $data['stage1']->id,
                'change_date' => $today,
            ])
            ->assertForbidden();

        $user = $this->createUserWithPermissions(['project.view', 'project.view_all_projects', 'project.edit']);

        // Outside roadmap stage rejected
        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $data['outsideStage']->id,
                'change_date' => $today,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['project_stage_id']);

        // Move to stage1 first
        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $data['stage1']->id,
                'change_date' => $today,
            ])
            ->assertOk();

        // Same stage rejected
        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $data['stage1']->id,
                'change_date' => $today,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['project_stage_id']);

        // Resetting to NULL rejected
        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => null,
                'change_date' => $today,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['project_stage_id']);
    }

    public function test_project_without_stage_template_cannot_change_stage(): void
    {
        $data = $this->seedRoadmapProject();
        $user = $this->createUserWithPermissions(['project.view', 'project.view_all_projects', 'project.edit']);
        $today = now(config('constants.timezone'))->toDateString();

        $unassignedProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Unassigned Stage Template Project',
            'customer_id' => $data['customer']->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $data['status']->id,
            'project_stage_id' => null,
            'stage_template_id' => null,
        ]);

        // Cannot move to any stage when no stage template/roadmap is assigned
        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $unassignedProject), [
                'project_stage_id' => $data['outsideStage']->id,
                'change_date' => $today,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['project_stage_id']);

        $this->assertNull($unassignedProject->fresh()->project_stage_id);
        $this->assertSame(0, $unassignedProject->stageHistories()->count());

        // Project detail page does not render stage dropdown or stage timeline when unassigned
        $this->actingAs($user)
            ->get(route('projects.edit', $unassignedProject))
            ->assertOk()
            ->assertDontSee('data-field="project_stage_id"', false);

        $this->actingAs($user)
            ->getJson(route('projects.tabs.show', ['project' => $unassignedProject, 'tab' => 'history']))
            ->assertOk()
            ->assertDontSee('Stage Timeline');
    }
}
