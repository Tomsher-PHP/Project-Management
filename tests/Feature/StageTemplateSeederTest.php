<?php

namespace Tests\Feature;

use App\Models\ProjectStage;
use App\Models\StageTemplate;
use Database\Seeders\ProjectStageSeeder;
use Database\Seeders\StageTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StageTemplateSeederTest extends TestCase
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

    public function test_stage_and_template_seeders_create_expected_records_and_are_idempotent(): void
    {
        $this->seed(ProjectStageSeeder::class);
        $this->seed(StageTemplateSeeder::class);

        $this->assertSame(23, ProjectStage::count());
        $this->assertNull(ProjectStage::withTrashed()->where('name', 'Not Started')->first());
        $this->assertSame(12, StageTemplate::count());

        $general = StageTemplate::where('name', 'General Project')->with('items.projectStage')->firstOrFail();
        $this->assertTrue($general->is_default);
        $this->assertTrue($general->is_active);
        $this->assertSame(
            ['Planning', 'Implementation', 'Review', 'Handover'],
            $general->items->map(fn ($item) => $item->projectStage->name)->all()
        );
        $this->assertSame([1, 2, 3, 4], $general->items->pluck('sort_order')->all());

        $website = StageTemplate::where('name', 'Website Development')->with('items.projectStage')->firstOrFail();
        $this->assertFalse($website->is_default);
        $this->assertSame(
            ['Requirement Analysis', 'Planning', 'Design', 'Customer Approval', 'Development', 'Testing', 'Deployment', 'Handover'],
            $website->items->map(fn ($item) => $item->projectStage->name)->all()
        );
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8], $website->items->pluck('sort_order')->all());

        // Capture existing stage & customize a template before re-seeding
        $planningStage = ProjectStage::where('name', 'Planning')->firstOrFail();
        $originalPlanningId = $planningStage->id;
        $originalPlanningCode = $planningStage->code;

        $website->update(['description' => 'Customised description']);

        // Repeated execution must be idempotent and preserve existing records
        $this->seed(ProjectStageSeeder::class);
        $this->seed(StageTemplateSeeder::class);

        $this->assertSame(23, ProjectStage::count());
        $this->assertSame(12, StageTemplate::count());

        $planningStage->refresh();
        $this->assertSame($originalPlanningId, $planningStage->id);
        $this->assertSame($originalPlanningCode, $planningStage->code);
        $this->assertSame('Customised description', $website->fresh()->description);
    }

    public function test_general_project_is_not_set_as_default_when_active_default_already_exists(): void
    {
        $this->seed(ProjectStageSeeder::class);

        $planningId = ProjectStage::where('name', 'Planning')->value('id');
        $customDefault = StageTemplate::create([
            'name' => 'Existing Active Default',
            'is_active' => true,
            'is_default' => true,
        ]);
        $customDefault->items()->create([
            'project_stage_id' => $planningId,
            'sort_order' => 1,
        ]);

        $this->seed(StageTemplateSeeder::class);

        $this->assertTrue($customDefault->fresh()->is_default);
        $general = StageTemplate::where('name', 'General Project')->firstOrFail();
        $this->assertFalse($general->is_default);
    }
}
