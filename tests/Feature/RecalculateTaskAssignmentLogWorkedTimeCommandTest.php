<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskAssignmentLog;
use App\Models\TaskStatus;
use App\Models\TaskTimeLog;
use App\Models\TaskTimeLogChangeRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class RecalculateTaskAssignmentLogWorkedTimeCommandTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;
    private TaskStatus $activeStatus;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->create([
            'project_flow' => 'agile',
        ]);

        $this->activeStatus = TaskStatus::firstOrCreate(
            ['type' => 'active', 'flow_type' => 'agile'],
            [
                'name' => 'In Progress',
                'code' => 'in_progress',
                'sort_order' => 1,
                'is_active' => true,
                'is_completed' => false,
            ]
        );
    }

    private function createTask(User $assignee): Task
    {
        return Task::create([
            'project_id' => $this->project->id,
            'name' => 'Recalc Test Task',
            'code' => 'RCL-' . random_int(1000, 9999),
            'status_id' => $this->activeStatus->id,
            'current_assignee_id' => $assignee->id,
            'request_status' => Task::REQUEST_APPROVED,
        ]);
    }

    public function test_recalculates_multiple_approved_logs_and_excludes_unapproved_and_rejected_logs(): void
    {
        $user = User::factory()->create();
        $task = $this->createTask($user);

        $assignmentLog = TaskAssignmentLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'assigned_from' => Carbon::now()->subDays(2),
            'worked_time_seconds' => 999,
            'is_current' => true,
        ]);

        $base = Carbon::now()->subHours(10);

        // Approved log 1: 1800s
        $approvedLog1 = TaskTimeLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'task_assignment_log_id' => $assignmentLog->id,
            'started_at' => $base,
            'ended_at' => $base->copy()->addMinutes(30),
            'duration_seconds' => 1800,
            'is_running' => false,
            'is_approved' => true,
        ]);

        // Approved log 2: 2400s (with a rejected change request — only approved log duration counts)
        TaskTimeLogChangeRequest::create([
            'task_time_log_id' => $approvedLog1->id,
            'user_id' => $user->id,
            'old_started_at' => $base,
            'old_ended_at' => $base->copy()->addMinutes(30),
            'new_started_at' => $base,
            'new_ended_at' => $base->copy()->addMinutes(90),
            'reason' => 'Rejected change',
            'status' => TaskTimeLogChangeRequest::STATUS_REJECTED,
        ]);

        TaskTimeLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'task_assignment_log_id' => $assignmentLog->id,
            'started_at' => $base->copy()->addHours(1),
            'ended_at' => $base->copy()->addHours(1)->addMinutes(40),
            'duration_seconds' => 2400,
            'is_running' => false,
            'is_approved' => true,
        ]);

        // Unapproved / rejected time log: 3600s (must be excluded)
        TaskTimeLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'task_assignment_log_id' => $assignmentLog->id,
            'started_at' => $base->copy()->addHours(3),
            'ended_at' => $base->copy()->addHours(4),
            'duration_seconds' => 3600,
            'is_running' => false,
            'is_approved' => false,
        ]);

        $this->artisan('task-assignment-logs:recalculate-worked-time')
            ->assertExitCode(0);

        $assignmentLog->refresh();
        $this->assertSame(4200, $assignmentLog->worked_time_seconds);
    }

    public function test_sets_worked_time_to_zero_when_no_approved_time_logs_exist(): void
    {
        $user = User::factory()->create();
        $task = $this->createTask($user);

        $assignmentLog = TaskAssignmentLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'assigned_from' => Carbon::now()->subDays(1),
            'worked_time_seconds' => 1500,
            'is_current' => true,
        ]);

        // Only an unapproved log exists
        TaskTimeLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'task_assignment_log_id' => $assignmentLog->id,
            'started_at' => Carbon::now()->subHours(2),
            'ended_at' => Carbon::now()->subHour(),
            'duration_seconds' => 3600,
            'is_running' => false,
            'is_approved' => false,
        ]);

        $this->artisan('task-assignment-logs:recalculate-worked-time')
            ->assertExitCode(0);

        $assignmentLog->refresh();
        $this->assertSame(0, $assignmentLog->worked_time_seconds);
    }

    public function test_existing_correct_values_are_not_unnecessarily_updated(): void
    {
        $user = User::factory()->create();
        $task = $this->createTask($user);

        $assignmentLog = TaskAssignmentLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'assigned_from' => Carbon::now()->subDays(1),
            'worked_time_seconds' => 1800,
            'is_current' => true,
        ]);

        $pastTimestamp = Carbon::now()->subDays(5)->startOfSecond();
        TaskAssignmentLog::query()
            ->whereKey($assignmentLog->id)
            ->update(['updated_at' => $pastTimestamp]);

        TaskTimeLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'task_assignment_log_id' => $assignmentLog->id,
            'started_at' => Carbon::now()->subHours(2),
            'ended_at' => Carbon::now()->subHours(2)->addMinutes(30),
            'duration_seconds' => 1800,
            'is_running' => false,
            'is_approved' => true,
        ]);

        $this->artisan('task-assignment-logs:recalculate-worked-time')
            ->assertExitCode(0);

        $assignmentLog->refresh();
        $this->assertSame(1800, $assignmentLog->worked_time_seconds);
        $this->assertTrue($assignmentLog->updated_at->equalTo($pastTimestamp));
    }

    public function test_dry_run_does_not_modify_database_records(): void
    {
        $user = User::factory()->create();
        $task = $this->createTask($user);

        $assignmentLog = TaskAssignmentLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'assigned_from' => Carbon::now()->subDays(1),
            'worked_time_seconds' => 500,
            'is_current' => true,
        ]);

        TaskTimeLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'task_assignment_log_id' => $assignmentLog->id,
            'started_at' => Carbon::now()->subHours(2),
            'ended_at' => Carbon::now()->subHour(),
            'duration_seconds' => 3600,
            'is_running' => false,
            'is_approved' => true,
        ]);

        $this->artisan('task-assignment-logs:recalculate-worked-time --dry-run')
            ->expectsOutputToContain('Running in dry-run mode. No database records will be modified.')
            ->expectsOutputToContain('Dry-run summary:')
            ->assertExitCode(0);

        $assignmentLog->refresh();
        $this->assertSame(500, $assignmentLog->worked_time_seconds);
    }

    public function test_running_command_multiple_times_is_idempotent(): void
    {
        $user = User::factory()->create();
        $task = $this->createTask($user);

        $assignmentLog = TaskAssignmentLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'assigned_from' => Carbon::now()->subDays(1),
            'worked_time_seconds' => 100,
            'is_current' => true,
        ]);

        TaskTimeLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'task_assignment_log_id' => $assignmentLog->id,
            'started_at' => Carbon::now()->subHours(2),
            'ended_at' => Carbon::now()->subHour(),
            'duration_seconds' => 3600,
            'is_running' => false,
            'is_approved' => true,
        ]);

        $this->artisan('task-assignment-logs:recalculate-worked-time')
            ->assertExitCode(0);

        $assignmentLog->refresh();
        $this->assertSame(3600, $assignmentLog->worked_time_seconds);

        $this->artisan('task-assignment-logs:recalculate-worked-time')
            ->assertExitCode(0);

        $assignmentLog->refresh();
        $this->assertSame(3600, $assignmentLog->worked_time_seconds);
    }
}
