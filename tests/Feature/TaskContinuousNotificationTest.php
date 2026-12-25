<?php

namespace Tests\Feature;

use App\Mail\TaskContinuousRunningAlertMail;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskContinuousNotification;
use App\Models\TaskStatus;
use App\Models\TaskTimeLog;
use App\Models\User;
use App\Models\UserDetail;
use App\Services\NotificationThemeService;
use App\Services\TaskContinuousNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TaskContinuousNotificationTest extends TestCase
{
    use RefreshDatabase;

    private TaskContinuousNotificationService $service;

    private TaskStatus $activeStatus;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(TaskContinuousNotificationService::class);
        Config::set('constants.task_continuous_notification_min', 120);
        Config::set('constants.timezone', 'UTC');

        $this->project = Project::factory()->create([
            'name' => 'Apollo PMS',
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

    private function createEmployee(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'is_active' => true,
            'delete_status' => false,
            'is_super_admin' => false,
        ], $attributes));
    }

    private function createTask(User $assignee, ?string $name = null): Task
    {
        return Task::create([
            'project_id' => $this->project->id,
            'name' => $name ?? 'Task ' . random_int(100, 999),
            'code' => 'TSK-' . random_int(1000, 9999),
            'status_id' => $this->activeStatus->id,
            'current_assignee_id' => $assignee->id,
            'request_status' => Task::REQUEST_APPROVED,
            'actual_time_seconds' => 0,
        ]);
    }

    private function createTimeLog(
        User $user,
        Task $task,
        Carbon $startedAt,
        ?Carbon $endedAt = null,
        bool $isRunning = false
    ): TaskTimeLog {
        $duration = $endedAt ? max(0, $startedAt->diffInSeconds($endedAt)) : 0;

        return TaskTimeLog::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'duration_seconds' => $duration,
            'is_running' => $isRunning,
            'is_approved' => true,
        ]);
    }

    public function test_duration_below_threshold_does_not_send_notification(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:00:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee);
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(119), null, true);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(1, $summary['checked_count']);
        $this->assertSame(0, $summary['sent_count']);
        Mail::assertNothingSent();
        $this->assertDatabaseCount('task_continuous_notifications', 0);

        Carbon::setTestNow();
    }

    public function test_duration_exactly_equal_to_threshold_does_not_send_notification(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:00:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee);
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(120), null, true);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(0, $summary['sent_count']);
        Mail::assertNothingSent();

        Carbon::setTestNow();
    }

    public function test_duration_exceeding_threshold_sends_notification(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:05:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee(['email' => 'emp@example.com']);
        $task = $this->createTask($employee, 'Build Notification Service');
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(121), null, true);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(1, $summary['sent_count']);
        Mail::assertSent(TaskContinuousRunningAlertMail::class, function (TaskContinuousRunningAlertMail $mail) use ($employee) {
            return $mail->hasTo($employee->email) && $mail->continuousSeconds === 121 * 60;
        });

        Carbon::setTestNow();
    }

    public function test_multiple_consecutive_tasks_and_task_switching_do_not_reset_session(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:30:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task1 = $this->createTask($employee, 'Task One');
        $task2 = $this->createTask($employee, 'Task Two');
        $task3 = $this->createTask($employee, 'Task Three');

        // Total: 50m + 45m + 30m = 125m (> 120m) with 0-2s switch gaps
        $t0 = $now->copy()->subMinutes(125);
        $this->createTimeLog($employee, $task1, $t0, $t0->copy()->addMinutes(50), false);
        $this->createTimeLog($employee, $task2, $t0->copy()->addMinutes(50)->addSecond(), $t0->copy()->addMinutes(95), false);
        $this->createTimeLog($employee, $task3, $t0->copy()->addMinutes(95)->addSeconds(2), null, true);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(1, $summary['sent_count']);
        Mail::assertSent(TaskContinuousRunningAlertMail::class, function (TaskContinuousRunningAlertMail $mail) use ($task3) {
            return $mail->taskName === $task3->name
                && $mail->continuousSeconds >= (124 * 60);
        });

        Carbon::setTestNow();
    }

    public function test_valid_break_resets_session_and_excludes_break_duration(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 14:00:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task1 = $this->createTask($employee, 'Morning Task');
        $task2 = $this->createTask($employee, 'Afternoon Task');

        // Morning: 100 mins, then 20 min break, then Afternoon: 90 mins (total 190m, but current session is 90m < 120m)
        $this->createTimeLog($employee, $task1, $now->copy()->subMinutes(210), $now->copy()->subMinutes(110), false);
        $this->createTimeLog($employee, $task2, $now->copy()->subMinutes(90), null, true);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(0, $summary['sent_count']);
        Mail::assertNothingSent();

        Carbon::setTestNow();
    }

    public function test_notification_already_sent_for_current_session_is_not_duplicated(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 13:00:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task1 = $this->createTask($employee, 'Initial Task');
        $task2 = $this->createTask($employee, 'Switched Task');

        $sessionStart = $now->copy()->subMinutes(130);
        $this->createTimeLog($employee, $task1, $sessionStart, null, true);

        $first = $this->service->processContinuousRunningAlerts($now);
        $this->assertSame(1, $first['sent_count']);

        // Advance time to 180 mins and switch task without break -> still same session
        $later = $now->copy()->addMinutes(50);
        Carbon::setTestNow($later);
        TaskTimeLog::where('user_id', $employee->id)->update([
            'ended_at' => $later->copy()->subMinutes(10),
            'duration_seconds' => 170 * 60,
            'is_running' => false,
        ]);
        $this->createTimeLog($employee, $task2, $later->copy()->subMinutes(10), null, true);

        $second = $this->service->processContinuousRunningAlerts($later);
        $this->assertSame(0, $second['sent_count']);
        Mail::assertSentCount(1);

        Carbon::setTestNow();
    }

    public function test_new_working_session_after_break_triggers_new_notification(): void
    {
        Mail::fake();

        $t1 = Carbon::parse('2026-12-25 11:00:00', 'UTC');
        Carbon::setTestNow($t1);

        $employee = $this->createEmployee();
        $task1 = $this->createTask($employee, 'Session 1 Task');
        $log1 = $this->createTimeLog($employee, $task1, $t1->copy()->subMinutes(125), null, true);

        $this->assertSame(1, $this->service->processContinuousRunningAlerts($t1)['sent_count']);

        // Employee stops task and takes a 30-minute break
        $log1->update([
            'ended_at' => $t1->copy(),
            'duration_seconds' => 125 * 60,
            'is_running' => false,
        ]);

        // Starts a new session and exceeds threshold again
        $t2 = $t1->copy()->addMinutes(30)->addMinutes(125);
        Carbon::setTestNow($t2);

        $task2 = $this->createTask($employee, 'Session 2 Task');
        $this->createTimeLog($employee, $task2, $t1->copy()->addMinutes(30), null, true);

        $this->assertSame(1, $this->service->processContinuousRunningAlerts($t2)['sent_count']);
        Mail::assertSentCount(2);
        $this->assertDatabaseCount('task_continuous_notifications', 2);

        Carbon::setTestNow();
    }

    public function test_employee_without_active_task_is_ignored(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 15:00:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee);
        // Closed log of 200 minutes, no running log
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(210), $now->copy()->subMinutes(10), false);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(0, $summary['checked_count']);
        $this->assertSame(0, $summary['sent_count']);
        Mail::assertNothingSent();

        Carbon::setTestNow();
    }

    public function test_employee_without_reporting_managers_receives_email_alone(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:05:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee(['email' => 'solo@example.com']);
        $task = $this->createTask($employee);
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(130), null, true);

        $this->service->processContinuousRunningAlerts($now);

        Mail::assertSent(TaskContinuousRunningAlertMail::class, function (TaskContinuousRunningAlertMail $mail) {
            return $mail->hasTo('solo@example.com') && $mail->cc === [];
        });

        Carbon::setTestNow();
    }

    public function test_multiple_reporting_managers_and_duplicate_recipient_prevention(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:05:00', 'UTC');
        Carbon::setTestNow($now);

        $reporter = $this->createEmployee(['email' => 'reporter@example.com']);
        $manager = $this->createEmployee(['email' => 'manager@example.com']);
        $employee = $this->createEmployee(['email' => 'dev@example.com']);

        UserDetail::create([
            'user_id' => $employee->id,
            'reporter_id' => $reporter->id,
            'manager_id' => $manager->id,
        ]);

        $task = $this->createTask($employee);
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(130), null, true);

        $this->service->processContinuousRunningAlerts($now);

        Mail::assertSent(TaskContinuousRunningAlertMail::class, function (TaskContinuousRunningAlertMail $mail) {
            return $mail->hasTo('dev@example.com')
                && $mail->hasCc('reporter@example.com')
                && $mail->hasCc('manager@example.com')
                && count($mail->cc) === 2;
        });

        // Verify duplicate/same-as-employee/inactive manager filtering
        Mail::fake();
        $employee2 = $this->createEmployee(['email' => 'dev2@example.com']);
        $inactiveManager = $this->createEmployee(['email' => 'inactive@example.com', 'is_active' => false]);
        UserDetail::create([
            'user_id' => $employee2->id,
            'reporter_id' => $reporter->id,
            'manager_id' => $inactiveManager->id,
        ]);
        $ccEmails = $this->service->resolveReportingManagerEmails($employee2);
        $this->assertSame(['reporter@example.com'], $ccEmails);

        // Self-as-reporter excluded
        $employee3 = $this->createEmployee(['email' => 'self@example.com']);
        UserDetail::create([
            'user_id' => $employee3->id,
            'reporter_id' => $employee3->id,
            'manager_id' => $reporter->id,
        ]);
        $this->assertSame(['reporter@example.com'], $this->service->resolveReportingManagerEmails($employee3));

        Carbon::setTestNow();
    }

    public function test_disabled_configuration_skips_processing(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:05:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee);
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(300), null, true);

        Config::set('constants.task_continuous_notification_min', 0);
        $zeroSummary = $this->service->processContinuousRunningAlerts($now);
        $this->assertFalse($zeroSummary['enabled']);
        $this->assertSame(0, $zeroSummary['sent_count']);

        Config::set('constants.task_continuous_notification_min', -15);
        $negSummary = $this->service->processContinuousRunningAlerts($now);
        $this->assertFalse($negSummary['enabled']);
        $this->assertSame(0, $negSummary['sent_count']);

        Mail::assertNothingSent();

        Carbon::setTestNow();
    }

    public function test_overnight_working_session_does_not_reset_at_midnight(): void
    {
        Mail::fake();

        // Started at 23:00 on Dec 24, checked at 01:30 on Dec 25 -> 150 mins continuous (> 120m)
        $now = Carbon::parse('2026-12-25 01:30:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee, 'Overnight Deployment');
        $this->createTimeLog($employee, $task, Carbon::parse('2026-12-24 23:00:00', 'UTC'), null, true);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(1, $summary['sent_count']);
        Mail::assertSent(TaskContinuousRunningAlertMail::class, function (TaskContinuousRunningAlertMail $mail) {
            return $mail->continuousSeconds === 150 * 60;
        });

        Carbon::setTestNow();
    }

    public function test_overlapping_task_time_logs_are_not_double_counted(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:00:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task1 = $this->createTask($employee);
        $task2 = $this->createTask($employee);

        // Log 1: 10:30 -> 11:40 (70 mins)
        // Log 2: 10:45 -> 12:00 running (75 mins)
        // Naive sum = 145 mins (> 120m), but true union is 10:30 -> 12:00 = 90 mins (< 120m)!
        $this->createTimeLog($employee, $task1, $now->copy()->subMinutes(90), $now->copy()->subMinutes(20), false);
        $this->createTimeLog($employee, $task2, $now->copy()->subMinutes(75), null, true);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(0, $summary['sent_count']);
        Mail::assertNothingSent();

        Carbon::setTestNow();
    }

    public function test_concurrent_execution_prevented_by_unique_constraint(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:30:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee);
        $sessionStart = $now->copy()->subMinutes(130);
        $this->createTimeLog($employee, $task, $sessionStart, null, true);

        // Pre-insert a claim record simulating another concurrent process
        TaskContinuousNotification::create([
            'user_id' => $employee->id,
            'notification_type' => TaskContinuousNotification::TYPE_CONTINUOUS_RUNNING_ALERT,
            'session_key' => $this->service->buildSessionKey($employee->id, $sessionStart),
            'session_started_at' => $sessionStart,
            'task_id' => $task->id,
            'continuous_seconds' => 130 * 60,
            'threshold_minutes' => 120,
            'sent_at' => null,
        ]);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(0, $summary['sent_count']);
        Mail::assertNothingSent();

        Carbon::setTestNow();
    }

    public function test_failed_dispatch_releases_claim_and_allows_retry(): void
    {
        $now = Carbon::parse('2026-12-25 12:30:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee);
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(130), null, true);

        $originalMailManager = app('mail.manager');

        Mail::shouldReceive('to')
            ->once()
            ->with($employee->email)
            ->andThrow(new \RuntimeException('SMTP connection failed'));

        $failedSummary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(0, $failedSummary['sent_count']);
        // Claim must be released so retry is possible
        $this->assertDatabaseCount('task_continuous_notifications', 0);

        // Restore mail manager and retry with working mailer
        app()->instance('mail.manager', $originalMailManager);
        Mail::clearResolvedInstance('mail.manager');
        Mail::fake();
        $retrySummary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(1, $retrySummary['sent_count']);
        $this->assertDatabaseCount('task_continuous_notifications', 1);
        Mail::assertSent(TaskContinuousRunningAlertMail::class, 1);

        Carbon::setTestNow();
    }

    public function test_notification_theme_and_email_template_rendering(): void
    {
        $themeService = app(NotificationThemeService::class);
        $theme = $themeService->attributesForBlade(notification: TaskContinuousRunningAlertMail::class);

        $this->assertSame('Task Management', $theme['module']);
        $this->assertSame('Extended Continuous Working Session', $theme['title']);
        $this->assertSame('⏱️', $theme['icon']);
        $this->assertSame('#EA580C', $theme['color']);
        $this->assertSame('Continuous Task Alert', $theme['subject_prefix']);

        $employee = $this->createEmployee(['name' => 'Jane Doe']);
        $task = $this->createTask($employee, 'Refactor API');

        $mailable = new TaskContinuousRunningAlertMail(
            employee: $employee,
            task: $task,
            sessionStartedAt: Carbon::parse('2026-12-25 08:00:00', 'UTC'),
            continuousSeconds: 150 * 60,
            thresholdMinutes: 120,
            actionUrl: 'https://pms.example.com/tasks/' . $task->id . '/edit',
        );

        $html = $mailable->render();

        $this->assertStringContainsString('Jane Doe', $html);
        $this->assertStringContainsString('Refactor API', $html);
        $this->assertStringContainsString('Apollo PMS', $html);
        $this->assertStringContainsString('2h 30m', $html);
        $this->assertStringContainsString('2h 00m (120 mins)', $html);
        $this->assertStringContainsString('Extended Continuous Working Session', $html);
        $this->assertStringContainsString('View Task in PMS', $html);
    }

    public function test_artisan_command_runs_successfully(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:30:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee);
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(130), null, true);

        $this->artisan('tasks:continuous-running-alert')
            ->assertExitCode(0);

        Mail::assertSent(TaskContinuousRunningAlertMail::class, 1);

        Carbon::setTestNow();
    }
}
