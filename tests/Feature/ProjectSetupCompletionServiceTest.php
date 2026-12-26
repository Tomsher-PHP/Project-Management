<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\ProjectMilestone;
use App\Models\ProjectSprint;
use App\Models\ProjectStatus;
use App\Models\ServiceGroup;
use App\Models\ServiceType;
use App\Models\StageTemplate;
use App\Models\User;
use App\Services\ProjectSetupCompletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProjectSetupCompletionServiceTest extends TestCase
{
    use RefreshDatabase;

    private ProjectSetupCompletionService $service;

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

        $this->service = app(ProjectSetupCompletionService::class);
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

    private function seedDependencies(): array
    {
        $user = $this->createUserWithPermissions([
            'project.view',
            'project.view_all_projects',
            'project.edit',
        ]);

        $status = ProjectStatus::create([
            'name' => 'Open',
            'code' => ProjectStatus::generateUniqueCode(),
            'color' => '#3B82F6',
            'type' => 'open',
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
            'name' => 'Web App',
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
            'name' => 'Laravel Development',
            'code' => ServiceType::generateUniqueCode(),
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $stageTemplate = StageTemplate::create([
            'name' => 'Default Template',
            'description' => 'Standard workflow',
            'is_active' => true,
        ]);

        return compact('user', 'status', 'customer', 'category', 'serviceType', 'stageTemplate');
    }

    private function createFullyConfiguredProject(array $deps, string $flow = 'agile'): Project
    {
        $project = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Configured Project',
            'customer_id' => $deps['customer']->id,
            'project_flow' => $flow,
            'priority' => 'high',
            'status_id' => $deps['status']->id,
            'stage_template_id' => $deps['stageTemplate']->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-02-01',
            'customer_end_date' => '2026-02-15',
            'estimated_time_seconds' => 36000,
            'customer_estimate_seconds' => 43200,
            'project_category_ids' => [$deps['category']->id],
            'sales_person_id' => $deps['user']->id,
            'added_by' => $deps['user']->id,
            'is_active' => true,
        ]);

        $project->serviceTypes()->attach($deps['serviceType']->id);

        Attachment::create([
            'link_id' => $project->id,
            'link_type' => Project::class,
            'category' => Project::CAT_SCOPEFILES,
            'file_name' => 'scope.pdf',
            'file_path' => 'projects/scope.pdf',
            'file_type' => 'application/pdf',
            'original_name' => 'scope.pdf',
            'file_size' => 1024,
            'disk' => 'local',
            'visibility' => 'private',
            'is_active' => true,
        ]);

        if ($flow === 'agile') {
            $milestone = ProjectMilestone::create([
                'project_id' => $project->id,
                'name' => 'Milestone 1',
                'is_backlog' => false,
            ]);

            ProjectSprint::create([
                'project_id' => $project->id,
                'project_milestone_id' => $milestone->id,
                'name' => 'Sprint 1',
                'is_backlog' => false,
            ]);
        }

        return $project;
    }

    public function test_fully_configured_agile_project_returns_100_percent_with_16_parameters(): void
    {
        $deps = $this->seedDependencies();
        $project = $this->createFullyConfiguredProject($deps, 'agile');

        $result = $this->service->calculate($project);

        $this->assertSame(100, $result['percentage']);
        $this->assertSame(16, $result['completed_count']);
        $this->assertSame(16, $result['total_count']);
        $this->assertSame(0, $result['missing_count']);
        $this->assertTrue($result['is_complete']);
        $this->assertTrue($result['is_agile']);
        $this->assertCount(16, $result['parameters']);
        $this->assertCount(16, $result['completed_parameters']);
        $this->assertCount(0, $result['missing_parameters']);
    }

    public function test_fully_configured_non_agile_project_excludes_milestone_and_sprint_and_returns_100_percent(): void
    {
        $deps = $this->seedDependencies();
        $project = $this->createFullyConfiguredProject($deps, 'linear');

        $result = $this->service->calculate($project);

        $this->assertSame(100, $result['percentage']);
        $this->assertSame(14, $result['completed_count']);
        $this->assertSame(14, $result['total_count']);
        $this->assertSame(0, $result['missing_count']);
        $this->assertTrue($result['is_complete']);
        $this->assertFalse($result['is_agile']);
        $this->assertCount(14, $result['parameters']);

        $keys = array_column($result['parameters'], 'key');
        $this->assertNotContains('milestones', $keys);
        $this->assertNotContains('sprints', $keys);
    }

    public function test_incomplete_project_calculates_percentage_and_identifies_missing_parameters(): void
    {
        $deps = $this->seedDependencies();

        $project = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Incomplete Agile Project',
            'customer_id' => $deps['customer']->id,
            'project_flow' => 'agile',
            'priority' => 'medium',
            'status_id' => $deps['status']->id,
            'stage_template_id' => null,
            'start_date' => '2026-01-01',
            'end_date' => null,
            'customer_end_date' => null,
            'estimated_time_seconds' => 0,
            'customer_estimate_seconds' => 0,
            'project_category_ids' => [],
            'sales_person_id' => null,
            'added_by' => $deps['user']->id,
            'is_active' => true,
        ]);

        // External scope file should NOT satisfy Scope File parameter.
        Attachment::create([
            'link_id' => $project->id,
            'link_type' => Project::class,
            'category' => Project::CAT_EXTERNAL_SCOPEFILES,
            'file_name' => 'ext.pdf',
            'file_path' => 'projects/ext.pdf',
            'file_type' => 'application/pdf',
            'original_name' => 'ext.pdf',
            'file_size' => 512,
            'disk' => 'local',
            'visibility' => 'private',
            'is_active' => true,
        ]);

        // Completed: name, customer_id, project_flow, priority, start_date => 5 of 16 => 31%
        $result = $this->service->calculate($project);

        $this->assertSame(31, $result['percentage']);
        $this->assertSame(5, $result['completed_count']);
        $this->assertSame(16, $result['total_count']);
        $this->assertSame(11, $result['missing_count']);
        $this->assertFalse($result['is_complete']);

        $missingKeys = array_column($result['missing_parameters'], 'key');
        $this->assertContains('stage_template_id', $missingKeys);
        $this->assertContains('end_date', $missingKeys);
        $this->assertContains('customer_end_date', $missingKeys);
        $this->assertContains('estimated_time_seconds', $missingKeys);
        $this->assertContains('customer_estimate_seconds', $missingKeys);
        $this->assertContains('project_category_ids', $missingKeys);
        $this->assertContains('sales_person_id', $missingKeys);
        $this->assertContains('service_types', $missingKeys);
        $this->assertContains('scope_files', $missingKeys);
        $this->assertContains('milestones', $missingKeys);
        $this->assertContains('sprints', $missingKeys);
    }

    public function test_backlog_only_and_soft_deleted_sprints_do_not_satisfy_sprint_parameter(): void
    {
        $deps = $this->seedDependencies();
        $project = $this->createFullyConfiguredProject($deps, 'agile');

        // Replace non-backlog sprint with soft-deleted non-backlog sprint + active backlog sprint.
        $project->projectSprints()->delete();

        $milestone = $project->projectMilestones()->first();

        ProjectSprint::create([
            'project_id' => $project->id,
            'project_milestone_id' => $milestone->id,
            'name' => 'Backlog',
            'is_backlog' => true,
        ]);

        $result = $this->service->calculate($project);

        $this->assertSame(94, $result['percentage']);
        $this->assertSame(15, $result['completed_count']);
        $this->assertSame(16, $result['total_count']);
        $this->assertSame(1, $result['missing_count']);
        $this->assertFalse($result['is_complete']);
        $this->assertSame(['sprints'], array_column($result['missing_parameters'], 'key'));
    }

    public function test_bulk_calculation_avoids_n_plus_one_queries(): void
    {
        $deps = $this->seedDependencies();
        $agile = $this->createFullyConfiguredProject($deps, 'agile');
        $linear = $this->createFullyConfiguredProject($deps, 'linear');

        $projects = $this->service->applyCompletionCounts(
            Project::query()->whereIn('id', [$agile->id, $linear->id])
        )->get();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $results = $this->service->calculateForCollection($projects);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries);
        $this->assertSame(100, $results[$agile->id]['percentage']);
        $this->assertSame(16, $results[$agile->id]['total_count']);
        $this->assertSame(100, $results[$linear->id]['percentage']);
        $this->assertSame(14, $results[$linear->id]['total_count']);
    }

    public function test_project_detail_and_list_pages_display_consistent_setup_completion(): void
    {
        $deps = $this->seedDependencies();
        $project = $this->createFullyConfiguredProject($deps, 'agile');

        $this->actingAs($deps['user']);

        $detailResponse = $this->get(route('projects.edit', $project));
        $detailResponse->assertOk();
        $detailResponse->assertSee('Setup: 100%');
        $detailResponse->assertSee('16 of 16 configured');
        $detailResponse->assertSee('Project setup completeness, not actual project work progress.');
        $detailResponse->assertSee('data-project-setup-completion', false);

        $listResponse = $this->get(route('projects.index'));
        $listResponse->assertOk();
        $listResponse->assertSee('data-project-setup-completion', false);
        $listResponse->assertSee('Project Setup Completion: 100%');
        $listResponse->assertSee('16 of 16 configured');
        $listResponse->assertDontSee('Setup: 100%');
    }
}
