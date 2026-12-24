<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStageHistory;
use App\Models\ProjectStageRoadmap;
use App\Models\ProjectStatus;
use App\Models\StageTemplate;
use App\Models\User;
use App\Services\ProjectStageRoadmapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProjectSettingsStageTemplateTest extends TestCase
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

    private function seedData(): array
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
            'customer_code' => 'CUST100',
            'name' => 'Test Customer',
            'email' => 'customer@example.com',
            'is_active' => true,
        ]);

        $stageA = ProjectStage::create([
            'name' => 'Planning',
            'code' => ProjectStage::generateUniqueCode(),
            'color' => '#111111',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $stageB = ProjectStage::create([
            'name' => 'Development',
            'code' => ProjectStage::generateUniqueCode(),
            'color' => '#222222',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $stageC = ProjectStage::create([
            'name' => 'Handover',
            'code' => ProjectStage::generateUniqueCode(),
            'color' => '#333333',
            'sort_order' => 3,
            'is_active' => true,
        ]);

        $templateOne = StageTemplate::create([
            'name' => 'Template One',
            'is_default' => true,
            'is_active' => true,
        ]);
        $templateOne->items()->create(['project_stage_id' => $stageA->id, 'sort_order' => 1]);
        $templateOne->items()->create(['project_stage_id' => $stageB->id, 'sort_order' => 2]);

        $templateTwo = StageTemplate::create([
            'name' => 'Template Two',
            'is_default' => false,
            'is_active' => true,
        ]);
        $templateTwo->items()->create(['project_stage_id' => $stageC->id, 'sort_order' => 1]);
        $templateTwo->items()->create(['project_stage_id' => $stageA->id, 'sort_order' => 2]);

        $project = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Settings Stage Template Project',
            'customer_id' => $customer->id,
            'project_flow' => 'agile',
            'priority' => 'medium',
            'status_id' => $status->id,
            'project_stage_id' => null,
        ]);

        return compact('project', 'stageA', 'stageB', 'stageC', 'templateOne', 'templateTwo');
    }

    public function test_initial_allocation_and_replacement_before_stage_activity(): void
    {
        $data = $this->seedData();
        $user = $this->createUserWithPermissions(['project.view', 'project.view_all_projects', 'project.edit']);
        $project = $data['project'];

        // Settings tab allows selection before stage activity
        $this->actingAs($user)
            ->getJson(route('projects.tabs.show', ['project' => $project, 'tab' => 'settings']))
            ->assertOk()
            ->assertSee('Save Changes')
            ->assertDontSee('Stage template cannot be changed because stage work has already started');

        // Initial allocation for project without template & without stage activity
        $this->actingAs($user)
            ->putJson(route('projects.settings.stage_template.update', $project), [
                'stage_template_id' => $data['templateOne']->id,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('stage_template_id', $data['templateOne']->id)
            ->assertJsonPath('stage_template_name', 'Template One');

        $project->refresh();
        $this->assertNull($project->project_stage_id);
        $this->assertSame(0, $project->stageHistories()->count());
        $this->assertSame(['Planning', 'Development'], $project->stageRoadmaps()->pluck('stage_name')->all());

        // Same-template submission does not regenerate existing snapshot
        $originalRoadmapIds = $project->stageRoadmaps()->pluck('id')->all();
        $project->stageRoadmaps()->first()->update(['stage_name' => 'Snapshot Planning']);

        $this->actingAs($user)
            ->putJson(route('projects.settings.stage_template.update', $project), [
                'stage_template_id' => $data['templateOne']->id,
            ])
            ->assertOk();

        $this->assertSame($originalRoadmapIds, $project->stageRoadmaps()->pluck('id')->all());
        $this->assertSame('Snapshot Planning', $project->stageRoadmaps()->first()->stage_name);

        // Replace with a different template
        $this->actingAs($user)
            ->putJson(route('projects.settings.stage_template.update', $project), [
                'stage_template_id' => $data['templateTwo']->id,
            ])
            ->assertOk()
            ->assertJsonPath('stage_template_id', $data['templateTwo']->id)
            ->assertJsonPath('stage_template_name', 'Template Two');

        $project->refresh();
        $this->assertNull($project->project_stage_id);
        $this->assertSame(0, $project->stageHistories()->count());
        $this->assertSame(['Handover', 'Planning'], $project->stageRoadmaps()->pluck('stage_name')->all());
        $this->assertSame([1, 2], $project->stageRoadmaps()->pluck('sort_order')->all());
    }

    public function test_template_replacement_is_blocked_after_stage_activity_and_requires_permission(): void
    {
        $data = $this->seedData();
        $project = $data['project'];
        app(ProjectStageRoadmapService::class)->allocateTemplate($project, $data['templateOne']->id);

        // Permission check
        $viewOnlyUser = $this->createUserWithPermissions(['project.view', 'project.view_all_projects']);
        $this->actingAs($viewOnlyUser)
            ->putJson(route('projects.settings.stage_template.update', $project), [
                'stage_template_id' => $data['templateTwo']->id,
            ])
            ->assertForbidden();

        $user = $this->createUserWithPermissions(['project.view', 'project.view_all_projects', 'project.edit']);

        // Case 1: project_stage_id is set
        $project->update(['project_stage_id' => $data['stageA']->id]);

        $this->actingAs($user)
            ->getJson(route('projects.tabs.show', ['project' => $project, 'tab' => 'settings']))
            ->assertOk()
            ->assertSee('Stage template cannot be changed because stage work has already started')
            ->assertDontSee('id="save-stage-template-btn"', false);

        $this->actingAs($user)
            ->putJson(route('projects.settings.stage_template.update', $project), [
                'stage_template_id' => $data['templateTwo']->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['stage_template_id']);

        // Case 2: project_stage_id is null, but stage_histories record exists
        $project->update(['project_stage_id' => null]);
        ProjectStageHistory::create([
            'project_id' => $project->id,
            'from_stage_id' => $data['stageA']->id,
            'stage_id' => null,
            'added_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->putJson(route('projects.settings.stage_template.update', $project), [
                'stage_template_id' => $data['templateTwo']->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['stage_template_id']);
    }

    public function test_template_replacement_rolls_back_on_snapshot_failure(): void
    {
        $data = $this->seedData();
        $project = $data['project'];
        $user = $this->createUserWithPermissions(['project.view', 'project.view_all_projects', 'project.edit']);

        app(ProjectStageRoadmapService::class)->allocateTemplate($project, $data['templateOne']->id);
        $originalRoadmapIds = $project->stageRoadmaps()->pluck('id')->all();

        ProjectStageRoadmap::creating(function () {
            throw new \RuntimeException('Simulated snapshot insert failure');
        });

        try {
            $this->actingAs($user)
                ->putJson(route('projects.settings.stage_template.update', $project), [
                    'stage_template_id' => $data['templateTwo']->id,
                ])
                ->assertStatus(500);
        } finally {
            ProjectStageRoadmap::flushEventListeners();
        }

        $project->refresh();
        $this->assertSame($data['templateOne']->id, $project->stage_template_id);
        $this->assertSame('Template One', $project->stage_template_name);
        $this->assertSame($originalRoadmapIds, $project->stageRoadmaps()->pluck('id')->all());
    }
}
