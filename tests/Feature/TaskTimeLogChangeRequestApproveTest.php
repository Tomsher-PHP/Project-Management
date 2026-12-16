<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskAssignmentLog;
use App\Models\TaskStatus;
use App\Models\TaskTimeLog;
use App\Models\TaskTimeLogChangeRequest;
use App\Models\User;
use App\Services\TaskTimeLogChangeRequestService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class TaskTimeLogChangeRequestApproveTest extends TestCase
{
    use DatabaseTransactions;

    public function test_approve_recalculates_task_assignment_log_worked_time_seconds(): void
    {
        $reviewer = User::factory()->create([
            'is_super_admin' => true,
        ]);

        $assignee = User::factory()->create([
            'is_super_admin' => false,
        ]);

        $project = Project::factory()->create([
            'project_flow' => 'agile',
        ]);

        $activeStatus = TaskStatus::firstOrCreate(
            ['type' => 'active', 'flow_type' => 'agile'],
            [
                'name' => 'In Progress',
                'code' => 'in_progress',
                'sort_order' => 1,
                'is_active' => true,
                'is_completed' => false,
            ]
        );

        $task = Task::create([
            'project_id' => $project->id,
            'name' => 'Approve Test Task',
            'code' => 'TST-' . random_int(1000, 9999),
            'status_id' => $activeStatus->id,
            'current_assignee_id' => $assignee->id,
            'request_status' => Task::REQUEST_APPROVED,
            'actual_time_seconds' => 5400,
        ]);

        $assignmentLog = TaskAssignmentLog::create([
            'task_id' => $task->id,
            'user_id' => $assignee->id,
            'assigned_from' => Carbon::now()->subDays(2),
            'worked_time_seconds' => 5400,
            'is_current' => true,
        ]);

        $otherLogStart = Carbon::now()->subHours(6);
        $otherLogEnd = $otherLogStart->copy()->addMinutes(30); // 1800s

        TaskTimeLog::create([
            'task_id' => $task->id,
            'user_id' => $assignee->id,
            'task_assignment_log_id' => $assignmentLog->id,
            'started_at' => $otherLogStart,
            'ended_at' => $otherLogEnd,
            'duration_seconds' => 1800,
            'is_running' => false,
            'is_approved' => true,
        ]);

        $targetStart = Carbon::now()->subHours(4);
        $targetOldEnd = $targetStart->copy()->addHour(); // 3600s
        $targetNewEnd = $targetStart->copy()->addMinutes(90); // 5400s

        $targetTimeLog = TaskTimeLog::create([
            'task_id' => $task->id,
            'user_id' => $assignee->id,
            'task_assignment_log_id' => $assignmentLog->id,
            'started_at' => $targetStart,
            'ended_at' => $targetOldEnd,
            'duration_seconds' => 3600,
            'is_running' => false,
            'is_approved' => true,
        ]);

        $changeRequest = TaskTimeLogChangeRequest::create([
            'task_time_log_id' => $targetTimeLog->id,
            'user_id' => $assignee->id,
            'old_started_at' => $targetStart,
            'old_ended_at' => $targetOldEnd,
            'new_started_at' => $targetStart,
            'new_ended_at' => $targetNewEnd,
            'reason' => 'Forgot to adjust end time',
            'status' => TaskTimeLogChangeRequest::STATUS_PENDING,
        ]);

        $this->actingAs($reviewer);

        app(TaskTimeLogChangeRequestService::class)->handleAction($reviewer, $changeRequest, 'approve');

        $targetTimeLog->refresh();
        $assignmentLog->refresh();
        $task->refresh();
        $changeRequest->refresh();

        $this->assertSame(5400, $targetTimeLog->duration_seconds);
        $this->assertSame(7200, $assignmentLog->worked_time_seconds);
        $this->assertSame(7200, $task->actual_time_seconds);
        $this->assertSame(TaskTimeLogChangeRequest::STATUS_APPROVED, $changeRequest->status);
    }
}
