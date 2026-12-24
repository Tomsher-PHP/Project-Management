<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStatus;
use App\Models\ProjectTimeline;
use App\Models\StageTemplate;
use App\Models\User;
use App\Services\ProjectStageRoadmapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OverviewStageRoadmapUiTest extends TestCase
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

    private function seedOverviewProject(): array
    {
        $inProgressStatus = ProjectStatus::create([
            'name' => 'In Progress',
            'code' => ProjectStatus::generateUniqueCode(),
            'color' => '#3B82F6',
            'type' => ProjectStatus::TYPE_IN_PROGRESS,
            'sort_order' => 1,
            'is_default' => true,
            'is_completed' => false,
            'is_active' => true,
        ]);

        $completedStatus = ProjectStatus::create([
            'name' => 'Completed',
            'code' => ProjectStatus::generateUniqueCode(),
            'color' => '#22C55E',
            'type' => ProjectStatus::TYPE_COMPLETED,
            'sort_order' => 2,
            'is_default' => false,
            'is_completed' => true,
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'customer_code' => 'CUST400',
            'name' => 'Overview Customer',
            'email' => 'overview@example.com',
            'is_active' => true,
        ]);

        $s1 = ProjectStage::create(['name' => 'Planning', 'code' => ProjectStage::generateUniqueCode(), 'color' => '#111111', 'sort_order' => 1, 'is_active' => true]);
        $s2 = ProjectStage::create(['name' => 'Design', 'code' => ProjectStage::generateUniqueCode(), 'color' => '#222222', 'sort_order' => 2, 'is_active' => true]);
        $s3 = ProjectStage::create(['name' => 'Development', 'code' => ProjectStage::generateUniqueCode(), 'color' => '#333333', 'sort_order' => 3, 'is_active' => true]);
        $s4 = ProjectStage::create(['name' => 'Handover', 'code' => ProjectStage::generateUniqueCode(), 'color' => '#444444', 'sort_order' => 4, 'is_active' => true]);

        $template = StageTemplate::create([
            'name' => 'Standard Delivery',
            'is_default' => true,
            'is_active' => true,
        ]);
        $template->items()->create(['project_stage_id' => $s1->id, 'sort_order' => 1]);
        $template->items()->create(['project_stage_id' => $s2->id, 'sort_order' => 2]);
        $template->items()->create(['project_stage_id' => $s3->id, 'sort_order' => 3]);
        $template->items()->create(['project_stage_id' => $s4->id, 'sort_order' => 4]);

        $altTemplate = StageTemplate::create([
            'name' => 'Compact Delivery',
            'is_default' => false,
            'is_active' => true,
        ]);
        $altTemplate->items()->create(['project_stage_id' => $s1->id, 'sort_order' => 1]);
        $altTemplate->items()->create(['project_stage_id' => $s4->id, 'sort_order' => 2]);

        $project = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Overview Roadmap Project',
            'customer_id' => $customer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $inProgressStatus->id,
            'project_stage_id' => null,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-30',
        ]);

        ProjectTimeline::create([
            'project_id' => $project->id,
            'name' => 'Original Timeline',
            'type' => 'original',
            'status' => ProjectTimeline::STATUS_ACTIVE,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-30',
            'estimated_time_seconds' => 3600,
            'sort_order' => 1,
        ]);

        app(ProjectStageRoadmapService::class)->allocateTemplate($project, $template->id);

        return compact('project', 'customer', 'inProgressStatus', 'completedStatus', 's1', 's2', 's3', 's4', 'template', 'altTemplate');
    }

    public function test_overview_renders_roadmap_above_time_progress_and_enforces_click_permissions(): void
    {
        $d = $this->seedOverviewProject();
        $project = $d['project'];

        // View-only user sees read-only roadmap (no clickable stage buttons)
        $viewOnlyUser = $this->createUserWithPermissions(['project.view', 'project.view_all_projects']);
        $viewResponse = $this->actingAs($viewOnlyUser)
            ->getJson(route('projects.tabs.show', ['project' => $project, 'tab' => 'overview']));

        $viewResponse->assertOk();
        $html = $viewResponse->json('html');
        $this->assertStringContainsString('Project Roadmap', $html);
        $this->assertStringContainsString('Standard Delivery', $html);
        $this->assertStringContainsString('Project Time Progress', $html);
        $this->assertLessThan(strpos($html, 'Project Time Progress'), strpos($html, 'data-project-overview-roadmap'));
        $this->assertStringNotContainsString('data-project-change-option', $html);

        // Authorised user sees clickable stage buttons
        $editUser = $this->createUserWithPermissions(['project.view', 'project.view_all_projects', 'project.edit']);
        $editResponse = $this->actingAs($editUser)
            ->getJson(route('projects.tabs.show', ['project' => $project, 'tab' => 'overview']));

        $editResponse->assertOk();
        $editHtml = $editResponse->json('html');
        $this->assertStringContainsString('data-project-change-option', $editHtml);
        $this->assertStringContainsString('data-project-roadmap-toggle', $editHtml);
        $this->assertStringContainsString('data-project-roadmap-scroll', $editHtml);
    }

    public function test_ajax_stage_and_status_updates_refresh_overview_roadmap_and_reflect_statuses(): void
    {
        $d = $this->seedOverviewProject();
        $project = $d['project'];
        $user = $this->createUserWithPermissions(['project.view', 'project.view_all_projects', 'project.edit', 'project.status_change']);
        $today = now(config('constants.timezone'))->toDateString();

        // Template replacement updates overview roadmap
        $this->actingAs($user)
            ->putJson(route('projects.settings.stage_template.update', $project), [
                'stage_template_id' => $d['altTemplate']->id,
            ])
            ->assertOk();

        $this->actingAs($user)
            ->getJson(route('projects.tabs.show', ['project' => $project, 'tab' => 'overview']))
            ->assertOk()
            ->assertSee('Compact Delivery');

        // Re-allocate 4-stage template before starting
        $this->actingAs($user)
            ->putJson(route('projects.settings.stage_template.update', $project), [
                'stage_template_id' => $d['template']->id,
            ])
            ->assertOk();

        // Move to Planning (1) then skip Design (2) -> Development (3)
        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $d['s1']->id,
                'change_date' => $today,
            ])
            ->assertOk();

        $skipResponse = $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $d['s3']->id,
                'change_date' => $today,
                'remarks' => 'Skipping design',
            ])
            ->assertOk();

        $roadmapHtml = $skipResponse->json('overview_roadmap');
        $this->assertStringContainsString('data-stage-status="completed"', $roadmapHtml);
        $this->assertStringContainsString('data-stage-status="skipped"', $roadmapHtml);
        $this->assertStringContainsString('data-stage-status="current"', $roadmapHtml);
        $this->assertStringContainsString('data-stage-status="upcoming"', $roadmapHtml);

        // Move to final stage (Handover) and mark project Completed -> status update refreshes roadmap to 100%
        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $d['s4']->id,
                'change_date' => $today,
            ])
            ->assertOk();

        $statusResponse = $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStatus', $project), [
                'status_id' => $d['completedStatus']->id,
                'change_date' => $today,
            ])
            ->assertOk();

        $completedRoadmapHtml = $statusResponse->json('overview_roadmap');
        $this->assertStringContainsString('100%', $completedRoadmapHtml);
        $this->assertStringNotContainsString('data-stage-status="current"', $completedRoadmapHtml);
    }

    public function test_overview_hides_roadmap_for_projects_without_allocated_roadmap(): void
    {
        $d = $this->seedOverviewProject();
        $user = $this->createUserWithPermissions(['project.view', 'project.view_all_projects']);

        $legacyProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Legacy Project',
            'customer_id' => $d['customer']->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $d['inProgressStatus']->id,
            'project_stage_id' => $d['s1']->id,
        ]);

        $response = $this->actingAs($user)
            ->getJson(route('projects.tabs.show', ['project' => $legacyProject, 'tab' => 'overview']));

        $response->assertOk();
        $this->assertStringNotContainsString('data-project-overview-roadmap', $response->json('html'));
    }
}
