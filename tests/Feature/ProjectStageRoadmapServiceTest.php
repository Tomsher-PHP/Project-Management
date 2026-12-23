<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStageRoadmap;
use App\Models\ProjectStatus;
use App\Models\StageTemplate;
use App\Services\ProjectStageRoadmapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProjectStageRoadmapServiceTest extends TestCase
{
    use RefreshDatabase;

    private ProjectStageRoadmapService $service;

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

        $this->service = app(ProjectStageRoadmapService::class);
    }

    private function createProject(): Project
    {
        $status = ProjectStatus::firstOrCreate(
            ['name' => 'In Progress'],
            [
                'code' => ProjectStatus::generateUniqueCode(),
                'color' => '#3B82F6',
                'type' => 'in_progress',
                'sort_order' => 1,
                'is_default' => true,
                'is_active' => true,
            ]
        );

        return Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Roadmap Test Project',
            'project_flow' => 'agile',
            'priority' => 'medium',
            'status_id' => $status->id,
            'project_stage_id' => null,
        ]);
    }

    private function createStage(string $name, string $color, int $sortOrder): ProjectStage
    {
        return ProjectStage::create([
            'name' => $name,
            'code' => ProjectStage::generateUniqueCode(),
            'color' => $color,
            'sort_order' => $sortOrder,
            'is_default' => false,
            'is_system' => false,
            'is_active' => true,
        ]);
    }

    public function test_allocate_template_creates_ordered_snapshot_without_touching_stage_id_or_history(): void
    {
        $stageA = $this->createStage('Planning', '#111111', 10);
        $stageB = $this->createStage('Development', '#222222', 20);
        $stageC = $this->createStage('Handover', '#333333', 30);

        $template = StageTemplate::create([
            'name' => 'Default Delivery',
            'is_active' => true,
            'is_default' => true,
        ]);
        $template->items()->create(['project_stage_id' => $stageC->id, 'sort_order' => 1]);
        $template->items()->create(['project_stage_id' => $stageA->id, 'sort_order' => 2]);
        $template->items()->create(['project_stage_id' => $stageB->id, 'sort_order' => 3]);

        $project = $this->createProject();

        $defaultTemplate = $this->service->getDefaultTemplate();
        $this->assertNotNull($defaultTemplate);
        $this->assertSame($template->id, $defaultTemplate->id);

        $allocated = $this->service->allocateTemplate($project);
        $this->assertCount(3, $allocated);

        $project->refresh();
        $this->assertSame($template->id, $project->stage_template_id);
        $this->assertSame('Default Delivery', $project->stage_template_name);
        $this->assertNull($project->project_stage_id);
        $this->assertSame(0, $project->stageHistories()->count());

        $roadmap = $this->service->getProjectRoadmap($project);
        $this->assertSame(
            ['Handover', 'Planning', 'Development'],
            $roadmap->pluck('stage_name')->all()
        );
        $this->assertSame(
            ['#333333', '#111111', '#222222'],
            $roadmap->pluck('stage_color')->all()
        );
        $this->assertSame([1, 2, 3], $roadmap->pluck('sort_order')->all());
        $this->assertSame($project->id, $roadmap->first()->project->id);
        $this->assertSame($stageC->id, $roadmap->first()->projectStage->id);
    }

    public function test_allocate_template_validates_inactive_or_empty_templates_and_prevents_duplicates(): void
    {
        $stage = $this->createStage('Planning', '#111111', 1);
        $project = $this->createProject();

        $inactiveTemplate = StageTemplate::create([
            'name' => 'Inactive Template',
            'is_active' => false,
            'is_default' => false,
        ]);
        $inactiveTemplate->items()->create(['project_stage_id' => $stage->id, 'sort_order' => 1]);

        try {
            $this->service->allocateTemplate($project, $inactiveTemplate->id);
            $this->fail('Expected ValidationException for inactive template.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stage_template_id', $e->errors());
        }

        $emptyTemplate = StageTemplate::create([
            'name' => 'Empty Template',
            'is_active' => true,
            'is_default' => false,
        ]);

        try {
            $this->service->allocateTemplate($project, $emptyTemplate->id);
            $this->fail('Expected ValidationException for empty template.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stage_template_id', $e->errors());
        }

        $validTemplate = StageTemplate::create([
            'name' => 'Valid Template',
            'is_active' => true,
            'is_default' => false,
        ]);
        $validTemplate->items()->create(['project_stage_id' => $stage->id, 'sort_order' => 1]);

        $this->service->allocateTemplate($project, $validTemplate->id);

        try {
            $this->service->allocateTemplate($project->fresh(), $validTemplate->id);
            $this->fail('Expected ValidationException for duplicate allocation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stage_template_id', $e->errors());
        }
    }

    public function test_allocate_template_rolls_back_project_columns_on_snapshot_failure(): void
    {
        $stage = $this->createStage('Planning', '#111111', 1);
        $template = StageTemplate::create([
            'name' => 'Rollback Template',
            'is_active' => true,
            'is_default' => true,
        ]);
        $template->items()->create(['project_stage_id' => $stage->id, 'sort_order' => 1]);

        $project = $this->createProject();

        ProjectStageRoadmap::creating(function () {
            throw new \RuntimeException('Simulated snapshot insert failure');
        });

        try {
            $this->service->allocateTemplate($project, $template->id);
            $this->fail('Expected RuntimeException to trigger transaction rollback.');
        } catch (\RuntimeException) {
            // Expected
        } finally {
            ProjectStageRoadmap::flushEventListeners();
        }

        $project->refresh();
        $this->assertNull($project->stage_template_id);
        $this->assertNull($project->stage_template_name);
        $this->assertSame(0, ProjectStageRoadmap::where('project_id', $project->id)->count());
    }

    public function test_snapshot_remains_independent_after_template_or_master_stage_changes(): void
    {
        $stageA = $this->createStage('Planning', '#111111', 1);
        $stageB = $this->createStage('Design', '#222222', 2);

        $template = StageTemplate::create([
            'name' => 'Original Template',
            'is_active' => true,
            'is_default' => true,
        ]);
        $template->items()->create(['project_stage_id' => $stageA->id, 'sort_order' => 1]);
        $template->items()->create(['project_stage_id' => $stageB->id, 'sort_order' => 2]);

        $project = $this->createProject();
        $this->service->allocateTemplate($project, $template->id);

        // Mutate template & master stage after allocation
        $template->update(['name' => 'Renamed Template']);
        $template->items()->where('project_stage_id', $stageB->id)->delete();
        $stageA->update(['name' => 'Renamed Planning', 'color' => '#999999']);
        $stageB->delete();

        $project->refresh();
        $this->assertSame('Original Template', $project->stage_template_name);

        $roadmap = $this->service->getProjectRoadmap($project);
        $this->assertCount(2, $roadmap);
        $this->assertSame(['Planning', 'Design'], $roadmap->pluck('stage_name')->all());
        $this->assertSame(['#111111', '#222222'], $roadmap->pluck('stage_color')->all());
        $this->assertNotNull($roadmap->last()->projectStage);
    }
}
