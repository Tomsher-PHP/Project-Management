<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskExtendTimeRequest;
use App\Models\TaskTimeLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TaskExtendTimePendingWorkedTimeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_pending_endpoint_returns_worked_time_from_task_time_logs_without_existing_request(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 12:00:00'));

        try {
            $user = User::factory()->create();
            $project = Project::factory()->create();

            $task = Task::create([
                'project_id' => $project->id,
                'name' => 'Worked Time Task',
                'code' => 'T-WT-1',
                'current_assignee_id' => $user->id,
                'estimated_time_seconds' => 3600,
            ]);

            TaskTimeLog::create([
                'task_id' => $task->id,
                'user_id' => $user->id,
                'started_at' => now()->subHours(2),
                'ended_at' => now()->subMinutes(45),
                'duration_seconds' => 4500, // 1h 15m
                'is_running' => false,
            ]);

            TaskTimeLog::create([
                'task_id' => $task->id,
                'user_id' => $user->id,
                'started_at' => now()->subMinutes(30),
                'ended_at' => null,
                'duration_seconds' => 0,
                'is_running' => true, // +30m = 1800s -> total 6300s (1h 45m)
            ]);

            $response = $this->actingAs($user)->getJson(route('tasks.extend-time-requests.pending', $task));

            $response->assertOk()
                ->assertJson([
                    'status' => true,
                    'worked_time_seconds' => 6300,
                    'worked_time_formatted' => '01h : 45m',
                    'data' => null,
                ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_pending_endpoint_returns_worked_time_with_existing_request(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();

        $task = Task::create([
            'project_id' => $project->id,
            'name' => 'Worked Time Task With Request',
            'code' => 'T-WT-2',
            'current_assignee_id' => $user->id,
            'estimated_time_seconds' => 3600,
        ]);

        TaskTimeLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'started_at' => now()->subHours(3),
            'ended_at' => now()->subHour(),
            'duration_seconds' => 7200, // 2h 00m
            'is_running' => false,
        ]);

        TaskExtendTimeRequest::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'estimated_time_seconds' => 3600,
            'new_estimated_time_seconds' => 10800,
            'status' => 'pending',
            'reason' => 'Need more time.',
        ]);

        $response = $this->actingAs($user)->getJson(route('tasks.extend-time-requests.pending', $task));

        $response->assertOk()
            ->assertJson([
                'status' => true,
                'worked_time_seconds' => 7200,
                'worked_time_formatted' => '02h : 00m',
                'data' => [
                    'new_estimated_time_minutes' => 180,
                    'request_status' => 'pending',
                ],
            ]);
    }

    public function test_extend_time_modal_renders_estimated_and_time_log_in_flex_row(): void
    {
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

        $html = view('tasks.partials.extend-time-modal')->render();

        $this->assertStringContainsString('Current Estimated Time', $html);
        $this->assertStringContainsString('data-extend-time-current-estimate', $html);
        $this->assertStringContainsString('Time Log', $html);
        $this->assertStringNotContainsString('Worked Time', $html);
        $this->assertStringContainsString('data-extend-time-worked-time', $html);
    }

    public function test_task_detail_modal_shows_time_log_when_task_is_pending_request(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 12:00:00'));

        try {
            $user = User::factory()->create();
            $project = Project::factory()->create();
            $this->actingAs($user);

            $task = Task::create([
                'project_id' => $project->id,
                'name' => 'Pending Task Time Log',
                'code' => 'T-WT-3',
                'current_assignee_id' => $user->id,
                'estimated_time_seconds' => 3600,
                'actual_time_seconds' => 0,
                'request_status' => 'pending',
            ]);

            TaskTimeLog::create([
                'task_id' => $task->id,
                'user_id' => $user->id,
                'started_at' => now()->subHours(2),
                'ended_at' => now()->subMinutes(45),
                'duration_seconds' => 4500, // 1h 15m
                'is_running' => false,
                'is_approved' => false,
            ]);

            TaskTimeLog::create([
                'task_id' => $task->id,
                'user_id' => $user->id,
                'started_at' => now()->subMinutes(30),
                'ended_at' => null,
                'duration_seconds' => 0,
                'is_running' => true, // +30m -> 1h 45m
                'is_approved' => false,
            ]);

            view()->share('errors', new \Illuminate\Support\ViewErrorBag());

            $html = view('projects.partials.tasks.modals.detail-content', [
                'project' => $project,
                'task' => $task,
                'canEditTask' => false,
                'canRequestEstimate' => false,
                'isLinearFlow' => false,
                'projectMilestones' => collect(),
                'projectSprints' => collect(),
                'parentTaskOptions' => collect(),
                'assignableUsers' => collect(),
                'taskStatuses' => collect(),
                'taskTypeOptions' => collect(),
                'taskModeOptions' => collect(),
                'taskPriorityOptions' => [],
                'tagOptions' => collect(),
            ])->render();

            $this->assertStringContainsString('Time Log', $html);
            $this->assertStringContainsString('01h : 45m', $html);
            $this->assertStringNotContainsString(__('label.project.spent'), $html);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_task_detail_modal_shows_spent_time_when_task_is_not_pending_request(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $this->actingAs($user);

        $task = Task::create([
            'project_id' => $project->id,
            'name' => 'Approved Task Spent Time',
            'code' => 'T-WT-4',
            'current_assignee_id' => $user->id,
            'estimated_time_seconds' => 7200,
            'actual_time_seconds' => 1800, // 00h : 30m
            'request_status' => 'approved',
        ]);

        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

        $html = view('projects.partials.tasks.modals.detail-content', [
            'project' => $project,
            'task' => $task,
            'canEditTask' => false,
            'canRequestEstimate' => false,
            'isLinearFlow' => false,
            'projectMilestones' => collect(),
            'projectSprints' => collect(),
            'parentTaskOptions' => collect(),
            'assignableUsers' => collect(),
            'taskStatuses' => collect(),
            'taskTypeOptions' => collect(),
            'taskModeOptions' => collect(),
            'taskPriorityOptions' => [],
            'tagOptions' => collect(),
        ])->render();

        $this->assertStringContainsString(__('label.project.spent'), $html);
        $this->assertStringContainsString('00h : 30m', $html);
        $this->assertStringNotContainsString('<p class="text-xs font-medium text-bgray-700 dark:text-bgray-300">Time Log</p>', $html);
    }

    public function test_task_detail_page_overview_shows_both_spent_and_time_log(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 12:00:00'));

        try {
            $user = User::factory()->create();
            $project = Project::factory()->create();
            $this->actingAs($user);

            $task = Task::create([
                'project_id' => $project->id,
                'name' => 'Overview Both Times Task',
                'code' => 'T-WT-5',
                'current_assignee_id' => $user->id,
                'estimated_time_seconds' => 7200,
                'actual_time_seconds' => 1800, // 00h 30m
                'request_status' => 'pending',
            ]);

            TaskTimeLog::create([
                'task_id' => $task->id,
                'user_id' => $user->id,
                'started_at' => now()->subHours(2),
                'ended_at' => now()->subMinutes(45),
                'duration_seconds' => 4500, // 1h 15m
                'is_running' => false,
                'is_approved' => false,
            ]);

            TaskTimeLog::create([
                'task_id' => $task->id,
                'user_id' => $user->id,
                'started_at' => now()->subMinutes(30),
                'ended_at' => null,
                'duration_seconds' => 0,
                'is_running' => true, // +30m -> 1h 45m
                'is_approved' => false,
            ]);

            $overviewData = app(\App\Services\TaskServices::class)->getTaskOverviewData($task);
            view()->share('errors', new \Illuminate\Support\ViewErrorBag());

            $html = view('tasks.partials.tabs.overview', array_merge([
                'task' => $task,
            ], $overviewData))->render();

            $this->assertSame('01h 45m', $overviewData['timeComparison']['time_log_formatted']);
            $this->assertSame('00h 30m', $overviewData['timeComparison']['actual_formatted']);
            $this->assertStringContainsString(__('label.project.spent'), $html);
            $this->assertStringContainsString('00h 30m', $html);
            $this->assertStringContainsString('Time Log', $html);
            $this->assertStringContainsString('01h 45m', $html);
        } finally {
            Carbon::setTestNow();
        }
    }
}
