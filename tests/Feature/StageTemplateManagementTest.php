<?php

namespace Tests\Feature;

use App\Models\ProjectStage;
use App\Models\StageTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class StageTemplateManagementTest extends TestCase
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

    private function createStage(string $name, int $sortOrder, bool $isActive = true): ProjectStage
    {
        return ProjectStage::create([
            'name' => $name,
            'code' => ProjectStage::generateUniqueCode(),
            'color' => '#22C55E',
            'sort_order' => $sortOrder,
            'is_default' => false,
            'is_system' => false,
            'is_active' => $isActive,
        ]);
    }

    public function test_stages_index_displays_project_stages_and_stage_templates_sections(): void
    {
        $user = $this->createUserWithPermissions(['project_settings.view']);
        $stage = $this->createStage('Discovery', 1);

        $template = StageTemplate::create([
            'name' => 'Web Delivery',
            'description' => 'Standard web roadmap',
            'is_default' => true,
            'is_active' => true,
        ]);
        $template->items()->create([
            'project_stage_id' => $stage->id,
            'sort_order' => 1,
        ]);

        $response = $this->actingAs($user)->get(route('settings.project-stages.index'));

        $response->assertOk();
        $response->assertSee('Project Stages');
        $response->assertSee('Stage Templates');
        $response->assertSee('Web Delivery');
        $response->assertSee('Discovery');
        $response->assertSee('data-stage-library-list', false);
        $response->assertSee('Order: 1');
        $response->assertDontSee('Save Template');

        $editUser = $this->createUserWithPermissions(['project_settings.view', 'project_settings.edit']);
        $this->actingAs($editUser)
            ->get(route('settings.project-stages.index'))
            ->assertOk()
            ->assertSee('Save Template');
    }

    public function test_template_endpoints_enforce_project_settings_permissions(): void
    {
        $viewOnlyUser = $this->createUserWithPermissions(['project_settings.view']);
        $stage = $this->createStage('Planning', 1);

        $template = StageTemplate::create([
            'name' => 'Existing Template',
            'is_default' => false,
            'is_active' => true,
        ]);
        $template->items()->create([
            'project_stage_id' => $stage->id,
            'sort_order' => 1,
        ]);

        $this->actingAs($viewOnlyUser)
            ->postJson(route('settings.project_stages.templates.store'), [
                'name' => 'Blocked Create',
                'stage_ids' => [$stage->id],
            ])
            ->assertForbidden();

        $this->actingAs($viewOnlyUser)
            ->putJson(route('settings.project_stages.templates.update', $template), [
                'name' => 'Blocked Update',
            ])
            ->assertForbidden();

        $this->actingAs($viewOnlyUser)
            ->patchJson(route('settings.project_stages.templates.toggleStatus', $template))
            ->assertForbidden();

        $this->actingAs($viewOnlyUser)
            ->putJson(route('settings.project_stages.templates.syncItems', $template), [
                'stage_ids' => [$stage->id],
            ])
            ->assertForbidden();

        $this->actingAs($viewOnlyUser)
            ->deleteJson(route('settings.project_stages.templates.destroy', $template))
            ->assertForbidden();
    }

    public function test_create_template_requires_at_least_one_active_non_duplicate_stage(): void
    {
        $user = $this->createUserWithPermissions(['project_settings.create']);
        $activeStage = $this->createStage('Design', 1, true);
        $inactiveStage = $this->createStage('Archived', 2, false);

        // Empty stage_ids
        $this->actingAs($user)
            ->postJson(route('settings.project_stages.templates.store'), [
                'name' => 'Empty Template',
                'stage_ids' => [],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['stage_ids']);

        // Duplicate stage_ids
        $this->actingAs($user)
            ->postJson(route('settings.project_stages.templates.store'), [
                'name' => 'Duplicate Template',
                'stage_ids' => [$activeStage->id, $activeStage->id],
            ])
            ->assertStatus(422);

        // Inactive master stage
        $this->actingAs($user)
            ->postJson(route('settings.project_stages.templates.store'), [
                'name' => 'Inactive Stage Template',
                'stage_ids' => [$inactiveStage->id],
            ])
            ->assertStatus(422);

        // Valid creation
        $response = $this->actingAs($user)
            ->postJson(route('settings.project_stages.templates.store'), [
                'name' => 'Valid Template',
                'description' => 'Created in test',
                'is_active' => true,
                'is_default' => true,
                'stage_ids' => [$activeStage->id],
            ]);

        $response->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.name', 'Valid Template')
            ->assertJsonPath('data.is_default', true)
            ->assertJsonCount(1, 'data.items');
    }

    public function test_only_one_active_default_template_is_allowed_and_inactive_cannot_be_default(): void
    {
        $user = $this->createUserWithPermissions(['project_settings.create', 'project_settings.edit']);
        $stage = $this->createStage('Development', 1);

        $first = StageTemplate::create([
            'name' => 'First Default',
            'is_active' => true,
            'is_default' => true,
        ]);
        $first->items()->create(['project_stage_id' => $stage->id, 'sort_order' => 1]);

        // Creating a second active default clears the first
        $this->actingAs($user)
            ->postJson(route('settings.project_stages.templates.store'), [
                'name' => 'Second Default',
                'is_active' => true,
                'is_default' => true,
                'stage_ids' => [$stage->id],
            ])
            ->assertCreated();

        $this->assertFalse($first->fresh()->is_default);

        // Inactive template cannot be set as default
        $this->actingAs($user)
            ->putJson(route('settings.project_stages.templates.update', $first), [
                'name' => 'First Default',
                'is_active' => false,
                'is_default' => true,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['is_default']);

        // Toggling default template inactive clears is_default
        $second = StageTemplate::where('name', 'Second Default')->firstOrFail();
        $this->actingAs($user)
            ->patchJson(route('settings.project_stages.templates.toggleStatus', $second))
            ->assertOk()
            ->assertJsonPath('is_active', false)
            ->assertJsonPath('is_default', false);
    }

    public function test_sync_template_items_updates_order_without_affecting_master_sort_order_or_deleting_master_stages(): void
    {
        $user = $this->createUserWithPermissions(['project_settings.edit', 'project_settings.delete']);
        $stageA = $this->createStage('Planning', 10, true);
        $stageB = $this->createStage('Development', 20, true);
        $stageC = $this->createStage('Testing', 30, true);
        $inactiveStage = $this->createStage('Legacy', 40, false);

        $template = StageTemplate::create([
            'name' => 'Reorderable Template',
            'is_active' => true,
            'is_default' => false,
        ]);
        $template->items()->create(['project_stage_id' => $stageA->id, 'sort_order' => 1]);
        $template->items()->create(['project_stage_id' => $stageB->id, 'sort_order' => 2]);

        // Reorder B before A and add C
        $response = $this->actingAs($user)
            ->putJson(route('settings.project_stages.templates.syncItems', $template), [
                'stage_ids' => [$stageC->id, $stageB->id, $stageA->id],
            ]);

        $response->assertOk()
            ->assertJsonPath('data.items.0.project_stage_id', $stageC->id)
            ->assertJsonPath('data.items.1.project_stage_id', $stageB->id)
            ->assertJsonPath('data.items.2.project_stage_id', $stageA->id);

        // Master sort_order must remain unchanged
        $this->assertSame(10, $stageA->fresh()->sort_order);
        $this->assertSame(20, $stageB->fresh()->sort_order);
        $this->assertSame(30, $stageC->fresh()->sort_order);

        // Cannot newly add an inactive stage
        $this->actingAs($user)
            ->putJson(route('settings.project_stages.templates.syncItems', $template), [
                'stage_ids' => [$stageC->id, $inactiveStage->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['stage_ids']);

        // Removing stageA from template does not delete master stageA
        $this->actingAs($user)
            ->putJson(route('settings.project_stages.templates.syncItems', $template), [
                'stage_ids' => [$stageC->id, $stageB->id],
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data.items');

        $this->assertNotNull(ProjectStage::find($stageA->id));

        // Deleting template does not delete master stages
        $this->actingAs($user)
            ->deleteJson(route('settings.project_stages.templates.destroy', $template))
            ->assertOk();

        $this->assertSoftDeleted('stage_templates', ['id' => $template->id]);
        $this->assertNotNull(ProjectStage::find($stageB->id));
        $this->assertNotNull(ProjectStage::find($stageC->id));
    }
}
