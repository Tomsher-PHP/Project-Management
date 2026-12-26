<?php

namespace App\Services;

use App\Mail\TaskContinuousRunningAlertMail;
use App\Models\Task;
use App\Models\TaskContinuousNotification;
use App\Models\TaskTimeLog;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

class TaskContinuousNotificationService
{
    public function getThresholdMinutes(): int
    {
        return (int) config('constants.task_continuous_notification_min', 0);
    }

    public function isEnabled(): bool
    {
        return $this->getThresholdMinutes() > 0;
    }

    /**
     * Evaluate all individual active TaskTimeLog entries for active, non-deleted
     * employees and dispatch alerts for timers exceeding the configured threshold.
     *
     * @return array{enabled: bool, threshold_minutes: int, checked_count: int, sent_count: int, failed_count: int}
     */
    public function processContinuousRunningAlerts(?CarbonInterface $now = null): array
    {
        $thresholdMinutes = $this->getThresholdMinutes();

        if ($thresholdMinutes <= 0) {
            return [
                'enabled' => false,
                'threshold_minutes' => $thresholdMinutes,
                'checked_count' => 0,
                'sent_count' => 0,
                'failed_count' => 0,
            ];
        }

        $nowUtc = $now ? Carbon::instance($now)->utc() : Carbon::now('UTC');

        $checkedCount = 0;
        $sentCount = 0;
        $failedCount = 0;

        TaskTimeLog::query()
            ->where('is_running', true)
            ->whereNull('ended_at')
            ->whereNotNull('started_at')
            ->whereHas('user', function ($query) {
                $query->where('is_active', true)
                    ->where('delete_status', false);
            })
            ->with([
                'user:id,name,email,is_active,delete_status',
                'user.details.reporter',
                'user.details.manager',
                'task:id,name,code,project_id',
                'task.project:id,name',
            ])
            ->chunkById(100, function (Collection $timeLogs) use ($nowUtc, $thresholdMinutes, &$checkedCount, &$sentCount, &$failedCount) {
                /** @var TaskTimeLog $timeLog */
                foreach ($timeLogs as $timeLog) {
                    $checkedCount++;

                    try {
                        $dispatched = $this->processActiveTimeLog($timeLog, $thresholdMinutes, $nowUtc);

                        if ($dispatched) {
                            $sentCount++;
                        }
                    } catch (\Throwable $e) {
                        $failedCount++;
                        Log::error('Failed processing continuous task timer alert.', [
                            'task_time_log_id' => $timeLog->id,
                            'user_id' => $timeLog->user_id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        return [
            'enabled' => true,
            'threshold_minutes' => $thresholdMinutes,
            'checked_count' => $checkedCount,
            'sent_count' => $sentCount,
            'failed_count' => $failedCount,
        ];
    }

    /**
     * Evaluate and dispatch notification for a single active TaskTimeLog.
     */
    public function processActiveTimeLog(
        TaskTimeLog $timeLog,
        ?int $thresholdMinutes = null,
        ?CarbonInterface $now = null
    ): bool {
        $thresholdMinutes ??= $this->getThresholdMinutes();

        if ($thresholdMinutes <= 0) {
            return false;
        }

        if (! $timeLog->is_running || $timeLog->ended_at !== null || $timeLog->started_at === null) {
            return false;
        }

        $employee = $timeLog->user;

        if (! $employee || ! $employee->is_active || $employee->delete_status) {
            return false;
        }

        if (! $this->isValidEmail($employee->email)) {
            return false;
        }

        $nowUtc = $now ? Carbon::instance($now)->utc() : Carbon::now('UTC');
        $startedAtUtc = $timeLog->started_at->copy()->utc();
        $elapsedSeconds = max(0, $nowUtc->getTimestamp() - $startedAtUtc->getTimestamp());

        if ($elapsedSeconds <= ($thresholdMinutes * 60)) {
            return false;
        }

        // Revalidate that this exact TaskTimeLog is still actively running before sending.
        if (! $this->isTimeLogStillRunning($timeLog->id, $employee->id)) {
            return false;
        }

        $sessionKey = $this->buildSessionKey($timeLog->id);

        if ($this->hasAlreadySentNotification($employee->id, $sessionKey)) {
            return false;
        }

        return $this->claimAndDispatch($employee, $timeLog, $startedAtUtc, $elapsedSeconds, $sessionKey, $thresholdMinutes);
    }

    /**
     * Resolve eligible reporting manager CC email addresses for an employee.
     *
     * @return array<int, string>
     */
    public function resolveReportingManagerEmails(User $employee): array
    {
        $employee->loadMissing(['details.reporter', 'details.manager']);

        $employeeEmailNormalized = strtolower(trim((string) $employee->email));

        $candidates = collect([
            $employee->details?->reporter,
            $employee->details?->manager,
        ])->filter();

        $emails = [];
        $seen = [];

        foreach ($candidates as $manager) {
            if (! $manager instanceof User) {
                continue;
            }

            if (! $manager->is_active || $manager->delete_status) {
                continue;
            }

            $email = trim((string) $manager->email);
            if (! $this->isValidEmail($email)) {
                continue;
            }

            $normalized = strtolower($email);
            if ($normalized === $employeeEmailNormalized || isset($seen[$normalized])) {
                continue;
            }

            $seen[$normalized] = true;
            $emails[] = $email;
        }

        return $emails;
    }

    public function buildSessionKey(int $taskTimeLogId): string
    {
        return 'task_time_log:' . $taskTimeLogId;
    }

    public function hasAlreadySentNotification(int $userId, string $sessionKey): bool
    {
        return TaskContinuousNotification::query()
            ->where('user_id', $userId)
            ->where('notification_type', TaskContinuousNotification::TYPE_CONTINUOUS_RUNNING_ALERT)
            ->where('session_key', $sessionKey)
            ->exists();
    }

    private function claimAndDispatch(
        User $employee,
        TaskTimeLog $timeLog,
        Carbon $startedAtUtc,
        int $elapsedSeconds,
        string $sessionKey,
        int $thresholdMinutes
    ): bool {
        $task = $timeLog->task;

        try {
            $notificationRecord = TaskContinuousNotification::create([
                'user_id' => $employee->id,
                'notification_type' => TaskContinuousNotification::TYPE_CONTINUOUS_RUNNING_ALERT,
                'session_key' => $sessionKey,
                'session_started_at' => $startedAtUtc,
                'task_id' => $task?->id ?? $timeLog->task_id,
                'task_time_log_id' => $timeLog->id,
                'continuous_seconds' => $elapsedSeconds,
                'threshold_minutes' => $thresholdMinutes,
                'sent_at' => null,
            ]);
        } catch (QueryException $e) {
            // Another concurrent execution already claimed this time log.
            return false;
        }

        try {
            $ccEmails = $this->resolveReportingManagerEmails($employee);
            $actionUrl = $this->resolveTaskUrl($task);

            $timezone = AppServiceProvider::getTimezone();
            $startedInAppTz = $startedAtUtc->copy()->timezone($timezone);

            $mailable = new TaskContinuousRunningAlertMail(
                employee: $employee,
                task: $task,
                sessionStartedAt: $startedInAppTz,
                continuousSeconds: $elapsedSeconds,
                thresholdMinutes: $thresholdMinutes,
                actionUrl: $actionUrl,
            );

            $pendingMail = Mail::to($employee->email);
            if ($ccEmails !== []) {
                $pendingMail->cc($ccEmails);
            }

            $pendingMail->send($mailable);

            $notificationRecord->update([
                'sent_at' => Carbon::now('UTC'),
            ]);

            return true;
        } catch (\Throwable $e) {
            // Release claim so a subsequent run can retry without leaving a stale lock.
            $notificationRecord->delete();

            Log::error('Failed to send TaskContinuousRunningAlertMail.', [
                'user_id' => $employee->id,
                'task_id' => $task?->id ?? $timeLog->task_id,
                'task_time_log_id' => $timeLog->id,
                'session_key' => $sessionKey,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function isTimeLogStillRunning(int $taskTimeLogId, int $userId): bool
    {
        return TaskTimeLog::query()
            ->whereKey($taskTimeLogId)
            ->where('user_id', $userId)
            ->where('is_running', true)
            ->whereNull('ended_at')
            ->exists();
    }

    private function resolveTaskUrl(?Task $task): ?string
    {
        if ($task && Route::has('tasks.edit')) {
            return route('tasks.edit', $task->id);
        }

        if (Route::has('tasks.index')) {
            return route('tasks.index');
        }

        return null;
    }

    private function isValidEmail(?string $email): bool
    {
        $trimmed = trim((string) $email);

        return $trimmed !== '' && filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false;
    }
}
