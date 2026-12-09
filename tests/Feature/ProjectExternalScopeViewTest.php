<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProjectExternalScopeViewTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'project.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'project.view_all_projects', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'project.external_scope', 'guard_name' => 'web']);

        $status = ProjectStatus::firstOrCreate(['is_default' => 1], [
            'name' => 'Default Planned',
            'code' => '100001',
            'type' => 'open',
            'sort_order' => 1,
            'is_completed' => 0,
            'is_system' => 1,
            'is_active' => 1,
        ]);

        $stage = ProjectStage::firstOrCreate(['is_default' => 1], [
            'name' => 'Default Planning',
            'code' => '200001',
            'color' => '#000000',
            'sort_order' => 1,
            'is_system' => 1,
            'is_active' => 1,
        ]);

        $customer = Customer::create([
            'customer_code' => 'CUS00888',
            'name' => 'Scope View Customer',
            'is_active' => true,
        ]);

        $this->project = Project::create([
            'project_code' => 'PRJ00888',
            'name' => 'Scope View Project',
            'customer_id' => $customer->id,
            'status_id' => $status->id,
            'project_stage_id' => $stage->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);
    }

    protected function createExternalScopeAttachment(): Attachment
    {
        return Attachment::create([
            'link_id' => $this->project->id,
            'link_type' => Project::class,
            'category' => Project::CAT_EXTERNAL_SCOPEFILES,
            'file_name' => 'crm_scope_1234.pdf',
            'file_path' => 'project_files/PRJ00888/crm_scope_1234.pdf',
            'file_type' => 'application/pdf',
            'original_name' => 'crm-scope.pdf',
            'source_url' => 'https://crm.example.com/uploads/crm-scope.pdf',
            'source_url_hash' => hash('sha256', 'https://crm.example.com/uploads/crm-scope.pdf'),
            'file_size' => 2048,
            'disk' => 'public',
            'visibility' => 'public',
        ]);
    }

    public function test_permitted_user_sees_external_scope_files_when_present(): void
    {
        $this->createExternalScopeAttachment();

        $user = User::factory()->create();
        $user->givePermissionTo(['project.view', 'project.view_all_projects', 'project.external_scope']);

        $response = $this->actingAs($user)
            ->getJson(route('projects.tabs.show', ['project' => $this->project->id, 'tab' => 'scope']));

        $response->assertStatus(200);
        $html = $response->json('html');
        $this->assertStringContainsString('External Scope Files', $html);
        $this->assertStringContainsString('crm-scope.pdf', $html);
        $this->assertStringNotContainsString('delete-file', $html);
    }

    public function test_permitted_user_does_not_see_external_scope_section_when_no_files_exist(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['project.view', 'project.view_all_projects', 'project.external_scope']);

        $response = $this->actingAs($user)
            ->getJson(route('projects.tabs.show', ['project' => $this->project->id, 'tab' => 'scope']));

        $response->assertStatus(200);
        $html = $response->json('html');
        $this->assertStringNotContainsString('External Scope Files', $html);
        $this->assertStringNotContainsString('external-scope-files-section', $html);
    }

    public function test_user_without_permission_does_not_see_external_scope_files(): void
    {
        $this->createExternalScopeAttachment();

        $user = User::factory()->create();
        $user->givePermissionTo(['project.view', 'project.view_all_projects']);

        $response = $this->actingAs($user)
            ->getJson(route('projects.tabs.show', ['project' => $this->project->id, 'tab' => 'scope']));

        $response->assertStatus(200);
        $html = $response->json('html');
        $this->assertStringNotContainsString('External Scope Files', $html);
        $this->assertStringNotContainsString('crm-scope.pdf', $html);
    }

    public function test_task_detail_scope_tab_never_shows_external_scope_files(): void
    {
        $this->createExternalScopeAttachment();

        $user = User::factory()->create();
        $user->givePermissionTo(['project.view', 'project.view_all_projects', 'project.external_scope']);

        $this->actingAs($user);
        view()->share('globalTimezone', 'UTC');
        view()->share('globalDateFormat', 'Y-m-d');
        view()->share('globalTimeFormat', 'H:i');

        $html = view('tasks.partials.tabs.scope', [
            'project' => $this->project->load('scopeFiles.addedBy'),
        ])->render();

        $this->assertStringNotContainsString('External Scope Files', $html);
        $this->assertStringNotContainsString('crm-scope.pdf', $html);
    }
}
