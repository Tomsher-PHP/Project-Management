<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProjectPublicVisibilitySettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_projects_table_has_is_public_column_after_default_billable(): void
    {
        $columns = Schema::getColumnListing('projects');

        $defaultBillableIndex = array_search('default_billable', $columns, true);
        $isPublicIndex = array_search('is_public', $columns, true);

        $this->assertNotFalse($defaultBillableIndex);
        $this->assertNotFalse($isPublicIndex);
        $this->assertSame($defaultBillableIndex + 1, $isPublicIndex);
    }

    public function test_project_settings_tab_renders_and_updates_is_public_toggle(): void
    {
        Permission::findOrCreate('project.view', 'web');
        Permission::findOrCreate('project.edit', 'web');
        Permission::findOrCreate('project.view_all_projects', 'web');

        $user = User::factory()->create([
            'is_active' => true,
            'delete_status' => false,
        ]);
        $user->givePermissionTo(['project.view', 'project.edit', 'project.view_all_projects']);

        $status = ProjectStatus::query()->create([
            'name' => 'In Progress',
            'code' => ProjectStatus::generateUniqueCode(),
            'color' => '#3b82f6',
            'type' => ProjectStatus::TYPE_IN_PROGRESS,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $project = Project::factory()->create([
            'status_id' => $status->id,
            'is_active' => true,
            'is_system' => false,
            'added_by' => $user->id,
        ]);

        $this->assertFalse((bool) $project->is_public);

        $tabResponse = $this->actingAs($user)
            ->getJson(route('projects.tabs.show', ['project' => $project, 'tab' => 'settings']));

        $tabResponse->assertOk();
        $html = $tabResponse->json('html');
        $this->assertStringContainsString('Public Visibility', $html);
        $this->assertStringContainsString('name="is_public"', $html);
        $this->assertStringContainsString('id="project_is_public_input"', $html);

        $enableResponse = $this->actingAs($user)
            ->putJson(route('projects.settings.notifications.update', $project), [
                'notifications' => [],
                'is_public' => '1',
            ]);

        $enableResponse->assertOk()
            ->assertJson([
                'success' => true,
                'is_public' => true,
            ]);

        $this->assertTrue((bool) $project->fresh()->is_public);

        $disableResponse = $this->actingAs($user)
            ->putJson(route('projects.settings.notifications.update', $project), [
                'notifications' => [],
                'is_public' => '0',
            ]);

        $disableResponse->assertOk()
            ->assertJson([
                'success' => true,
                'is_public' => false,
            ]);

        $this->assertFalse((bool) $project->fresh()->is_public);
    }
}
