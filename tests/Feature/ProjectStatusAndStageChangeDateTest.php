<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStageHistory;
use App\Models\ProjectStageRoadmap;
use App\Models\ProjectStatus;
use App\Models\ProjectStatusHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectStatusAndStageChangeDateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'constants.date_format' => 'd/m/Y',
            'constants.timezone' => 'Asia/Dubai',
        ]);
    }

    public function test_project_status_and_stage_updates_accept_dd_mm_yyyy_dates_on_or_after_minimum_date(): void
    {
        $user = User::factory()->create([
            'is_super_admin' => true,
            'is_active' => true,
            'delete_status' => false,
        ]);

        $openStatus = ProjectStatus::firstOrCreate(
            ['name' => 'Open'],
            ['type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true]
        );
        $inProgressStatus = ProjectStatus::firstOrCreate(
            ['name' => 'In Progress'],
            ['type' => ProjectStatus::TYPE_IN_PROGRESS, 'sort_order' => 2, 'is_active' => true]
        );
        $planningStage = ProjectStage::firstOrCreate(
            ['name' => 'Planning'],
            ['sort_order' => 1, 'is_active' => true]
        );
        $executionStage = ProjectStage::firstOrCreate(
            ['name' => 'Execution'],
            ['sort_order' => 2, 'is_active' => true]
        );

        $project = Project::factory()->create([
            'status_id' => $openStatus->id,
            'project_stage_id' => $planningStage->id,
        ]);
        ProjectStageRoadmap::create([
            'project_id' => $project->id,
            'project_stage_id' => $planningStage->id,
            'stage_name' => $planningStage->name,
            'stage_color' => $planningStage->color,
            'sort_order' => 1,
        ]);
        ProjectStageRoadmap::create([
            'project_id' => $project->id,
            'project_stage_id' => $executionStage->id,
            'stage_name' => $executionStage->name,
            'stage_color' => $executionStage->color,
            'sort_order' => 2,
        ]);
        $project->timestamps = false;
        $project->forceFill(['created_at' => '2026-10-10 10:00:00'])->save();

        $statusHistory = ProjectStatusHistory::create([
            'project_id' => $project->id,
            'from_status_id' => null,
            'status_id' => $openStatus->id,
            'added_by' => $user->id,
            'added_at' => '2026-10-10 10:00:00',
        ]);
        \Illuminate\Support\Facades\DB::table('project_status_histories')
            ->where('project_id', $project->id)
            ->update(['added_at' => '2026-10-10 10:00:00']);

        $stageHistory = ProjectStageHistory::create([
            'project_id' => $project->id,
            'from_stage_id' => null,
            'project_stage_id' => $planningStage->id,
            'added_by' => $user->id,
            'added_at' => '2026-10-10 10:00:00',
        ]);
        \Illuminate\Support\Facades\DB::table('project_stage_histories')
            ->where('project_id', $project->id)
            ->update(['added_at' => '2026-10-10 10:00:00']);

        // 06/12/2026 (Dec 6, 2026) is after 10/10/2026 and must succeed (not be parsed as June 12)
        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStatus', $project), [
                'status_id' => $inProgressStatus->id,
                'change_date' => '06/12/2026',
                'remarks' => 'Moved to in progress',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $latestStatusHistory = ProjectStatusHistory::query()
            ->where('project_id', $project->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('2026-12-06', $latestStatusHistory->added_at->timezone('Asia/Dubai')->format('Y-m-d'));

        // 13/12/2026 (day > 12) must also be accepted for d/m/Y
        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $executionStage->id,
                'change_date' => '13/12/2026',
                'remarks' => 'Moved to execution',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $latestStageHistory = ProjectStageHistory::query()
            ->where('project_id', $project->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('2026-12-13', $latestStageHistory->added_at->timezone('Asia/Dubai')->format('Y-m-d'));

        // 09/10/2026 is before 10/10/2026 and must be rejected with the formatted minimum date
        $this->actingAs($user)
            ->patchJson(route('projects.updateProjectStatus', $project), [
                'status_id' => $openStatus->id,
                'change_date' => '09/10/2026',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['change_date'])
            ->assertJsonPath('errors.change_date.0', 'The change date must be on or after 06/12/2026.');
    }
}
