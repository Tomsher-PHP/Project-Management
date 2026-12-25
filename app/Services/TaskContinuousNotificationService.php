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
    /**
     * Maximum gap in seconds between consecutive TaskTimeLogs to still be
     * considered a direct task switch (e.g. TaskServices::switchTimer) rather
     * than an explicit stop/break.
     */
    public const TASK_SWITCH_TOLERANCE_SECONDS = 5;

    /**
     * Lookback window (in days) for closed task time logs when reconstructing
     * an employee's continuous working session.
     */
    private const HISTORY_LOOKBACK_DAYS = 7;

    public function getThresholdMinutes(): int
    {
        return (int) config('constants.task_continuous_notification_min', 0);
    }

    public function isEnabled(): bool
    {
        return $this->getThresholdMinutes() > 0;
    }

    /**
     * Evaluate all active employees with a currently running task and dispatch
     * continuous-running alerts where eligible.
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
        $lookbackStartUtc = $nowUtc->copy()->subDays(self::HISTORY_LOOKBACK_DAYS);

        $checkedCount = 0;
        $sentCount = 0;
        $failedCount = 0;

        User::query()
            ->active()
            ->where('delete_status', false)
            ->whereHas('taskTimeLogs', function ($query) {
                $query->where('is_running', true)
                    ->whereNull('ended_at');
            })
            ->with(['details.reporter', 'details.manager'])
            ->chunkById(100, function (Collection $employees) use ($nowUtc, $lookbackStartUtc, $thresholdMinutes, &$checkedCount, &$sentCount, &$failedCount) {
                $userIds = $employees->pluck('id')->all();

                $logsByUser = TaskTimeLog::query()
                    ->with([
                        'task:id,name,project_id',
                        'task.project:id,name',
                    ])
                    ->whereIn('user_id', $userIds)
                    ->where(function ($query) use ($lookbackStartUtc) {
                        $query->where(function ($runningQuery) {
                            $runningQuery->where('is_running', true)
                                ->whereNull('ended_at');
                        })->orWhere('started_at', '>=', $lookbackStartUtc);
                    })
                    ->orderBy('started_at')
                    ->orderBy('id')
                    ->get()
                    ->groupBy('user_id');

                foreach ($employees as $employee) {
                    $checkedCount++;

                    try {
                        $dispatched = $this->processEmployee(
                            $employee,
                            $logsByUser->get($employee->id, collect()),
                            $thresholdMinutes,
                            $nowUtc
                        );

                        if ($dispatched) {
                            $sentCount++;
                        }
                    } catch (\Throwable $e) {
                        $failedCount++;
                        Log::error('Failed processing continuous task alert for employee.', [
                            'user_id' => $employee->id,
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
     * Evaluate and dispatch notification for a single employee if eligible.
     */
    public function processEmployee(
        User $employee,
        ?Collection $preloadedLogs = null,
        ?int $thresholdMinutes = null,
        ?CarbonInterface $now = null
    ): bool {
        $thresholdMinutes ??= $this->getThresholdMinutes();

        if ($thresholdMinutes <= 0) {
            return false;
        }

        if (! $employee->is_active || $employee->delete_status) {
            return false;
        }

        if (! $this->isValidEmail($employee->email)) {
            return false;
        }

        $nowUtc = $now ? Carbon::instance($now)->utc() : Carbon::now('UTC');
        $logs = $preloadedLogs ?? $this->loadEmployeeLogs($employee->id, $nowUtc);

        $session = $this->calculateContinuousSession($logs, $nowUtc);

        if ($session === null) {
            return false;
        }

        $thresholdSeconds = $thresholdMinutes * 60;

        if ($session['continuous_seconds'] <= $thresholdSeconds) {
            return false;
        }

        // Revalidate live running state right before dispatching to avoid stale chunk data.
        if (! $this->hasActiveRunningTask($employee->id)) {
            return false;
        }

        $sessionKey = $this->buildSessionKey($employee->id, $session['session_started_at']);

        if ($this->hasAlreadySentNotification($employee->id, $sessionKey)) {
            return false;
        }

        return $this->claimAndDispatch($employee, $session, $sessionKey, $thresholdMinutes);
    }

    /**
     * Calculate the active continuous working session for an employee.
     *
     * Returns null when the employee has no actively running task.
     *
     * @return array{
     *     session_started_at: Carbon,
     *     continuous_seconds: int,
     *     running_log: TaskTimeLog,
     *     task: ?Task
     * }|null
     */
    public function calculateContinuousSession(Collection $logs, ?CarbonInterface $now = null): ?array
    {
        $nowUtc = $now ? Carbon::instance($now)->utc() : Carbon::now('UTC');

        $runningLogs = $logs
            ->filter(fn (TaskTimeLog $log) => $log->is_running && $log->ended_at === null && $log->started_at !== null)
            ->sortByDesc(fn (TaskTimeLog $log) => [$log->started_at->getTimestamp(), $log->id])
            ->values();

        if ($runningLogs->isEmpty()) {
            return null;
        }

        /** @var TaskTimeLog $primaryRunningLog */
        $primaryRunningLog = $runningLogs->first();

        $intervals = $logs
            ->filter(fn (TaskTimeLog $log) => $log->started_at !== null)
            ->map(function (TaskTimeLog $log) use ($nowUtc) {
                $startTs = $log->started_at->copy()->utc()->getTimestamp();
                $endTs = ($log->is_running && $log->ended_at === null)
                    ? $nowUtc->getTimestamp()
                    : ($log->ended_at ? $log->ended_at->copy()->utc()->getTimestamp() : $startTs);

                if ($endTs < $startTs) {
                    return null;
                }

                return [
                    'start' => $startTs,
                    'end' => $endTs,
                    'is_running' => $log->is_running && $log->ended_at === null,
                ];
            })
            ->filter()
            ->sort(function (array $a, array $b) {
                if ($a['start'] !== $b['start']) {
                    return $a['start'] <=> $b['start'];
                }

                return $a['end'] <=> $b['end'];
            })
            ->values();

        if ($intervals->isEmpty()) {
            return null;
        }

        // Group intervals into continuous sessions separated by gaps > TASK_SWITCH_TOLERANCE_SECONDS,
        // merging overlapping intervals so overlapping logs are never double-counted.
        $sessions = [];
        $currentSession = null;

        foreach ($intervals as $interval) {
            if ($currentSession === null) {
                $currentSession = [
                    'session_start' => $interval['start'],
                    'last_end' => $interval['end'],
                    'merged_intervals' => [['start' => $interval['start'], 'end' => $interval['end']]],
                    'has_running' => $interval['is_running'],
                ];
                continue;
            }

            if ($interval['start'] <= ($currentSession['last_end'] + self::TASK_SWITCH_TOLERANCE_SECONDS)) {
                $lastIdx = count($currentSession['merged_intervals']) - 1;
                $lastMerged = $currentSession['merged_intervals'][$lastIdx];

                if ($interval['start'] <= $lastMerged['end']) {
                    // Overlapping or contiguous: extend union end without double-counting
                    $currentSession['merged_intervals'][$lastIdx]['end'] = max($lastMerged['end'], $interval['end']);
                } else {
                    // Direct switch within tolerance: append non-overlapping worked interval
                    $currentSession['merged_intervals'][] = [
                        'start' => $interval['start'],
                        'end' => $interval['end'],
                    ];
                }

                $currentSession['last_end'] = max($currentSession['last_end'], $interval['end']);
                $currentSession['has_running'] = $currentSession['has_running'] || $interval['is_running'];
            } else {
                $sessions[] = $currentSession;
                $currentSession = [
                    'session_start' => $interval['start'],
                    'last_end' => $interval['end'],
                    'merged_intervals' => [['start' => $interval['start'], 'end' => $interval['end']]],
                    'has_running' => $interval['is_running'],
                ];
            }
        }

        if ($currentSession !== null) {
            $sessions[] = $currentSession;
        }

        $activeSession = collect($sessions)
            ->reverse()
            ->first(fn (array $session) => $session['has_running'] === true);

        if ($activeSession === null) {
            return null;
        }

        $continuousSeconds = (int) collect($activeSession['merged_intervals'])
            ->sum(fn (array $merged) => max(0, $merged['end'] - $merged['start']));

        return [
            'session_started_at' => Carbon::createFromTimestampUTC($activeSession['session_start']),
            'continuous_seconds' => $continuousSeconds,
            'running_log' => $primaryRunningLog,
            'task' => $primaryRunningLog->task,
        ];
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

    public function buildSessionKey(int $userId, CarbonInterface $sessionStartedAt): string
    {
        return hash('sha256', $userId . '|' . $sessionStartedAt->copy()->utc()->toIso8601String());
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
        array $session,
        string $sessionKey,
        int $thresholdMinutes
    ): bool {
        try {
            $notificationRecord = TaskContinuousNotification::create([
                'user_id' => $employee->id,
                'notification_type' => TaskContinuousNotification::TYPE_CONTINUOUS_RUNNING_ALERT,
                'session_key' => $sessionKey,
                'session_started_at' => $session['session_started_at'],
                'task_id' => $session['task']?->id,
                'task_time_log_id' => $session['running_log']->id,
                'continuous_seconds' => $session['continuous_seconds'],
                'threshold_minutes' => $thresholdMinutes,
                'sent_at' => null,
            ]);
        } catch (QueryException $e) {
            // Another concurrent execution already claimed this session.
            return false;
        }

        try {
            $ccEmails = $this->resolveReportingManagerEmails($employee);
            $actionUrl = $this->resolveTaskUrl($session['task']);

            $timezone = AppServiceProvider::getTimezone();
            $sessionStartedInAppTz = $session['session_started_at']->copy()->timezone($timezone);

            $mailable = new TaskContinuousRunningAlertMail(
                employee: $employee,
                task: $session['task'],
                sessionStartedAt: $sessionStartedInAppTz,
                continuousSeconds: $session['continuous_seconds'],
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
                'task_id' => $session['task']?->id,
                'session_key' => $sessionKey,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function loadEmployeeLogs(int $userId, Carbon $nowUtc): Collection
    {
        $lookbackStartUtc = $nowUtc->copy()->subDays(self::HISTORY_LOOKBACK_DAYS);

        return TaskTimeLog::query()
            ->with([
                'task:id,name,project_id',
                'task.project:id,name',
            ])
            ->where('user_id', $userId)
            ->where(function ($query) use ($lookbackStartUtc) {
                $query->where(function ($runningQuery) {
                    $runningQuery->where('is_running', true)
                        ->whereNull('ended_at');
                })->orWhere('started_at', '>=', $lookbackStartUtc);
            })
            ->orderBy('started_at')
            ->orderBy('id')
            ->get();
    }

    private function hasActiveRunningTask(int $userId): bool
    {
        return TaskTimeLog::query()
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
