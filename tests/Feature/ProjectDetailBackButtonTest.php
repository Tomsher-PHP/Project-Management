<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStageRoadmap;
use App\Models\ProjectStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectDetailBackButtonTest extends TestCase
{
    use RefreshDatabase;

    public function test_back_button_preserves_filtered_and_paginated_project_list_url_after_status_and_stage_updates(): void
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

        $listUrl = route('projects.index', [
            'page' => 2,
            'search' => 'Alpha',
            'status' => $openStatus->id,
        ]);
        $detailUrl = route('projects.edit', $project);

        $escapedListUrl = e($listUrl);

        $this->actingAs($user)
            ->get($listUrl)
            ->assertOk();

        $this->actingAs($user)
            ->get($detailUrl)
            ->assertOk()
            ->assertSee("window.location='{$escapedListUrl}'", false);

        $statusResponse = $this->actingAs($user)
            ->withHeaders(['Referer' => $detailUrl])
            ->patchJson(route('projects.updateProjectStatus', $project), [
                'status_id' => $inProgressStatus->id,
                'change_date' => now()->format(config('constants.date_format', 'd/m/Y')),
                'remarks' => 'Status updated',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $statusHeader = $statusResponse->json('project_header');
        $this->assertStringContainsString("window.location='{$escapedListUrl}'", $statusHeader);
        $this->assertStringNotContainsString("window.location='{$detailUrl}'", $statusHeader);

        $stageResponse = $this->actingAs($user)
            ->withHeaders(['Referer' => $detailUrl])
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $executionStage->id,
                'change_date' => now()->format(config('constants.date_format', 'd/m/Y')),
                'remarks' => 'Stage updated',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $stageHeader = $stageResponse->json('project_header');
        $this->assertStringContainsString("window.location='{$escapedListUrl}'", $stageHeader);
        $this->assertStringNotContainsString("window.location='{$detailUrl}'", $stageHeader);
    }

    public function test_back_button_falls_back_to_project_list_when_session_return_url_is_missing(): void
    {
        $user = User::factory()->create([
            'is_super_admin' => true,
            'is_active' => true,
            'delete_status' => false,
        ]);

        $project = Project::factory()->create();
        $fallbackListUrl = route('projects.index');

        $this->actingAs($user)
            ->get(route('projects.edit', $project))
            ->assertOk()
            ->assertSee("window.location='{$fallbackListUrl}'", false);
    }

    public function test_deleted_project_detail_back_button_preserves_restore_list_url(): void
    {
        $user = User::factory()->create([
            'is_super_admin' => true,
            'is_active' => true,
            'delete_status' => false,
        ]);

        $project = Project::factory()->create();
        $project->delete();

        $restoreListUrl = route('projects.restore.index', ['page' => 2]);

        $this->actingAs($user)
            ->get($restoreListUrl)
            ->assertOk();

        $this->actingAs($user)
            ->get(route('projects.restore.show', $project->id))
            ->assertOk()
            ->assertSee("window.location='{$restoreListUrl}'", false);
    }
}
