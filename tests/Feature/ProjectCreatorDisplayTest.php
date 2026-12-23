<?php

namespace Tests\Feature;

use App\Http\Controllers\ProjectController;
use App\Models\ApiClient;
use App\Models\DataSyncEntityMapping;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectCreatorDisplayTest extends TestCase
{
    use DatabaseTransactions;

    protected function makeProject(?int $addedBy): Project
    {
        $status = ProjectStatus::first() ?? ProjectStatus::create([
            'name' => 'Open',
            'code' => '100001',
            'type' => ProjectStatus::TYPE_OPEN,
            'is_default' => true,
            'is_active' => true,
        ]);

        if ($addedBy === null) {
            Auth::logout();
        }

        return Project::create([
            'project_code' => 'PRJ' . str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT),
            'name' => 'Test Project ' . uniqid(),
            'project_flow' => 'agile',
            'priority' => 'medium',
            'status_id' => $status->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'added_by' => $addedBy,
        ]);
    }

    protected function resolveHeaderData(Project $project): array
    {
        $controller = app(ProjectController::class);
        $method = new \ReflectionMethod($controller, 'getProjectHeaderData');
        $method->setAccessible(true);

        return $method->invoke($controller, $project);
    }

    public function test_internal_project_displays_user_name_and_skips_mapping_query(): void
    {
        $user = User::factory()->create(['name' => 'Internal Admin']);
        $project = $this->makeProject($user->id);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $headerData = $this->resolveHeaderData($project);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame('Internal Admin', $headerData['projectCreatorName']);

        $mappingQueries = array_filter($queries, fn ($q) => str_contains($q['query'], 'data_sync_entity_mappings'));
        $this->assertCount(0, $mappingQueries);

        $html = $this->renderHeader($project, $headerData);
        $this->assertStringContainsString('Internal Admin', $html);
    }

    public function test_external_project_displays_api_client_name(): void
    {
        $apiClient = ApiClient::create([
            'name' => 'External App A',
            'key_id' => 'key_' . uniqid(),
            'secret_hash' => hash('sha256', 'secret'),
            'scopes' => [ApiClient::SCOPE_PROJECTS_WRITE],
            'is_active' => true,
        ]);

        $project = $this->makeProject(null);

        DataSyncEntityMapping::create([
            'api_client_id' => $apiClient->id,
            'entity_type' => DataSyncEntityMapping::ENTITY_TYPE_PROJECT,
            'external_code' => 'EXT-100',
            'local_id' => $project->id,
        ]);

        $headerData = $this->resolveHeaderData($project);

        $this->assertSame('External App A', $headerData['projectCreatorName']);

        $html = $this->renderHeader($project, $headerData);
        $this->assertStringContainsString('External App A', $html);
    }

    public function test_project_without_added_by_or_mapping_retains_fallback(): void
    {
        $project = $this->makeProject(null);

        $headerData = $this->resolveHeaderData($project);

        $this->assertNull($headerData['projectCreatorName']);

        $html = $this->renderHeader($project, $headerData);
        $this->assertStringContainsString('--', $html);
    }

    public function test_unrelated_entity_type_mapping_is_not_matched(): void
    {
        $apiClient = ApiClient::create([
            'name' => 'Customer Sync App',
            'key_id' => 'key_' . uniqid(),
            'secret_hash' => hash('sha256', 'secret'),
            'scopes' => [ApiClient::SCOPE_PROJECTS_WRITE],
            'is_active' => true,
        ]);

        $project = $this->makeProject(null);

        DataSyncEntityMapping::create([
            'api_client_id' => $apiClient->id,
            'entity_type' => DataSyncEntityMapping::ENTITY_TYPE_CUSTOMER,
            'external_code' => 'CUS-100',
            'local_id' => $project->id,
        ]);

        $headerData = $this->resolveHeaderData($project);

        $this->assertNull($headerData['projectCreatorName']);

        $html = $this->renderHeader($project, $headerData);
        $this->assertStringNotContainsString('Customer Sync App', $html);
    }

    public function test_header_blade_executes_no_mapping_or_user_queries(): void
    {
        $apiClient = ApiClient::create([
            'name' => 'External App B',
            'key_id' => 'key_' . uniqid(),
            'secret_hash' => hash('sha256', 'secret'),
            'scopes' => [ApiClient::SCOPE_PROJECTS_WRITE],
            'is_active' => true,
        ]);

        $project = $this->makeProject(null);

        $user = User::factory()->create();
        $this->actingAs($user);

        DataSyncEntityMapping::create([
            'api_client_id' => $apiClient->id,
            'entity_type' => DataSyncEntityMapping::ENTITY_TYPE_PROJECT,
            'external_code' => 'EXT-200',
            'local_id' => $project->id,
        ]);

        $headerData = $this->resolveHeaderData($project);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $html = $this->renderHeader($project, $headerData);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertStringContainsString('External App B', $html);

        $mappingQueries = array_filter($queries, fn ($q) => str_contains($q['query'], 'data_sync_entity_mappings') || str_contains($q['query'], 'api_clients'));
        $this->assertCount(0, $mappingQueries);
    }

    protected function renderHeader(Project $project, array $headerData): string
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return view('projects.partials.header', array_merge([
            'project' => $project,
        ], $headerData))->render();
    }
}
