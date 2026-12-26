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
        Config::set('constants.task_continuous_notification_min', 240);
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

    private function createTask(User $assignee, ?string $name = null, ?string $code = null): Task
    {
        return Task::create([
            'project_id' => $this->project->id,
            'name' => $name ?? 'Task ' . random_int(100, 999),
            'code' => $code ?? 'TSK-' . random_int(1000, 9999),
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

    public function test_single_task_running_for_239_minutes_sends_no_notification(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:00:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee);
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(239), null, true);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(1, $summary['checked_count']);
        $this->assertSame(0, $summary['sent_count']);
        Mail::assertNothingSent();
        $this->assertDatabaseCount('task_continuous_notifications', 0);

        Carbon::setTestNow();
    }

    public function test_single_task_running_for_exactly_240_minutes_sends_no_notification(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:00:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee);
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(240), null, true);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(0, $summary['sent_count']);
        Mail::assertNothingSent();

        Carbon::setTestNow();
    }

    public function test_single_task_running_for_241_minutes_sends_notification(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:05:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee(['email' => 'emp@example.com']);
        $task = $this->createTask($employee, 'Build Notification Service', 'TSK-2410');
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(241), null, true);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(1, $summary['sent_count']);
        Mail::assertSent(TaskContinuousRunningAlertMail::class, function (TaskContinuousRunningAlertMail $mail) use ($employee) {
            return $mail->hasTo($employee->email)
                && $mail->continuousSeconds === 241 * 60
                && $mail->taskCode === 'TSK-2410';
        });

        Carbon::setTestNow();
    }

    public function test_switching_from_task_a_120_min_to_task_b_130_min_sends_no_notification(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 14:30:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $taskA = $this->createTask($employee, 'Task A');
        $taskB = $this->createTask($employee, 'Task B');

        $t0 = $now->copy()->subMinutes(250);
        $this->createTimeLog($employee, $taskA, $t0, $t0->copy()->addMinutes(120), false);
        $this->createTimeLog($employee, $taskB, $t0->copy()->addMinutes(120), null, true);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(0, $summary['sent_count']);
        Mail::assertNothingSent();

        Carbon::setTestNow();
    }

    public function test_switching_from_task_a_230_min_to_task_b_20_min_sends_no_notification(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 14:30:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $taskA = $this->createTask($employee, 'Task A');
        $taskB = $this->createTask($employee, 'Task B');

        $t0 = $now->copy()->subMinutes(250);
        $this->createTimeLog($employee, $taskA, $t0, $t0->copy()->addMinutes(230), false);
        $this->createTimeLog($employee, $taskB, $t0->copy()->addMinutes(230), null, true);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(0, $summary['sent_count']);
        Mail::assertNothingSent();

        Carbon::setTestNow();
    }

    public function test_task_timer_running_overnight_beyond_threshold_sends_notification(): void
    {
        Mail::fake();

        // Started at 22:00 on Dec 24, checked at 02:15 on Dec 25 -> 255 mins (> 240m)
        $now = Carbon::parse('2026-12-25 02:15:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee, 'Overnight Deployment');
        $this->createTimeLog($employee, $task, Carbon::parse('2026-12-24 22:00:00', 'UTC'), null, true);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(1, $summary['sent_count']);
        Mail::assertSent(TaskContinuousRunningAlertMail::class, function (TaskContinuousRunningAlertMail $mail) {
            return $mail->continuousSeconds === 255 * 60;
        });

        Carbon::setTestNow();
    }

    public function test_same_timer_already_notified_does_not_duplicate(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 13:00:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee, 'Forgotten Timer Task');
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(250), null, true);

        $first = $this->service->processContinuousRunningAlerts($now);
        $this->assertSame(1, $first['sent_count']);

        $later = $now->copy()->addMinutes(30);
        Carbon::setTestNow($later);

        $second = $this->service->processContinuousRunningAlerts($later);
        $this->assertSame(0, $second['sent_count']);
        Mail::assertSentCount(1);

        Carbon::setTestNow();
    }

    public function test_task_stopped_before_cron_execution_sends_no_notification(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 15:00:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee);
        // Closed log of 300 minutes, no running log
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(310), $now->copy()->subMinutes(10), false);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(0, $summary['checked_count']);
        $this->assertSame(0, $summary['sent_count']);
        Mail::assertNothingSent();

        Carbon::setTestNow();
    }

    public function test_same_task_stopped_and_restarted_creates_new_timer_session_and_notifies_when_exceeded(): void
    {
        Mail::fake();

        $t1 = Carbon::parse('2026-12-25 13:00:00', 'UTC');
        Carbon::setTestNow($t1);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee, 'Repeated Task');
        $log1 = $this->createTimeLog($employee, $task, $t1->copy()->subMinutes(250), null, true);

        $this->assertSame(1, $this->service->processContinuousRunningAlerts($t1)['sent_count']);

        // Stop the first timer
        $log1->update([
            'ended_at' => $t1->copy(),
            'duration_seconds' => 250 * 60,
            'is_running' => false,
        ]);

        // Restart the same task later and run for 100 minutes (below threshold) -> no notification
        $restartAt = $t1->copy()->addMinutes(30);
        $log2 = $this->createTimeLog($employee, $task, $restartAt, null, true);

        $t2CheckEarly = $restartAt->copy()->addMinutes(100);
        Carbon::setTestNow($t2CheckEarly);
        $this->assertSame(0, $this->service->processContinuousRunningAlerts($t2CheckEarly)['sent_count']);

        // Same restarted timer exceeds 240 minutes -> new notification sent
        $t2CheckExceeded = $restartAt->copy()->addMinutes(245);
        Carbon::setTestNow($t2CheckExceeded);
        $this->assertSame(1, $this->service->processContinuousRunningAlerts($t2CheckExceeded)['sent_count']);

        Mail::assertSentCount(2);
        $this->assertDatabaseCount('task_continuous_notifications', 2);
        $this->assertDatabaseHas('task_continuous_notifications', [
            'task_time_log_id' => $log1->id,
            'session_key' => 'task_time_log:' . $log1->id,
        ]);
        $this->assertDatabaseHas('task_continuous_notifications', [
            'task_time_log_id' => $log2->id,
            'session_key' => 'task_time_log:' . $log2->id,
        ]);

        Carbon::setTestNow();
    }

    public function test_previous_historical_logs_exceed_threshold_but_current_timer_does_not(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 16:00:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task1 = $this->createTask($employee, 'Old Long Task');
        $task2 = $this->createTask($employee, 'Current Short Task');

        $this->createTimeLog($employee, $task1, $now->copy()->subHours(8), $now->copy()->subHours(2), false);
        $this->createTimeLog($employee, $task2, $now->copy()->subMinutes(60), null, true);

        $summary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(0, $summary['sent_count']);
        Mail::assertNothingSent();

        Carbon::setTestNow();
    }

    public function test_timer_stopped_or_switched_during_processing_does_not_send_for_stopped_timer(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 16:00:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee);
        $staleLog = $this->createTimeLog($employee, $task, $now->copy()->subMinutes(260), null, true);

        // Load model with relations as chunked query would
        $loadedLog = TaskTimeLog::with(['user.details.reporter', 'user.details.manager', 'task.project'])
            ->findOrFail($staleLog->id);

        // Simulate user stopping/switching the timer in DB before processActiveTimeLog dispatches
        $staleLog->update([
            'ended_at' => $now->copy(),
            'duration_seconds' => 260 * 60,
            'is_running' => false,
        ]);

        $sent = $this->service->processActiveTimeLog($loadedLog, 240, $now);

        $this->assertFalse($sent);
        Mail::assertNothingSent();
        $this->assertDatabaseCount('task_continuous_notifications', 0);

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

    public function test_employee_without_reporting_managers_receives_email_alone(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:05:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee(['email' => 'solo@example.com']);
        $task = $this->createTask($employee);
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(250), null, true);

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
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(250), null, true);

        $this->service->processContinuousRunningAlerts($now);

        Mail::assertSent(TaskContinuousRunningAlertMail::class, function (TaskContinuousRunningAlertMail $mail) {
            return $mail->hasTo('dev@example.com')
                && $mail->hasCc('reporter@example.com')
                && $mail->hasCc('manager@example.com')
                && count($mail->cc) === 2;
        });

        // Verify inactive manager and self-as-reporter filtering
        $employee2 = $this->createEmployee(['email' => 'dev2@example.com']);
        $inactiveManager = $this->createEmployee(['email' => 'inactive@example.com', 'is_active' => false]);
        UserDetail::create([
            'user_id' => $employee2->id,
            'reporter_id' => $reporter->id,
            'manager_id' => $inactiveManager->id,
        ]);
        $this->assertSame(['reporter@example.com'], $this->service->resolveReportingManagerEmails($employee2));

        $employee3 = $this->createEmployee(['email' => 'self@example.com']);
        UserDetail::create([
            'user_id' => $employee3->id,
            'reporter_id' => $employee3->id,
            'manager_id' => $reporter->id,
        ]);
        $this->assertSame(['reporter@example.com'], $this->service->resolveReportingManagerEmails($employee3));

        Carbon::setTestNow();
    }

    public function test_concurrent_execution_prevented_by_unique_constraint(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:30:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee);
        $sessionStart = $now->copy()->subMinutes(250);
        $timeLog = $this->createTimeLog($employee, $task, $sessionStart, null, true);

        // Pre-insert a claim record simulating another concurrent process
        TaskContinuousNotification::create([
            'user_id' => $employee->id,
            'notification_type' => TaskContinuousNotification::TYPE_CONTINUOUS_RUNNING_ALERT,
            'session_key' => $this->service->buildSessionKey($timeLog->id),
            'session_started_at' => $sessionStart,
            'task_id' => $task->id,
            'task_time_log_id' => $timeLog->id,
            'continuous_seconds' => 250 * 60,
            'threshold_minutes' => 240,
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
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(250), null, true);

        $originalMailManager = app('mail.manager');

        Mail::shouldReceive('to')
            ->once()
            ->with($employee->email)
            ->andThrow(new \RuntimeException('SMTP connection failed'));

        $failedSummary = $this->service->processContinuousRunningAlerts($now);

        $this->assertSame(0, $failedSummary['sent_count']);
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
        $this->assertSame('Extended Task Timer Alert', $theme['title']);
        $this->assertSame('⏱️', $theme['icon']);
        $this->assertSame('#EA580C', $theme['color']);
        $this->assertSame('#FFF7ED', $theme['background_color']);
        $this->assertSame('Continuous Task Timer Alert', $theme['subject_prefix']);
        $this->assertTrue($theme['action_required']);

        $employee = $this->createEmployee(['name' => 'Jane Doe']);
        $task = $this->createTask($employee, 'Refactor API', 'TSK-777');

        $mailable = new TaskContinuousRunningAlertMail(
            employee: $employee,
            task: $task,
            sessionStartedAt: Carbon::parse('2026-12-25 08:00:00', 'UTC'),
            continuousSeconds: 255 * 60,
            thresholdMinutes: 240,
            actionUrl: 'https://pms.example.com/tasks/' . $task->id . '/edit',
        );

        $subject = $mailable->envelope()->subject;
        $this->assertStringContainsString('⏱️', $subject);
        $this->assertStringContainsString('Continuous Task Timer Alert', $subject);
        $this->assertStringContainsString('Jane Doe', $subject);

        $html = $mailable->render();

        $this->assertStringContainsString('Extended Task Timer Alert', $html);
        $this->assertStringContainsString('Hi Jane Doe,', $html);
        $this->assertStringContainsString('Refactor API', $html);
        $this->assertStringContainsString('TSK-777', $html);
        $this->assertStringContainsString('Apollo PMS', $html);
        $this->assertStringContainsString('4h 15m', $html);
        $this->assertStringContainsString('4h 00m (240 mins)', $html);
        $this->assertStringContainsString('Running Task Details', $html);
        $this->assertStringContainsString('Action Required', $html);
        $this->assertStringContainsString('View Running Task', $html);
        $this->assertStringContainsString('maintain accurate task time records', $html);
    }

    public function test_artisan_command_runs_successfully(): void
    {
        Mail::fake();

        $now = Carbon::parse('2026-12-25 12:30:00', 'UTC');
        Carbon::setTestNow($now);

        $employee = $this->createEmployee();
        $task = $this->createTask($employee);
        $this->createTimeLog($employee, $task, $now->copy()->subMinutes(250), null, true);

        $this->artisan('tasks:continuous-running-alert')
            ->assertExitCode(0);

        Mail::assertSent(TaskContinuousRunningAlertMail::class, 1);

        Carbon::setTestNow();
    }
}
