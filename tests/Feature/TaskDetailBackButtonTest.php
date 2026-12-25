<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskDetailBackButtonTest extends TestCase
{
    use RefreshDatabase;

    public function test_back_button_preserves_filtered_and_paginated_task_list_url_after_status_update(): void
    {
        $user = User::factory()->create([
            'is_super_admin' => true,
            'is_active' => true,
            'delete_status' => false,
        ]);

        $project = Project::factory()->create([
            'project_flow' => 'agile',
        ]);

        $openStatus = TaskStatus::firstOrCreate(
            ['type' => TaskStatus::TYPE_PENDING, 'flow_type' => 'agile'],
            [
                'name' => 'To Do',
                'code' => 'todo',
                'sort_order' => 1,
                'is_active' => true,
                'is_completed' => false,
            ]
        );
        $inProgressStatus = TaskStatus::firstOrCreate(
            ['type' => 'active', 'flow_type' => 'agile'],
            [
                'name' => 'In Progress',
                'code' => 'in_progress',
                'sort_order' => 2,
                'is_active' => true,
                'is_completed' => false,
            ]
        );

        $task = Task::create([
            'project_id' => $project->id,
            'name' => 'Back Button Test Task',
            'code' => 'TST-' . random_int(1000, 9999),
            'status_id' => $openStatus->id,
            'current_assignee_id' => $user->id,
            'request_status' => Task::REQUEST_APPROVED,
        ]);

        $listUrl = route('tasks.index', [
            'page' => 2,
            'search' => 'Alpha',
            'status' => $openStatus->id,
        ]);
        $escapedListUrl = e($listUrl);
        $detailUrl = route('tasks.edit', $task);

        $this->actingAs($user)
            ->get($listUrl)
            ->assertOk();

        $this->actingAs($user)
            ->get($detailUrl)
            ->assertOk()
            ->assertSee("window.location='{$escapedListUrl}'", false);

        $response = $this->actingAs($user)
            ->withHeaders(['Referer' => $detailUrl])
            ->patchJson(route('tasks.transition-status'), [
                'status_id' => $inProgressStatus->id,
                'moved_task_id' => $task->id,
                'task_ids' => [$task->id],
                'include_task_detail' => true,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $headerHtml = $response->json('header_html');
        $this->assertStringContainsString("window.location='{$escapedListUrl}'", $headerHtml);
        $this->assertStringNotContainsString("window.location='{$detailUrl}'", $headerHtml);
    }

    public function test_back_button_falls_back_to_task_list_when_session_return_url_is_missing(): void
    {
        $user = User::factory()->create([
            'is_super_admin' => true,
            'is_active' => true,
            'delete_status' => false,
        ]);

        $project = Project::factory()->create([
            'project_flow' => 'agile',
        ]);
        $status = TaskStatus::firstOrCreate(
            ['type' => TaskStatus::TYPE_PENDING, 'flow_type' => 'agile'],
            [
                'name' => 'To Do',
                'code' => 'todo',
                'sort_order' => 1,
                'is_active' => true,
                'is_completed' => false,
            ]
        );
        $task = Task::create([
            'project_id' => $project->id,
            'name' => 'Fallback Task',
            'code' => 'TST-' . random_int(1000, 9999),
            'status_id' => $status->id,
            'request_status' => Task::REQUEST_APPROVED,
        ]);
        $fallbackListUrl = route('tasks.index');

        $this->actingAs($user)
            ->get(route('tasks.edit', $task))
            ->assertOk()
            ->assertSee("window.location='{$fallbackListUrl}'", false);
    }
}
