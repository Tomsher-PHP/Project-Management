<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\ProjectStage;
use App\Models\ProjectStageHistory;
use App\Models\ProjectStageRoadmap;
use App\Models\ProjectStatus;
use App\Models\ServiceGroup;
use App\Models\ServiceType;
use App\Models\StageTemplate;
use App\Models\User;
use App\Services\ProjectServices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CreateProjectWithStageTemplateTest extends TestCase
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

    private function seedBaseProjectDependencies(): array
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
            'customer_code' => 'CUST001',
            'name' => 'Acme Corp',
            'email' => 'acme@example.com',
            'is_active' => true,
        ]);

        $category = ProjectCategory::create([
            'name' => 'Web',
            'code' => ProjectCategory::generateUniqueCode(),
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $serviceGroup = ServiceGroup::create([
            'code' => 'development',
            'name' => 'Development',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $serviceType = ServiceType::create([
            'service_group_id' => $serviceGroup->id,
            'name' => 'Laravel App',
            'code' => ServiceType::generateUniqueCode(),
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $stageA = ProjectStage::create([
            'name' => 'Planning',
            'code' => ProjectStage::generateUniqueCode(),
            'color' => '#111111',
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
        ]);

        $stageB = ProjectStage::create([
            'name' => 'Development',
            'code' => ProjectStage::generateUniqueCode(),
            'color' => '#222222',
            'sort_order' => 2,
            'is_default' => false,
            'is_active' => true,
        ]);

        $defaultTemplate = StageTemplate::create([
            'name' => 'General Project',
            'is_default' => true,
            'is_active' => true,
        ]);
        $defaultTemplate->items()->create(['project_stage_id' => $stageA->id, 'sort_order' => 1]);

        $customTemplate = StageTemplate::create([
            'name' => 'Website Delivery',
            'is_default' => false,
            'is_active' => true,
        ]);
        $customTemplate->items()->create(['project_stage_id' => $stageB->id, 'sort_order' => 1]);
        $customTemplate->items()->create(['project_stage_id' => $stageA->id, 'sort_order' => 2]);

        return compact('status', 'customer', 'category', 'serviceType', 'stageA', 'stageB', 'defaultTemplate', 'customTemplate');
    }

    public function test_projects_index_renders_create_modal_with_categories_service_types_and_templates(): void
    {
        $deps = $this->seedBaseProjectDependencies();
        $user = $this->createUserWithPermissions(['project.view', 'project.view_all_projects', 'project.create']);

        $response = $this->actingAs($user)->get(route('projects.index'));

        $response->assertOk();
        $response->assertSee('create_project_category_ids', false);
        $response->assertSee('create_project_service_type_ids', false);
        $response->assertSee('create_project_stage_template_id', false);
        $response->assertSee('Stage Roadmap Preview');
        $response->assertSee($deps['defaultTemplate']->name);
        $response->assertSee($deps['customTemplate']->name);
    }

    public function test_store_project_saves_categories_service_types_roadmap_and_leaves_stage_null(): void
    {
        $deps = $this->seedBaseProjectDependencies();
        $user = $this->createUserWithPermissions(['project.view', 'project.view_all_projects', 'project.create', 'project.edit']);

        $response = $this->actingAs($user)->postJson(route('projects.store'), [
            'name' => 'New Portal Build',
            'customer_id' => $deps['customer']->id,
            'project_flow' => 'agile',
            'priority' => 'high',
            'project_category_ids' => [$deps['category']->id],
            'service_type_ids' => [$deps['serviceType']->id],
            'stage_template_id' => $deps['customTemplate']->id,
        ]);

        $response->assertOk()->assertJsonPath('status', true);

        $project = Project::where('name', 'New Portal Build')->firstOrFail();

        $this->assertNull($project->project_stage_id);
        $this->assertSame([$deps['category']->id], $project->project_category_ids);
        $this->assertSame([$deps['serviceType']->id], $project->serviceTypes()->pluck('service_types.id')->all());
        $this->assertSame($deps['customTemplate']->id, $project->stage_template_id);
        $this->assertSame('Website Delivery', $project->stage_template_name);
        $this->assertSame(0, ProjectStageHistory::where('project_id', $project->id)->count());

        $roadmap = $project->stageRoadmaps()->get();
        $this->assertCount(2, $roadmap);
        $this->assertSame(['Development', 'Planning'], $roadmap->pluck('stage_name')->all());
        $this->assertSame([1, 2], $roadmap->pluck('sort_order')->all());

        // Verify "Not Started" is displayed on projects list and project detail header
        $this->actingAs($user)
            ->get(route('projects.index'))
            ->assertOk()
            ->assertSee('Not Started');

        $this->actingAs($user)
            ->get(route('projects.edit', $project))
            ->assertOk()
            ->assertSee('Not Started');
    }

    public function test_store_project_rejects_missing_inactive_or_empty_stage_template_and_enforces_permission(): void
    {
        $deps = $this->seedBaseProjectDependencies();

        $viewOnlyUser = $this->createUserWithPermissions(['project.view']);
        $this->actingAs($viewOnlyUser)->postJson(route('projects.store'), [
            'name' => 'Forbidden Project',
            'customer_id' => $deps['customer']->id,
            'project_flow' => 'agile',
            'priority' => 'medium',
            'stage_template_id' => $deps['defaultTemplate']->id,
        ])->assertForbidden();

        $user = $this->createUserWithPermissions(['project.create']);

        // Missing template
        $this->actingAs($user)->postJson(route('projects.store'), [
            'name' => 'Missing Template Project',
            'customer_id' => $deps['customer']->id,
            'project_flow' => 'agile',
            'priority' => 'medium',
        ])->assertStatus(422)->assertJsonValidationErrors(['stage_template_id']);

        // Inactive template
        $inactiveTemplate = StageTemplate::create([
            'name' => 'Inactive Template',
            'is_active' => false,
            'is_default' => false,
        ]);
        $inactiveTemplate->items()->create(['project_stage_id' => $deps['stageA']->id, 'sort_order' => 1]);

        $this->actingAs($user)->postJson(route('projects.store'), [
            'name' => 'Inactive Template Project',
            'customer_id' => $deps['customer']->id,
            'project_flow' => 'agile',
            'priority' => 'medium',
            'stage_template_id' => $inactiveTemplate->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['stage_template_id']);

        // Empty template
        $emptyTemplate = StageTemplate::create([
            'name' => 'Empty Template',
            'is_active' => true,
            'is_default' => false,
        ]);

        $this->actingAs($user)->postJson(route('projects.store'), [
            'name' => 'Empty Template Project',
            'customer_id' => $deps['customer']->id,
            'project_flow' => 'agile',
            'priority' => 'medium',
            'stage_template_id' => $emptyTemplate->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['stage_template_id']);
    }

    public function test_store_project_rolls_back_entire_creation_if_roadmap_allocation_fails(): void
    {
        $deps = $this->seedBaseProjectDependencies();
        $user = $this->createUserWithPermissions(['project.create']);

        ProjectStageRoadmap::creating(function () {
            throw new \RuntimeException('Simulated roadmap failure');
        });

        try {
            $this->actingAs($user)->postJson(route('projects.store'), [
                'name' => 'Rollback Project',
                'customer_id' => $deps['customer']->id,
                'project_flow' => 'agile',
                'priority' => 'medium',
                'project_category_ids' => [$deps['category']->id],
                'service_type_ids' => [$deps['serviceType']->id],
                'stage_template_id' => $deps['defaultTemplate']->id,
            ])->assertStatus(500);
        } finally {
            ProjectStageRoadmap::flushEventListeners();
        }

        $this->assertDatabaseMissing('projects', ['name' => 'Rollback Project']);
        $this->assertSame(0, ProjectStageRoadmap::count());
    }

    public function test_non_modal_project_creation_preserves_default_stage_and_initial_history(): void
    {
        $deps = $this->seedBaseProjectDependencies();
        $user = $this->createUserWithPermissions(['project.create']);

        $project = app(ProjectServices::class)->create([
            'name' => 'Legacy Import Project',
            'customer_id' => $deps['customer']->id,
            'project_flow' => 'linear',
            'priority' => 'low',
        ], $user);

        $this->assertSame($deps['stageA']->id, $project->project_stage_id);
        $this->assertNull($project->stage_template_id);
        $this->assertSame(1, $project->stageHistories()->count());
        $this->assertSame(0, $project->stageRoadmaps()->count());
    }
}
