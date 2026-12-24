<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStageHistory;
use App\Models\ProjectStatus;
use App\Models\StageTemplate;
use App\Models\User;
use App\Services\ProjectServices;
use App\Services\ProjectStageRoadmapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectStageRoadmapProgressTest extends TestCase
{
    use RefreshDatabase;

    private ProjectStageRoadmapService $roadmapService;
    private ProjectServices $projectServices;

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

        $this->roadmapService = app(ProjectStageRoadmapService::class);
        $this->projectServices = app(ProjectServices::class);
    }

    private function seedScenario(): array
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
            'customer_code' => 'CUST300',
            'name' => 'Progress Customer',
            'email' => 'progress@example.com',
            'is_active' => true,
        ]);

        $user = User::factory()->create();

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

        $project = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Progress Test Project',
            'customer_id' => $customer->id,
            'project_flow' => 'agile',
            'priority' => 'medium',
            'status_id' => $inProgressStatus->id,
            'project_stage_id' => null,
        ]);

        $this->roadmapService->allocateTemplate($project, $template->id);

        return compact('project', 'user', 'inProgressStatus', 'completedStatus', 's1', 's2', 's3', 's4', 'template', 'customer');
    }

    public function test_not_started_normal_progression_skipping_backward_and_completion_percentage(): void
    {
        $d = $this->seedScenario();
        $project = $d['project'];
        $user = $d['user'];

        // 1. Not Started
        $progress = $this->roadmapService->getRoadmapProgress($project);
        $this->assertTrue($progress['has_roadmap']);
        $this->assertSame('Standard Delivery', $progress['summary']['template_name']);
        $this->assertSame(4, $progress['summary']['total_stages']);
        $this->assertSame(0, $progress['summary']['completed_count']);
        $this->assertSame(0, $progress['summary']['skipped_count']);
        $this->assertSame(0, $progress['summary']['current_count']);
        $this->assertSame(4, $progress['summary']['upcoming_count']);
        $this->assertSame('Not Started', $progress['summary']['current_stage_name']);
        $this->assertEquals(0, $progress['summary']['completion_percentage']);
        $this->assertSame(['upcoming', 'upcoming', 'upcoming', 'upcoming'], array_column($progress['stages'], 'status'));

        // 2. Normal progression: Planning -> Design
        $project = $this->projectServices->updateStage($project, $d['s1']->id, '2026-12-01', null, $user);
        $project = $this->projectServices->updateStage($project, $d['s2']->id, '2026-12-02', null, $user);

        $progress = $this->roadmapService->getRoadmapProgress($project);
        $this->assertSame(['completed', 'current', 'upcoming', 'upcoming'], array_column($progress['stages'], 'status'));
        $this->assertSame('Design', $progress['summary']['current_stage_name']);
        $this->assertEquals(25, $progress['summary']['completion_percentage']);

        // 3. Multiple skipped stages: Planning -> Handover on a fresh project (Design & Development skipped)
        $project2 = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Skip Project',
            'customer_id' => $d['customer']->id,
            'project_flow' => 'agile',
            'priority' => 'medium',
            'status_id' => $d['inProgressStatus']->id,
            'project_stage_id' => null,
        ]);
        $this->roadmapService->allocateTemplate($project2, $d['template']->id);
        $project2 = $this->projectServices->updateStage($project2, $d['s1']->id, '2026-12-01', null, $user);
        $project2 = $this->projectServices->updateStage($project2, $d['s4']->id, '2026-12-05', 'Fast-tracked', $user);

        $progress2 = $this->roadmapService->getRoadmapProgress($project2);
        $this->assertSame(['completed', 'skipped', 'skipped', 'current'], array_column($progress2['stages'], 'status'));
        $this->assertSame(1, $progress2['summary']['completed_count']);
        $this->assertSame(2, $progress2['summary']['skipped_count']);
        $this->assertSame(1, $progress2['summary']['current_count']);
        // 1 completed / (4 - 2 non-skipped) = 50%
        $this->assertEquals(50, $progress2['summary']['completion_percentage']);

        // 4. Backward movement: Handover -> Design (previously skipped), Handover becomes upcoming while preserving history
        $project2 = $this->projectServices->updateStage($project2, $d['s2']->id, '2026-12-06', 'Revisit design', $user);
        $progress2 = $this->roadmapService->getRoadmapProgress($project2);
        $this->assertSame(['completed', 'current', 'upcoming', 'upcoming'], array_column($progress2['stages'], 'status'));
        $this->assertNotNull($progress2['stages'][3]['latest_entry_at']);

        // 5. Repeated visit updates latest_entry_at
        $project2 = $this->projectServices->updateStage($project2, $d['s3']->id, '2026-12-07', null, $user);
        $project2 = $this->projectServices->updateStage($project2, $d['s2']->id, '2026-12-08', 'Back to design again', $user);
        $progress2 = $this->roadmapService->getRoadmapProgress($project2);
        $this->assertStringStartsWith('2026-12-08', $progress2['stages'][1]['latest_entry_at']);
    }

    public function test_final_stage_completion_reopened_project_snapshot_independence_and_no_roadmap(): void
    {
        $d = $this->seedScenario();
        $project = $d['project'];
        $user = $d['user'];

        $project = $this->projectServices->updateStage($project, $d['s1']->id, '2026-12-01', null, $user);
        $project = $this->projectServices->updateStage($project, $d['s2']->id, '2026-12-02', null, $user);
        $project = $this->projectServices->updateStage($project, $d['s3']->id, '2026-12-03', null, $user);
        $project = $this->projectServices->updateStage($project, $d['s4']->id, '2026-12-04', null, $user);

        // Mark project Completed while on final stage
        $project->update(['status_id' => $d['completedStatus']->id]);
        $project->unsetRelation('projectStatus');

        $progress = $this->roadmapService->getRoadmapProgress($project);
        $this->assertSame(['completed', 'completed', 'completed', 'completed'], array_column($progress['stages'], 'status'));
        $this->assertSame(0, $progress['summary']['current_count']);
        $this->assertSame(4, $progress['summary']['completed_count']);
        $this->assertEquals(100, $progress['summary']['completion_percentage']);
        $this->assertFalse($progress['stages'][3]['is_current']);

        // Reopen project -> final stage returns to current
        $project->update(['status_id' => $d['inProgressStatus']->id]);
        $project->unsetRelation('projectStatus');

        $reopenedProgress = $this->roadmapService->getRoadmapProgress($project);
        $this->assertSame(['completed', 'completed', 'completed', 'current'], array_column($reopenedProgress['stages'], 'status'));
        $this->assertSame(1, $reopenedProgress['summary']['current_count']);
        $this->assertTrue($reopenedProgress['stages'][3]['is_current']);

        // Snapshot independence after master stage mutation
        $d['s1']->update(['name' => 'Renamed Master Planning', 'color' => '#999999']);
        $snapshotProgress = $this->roadmapService->getRoadmapProgress($project);
        $this->assertSame('Planning', $snapshotProgress['stages'][0]['stage_name']);
        $this->assertSame('#111111', $snapshotProgress['stages'][0]['stage_color']);

        // Project without allocated roadmap
        $legacyProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Legacy No Roadmap',
            'customer_id' => $d['customer']->id,
            'project_flow' => 'linear',
            'priority' => 'low',
            'status_id' => $d['inProgressStatus']->id,
            'project_stage_id' => null,
        ]);

        $legacyProgress = $this->roadmapService->getRoadmapProgress($legacyProject);
        $this->assertFalse($legacyProgress['has_roadmap']);
        $this->assertFalse($legacyProgress['summary']['has_roadmap']);
        $this->assertSame(0, $legacyProgress['summary']['total_stages']);
        $this->assertSame('Not Started', $legacyProgress['summary']['current_stage_name']);
        $this->assertSame([], $legacyProgress['stages']);
    }
}
