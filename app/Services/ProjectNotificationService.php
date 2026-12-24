<?php

namespace App\Services;

use App\Models\HostingServiceStatus;
use App\Models\Project;
use App\Models\ProjectHostingRecord;
use App\Models\ProjectNotificationDefault;
use App\Models\ProjectNotificationLog;
use App\Models\ProjectNotificationSetting;
use App\Models\ProjectNotificationSettingUser;
use App\Models\ProjectTimeline;
use App\Models\User;
use App\Notifications\ProjectNotification;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class ProjectNotificationService
{
    /**
     * Process timeline ending soon notifications based on global settings.
     */
    public function processTimelineEndingSoon(): void
    {
        $setting = ProjectNotificationSetting::with(['days', 'users', 'emailRecipients'])
            ->where('notification_type', ProjectNotificationSetting::NOTIFICATION_TYPE_TIMELINE_ENDING_SOON)
            ->first();

        // 1. Requirements: Send nothing when the setting does not exist or is disabled
        if (! $setting || ! $setting->is_enabled) {
            return;
        }

        // 2. Retrieve all configured days_before values, normalize to positive integers, unique
        $configuredDays = $setting->days
            ->pluck('days_before')
            ->map(fn ($day) => (int) $day)
            ->filter(fn ($day) => $day > 0)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        // 3. Recipients: Retrieve and deduplicate recipients (active, non-deleted users + external emails)
        $recipients = $this->getRecipients($setting);
        if ($recipients['users']->isEmpty() && empty($recipients['additional_emails'])) {
            return;
        }

        // 4. Notification Delivery Dates: Evaluate active timelines
        $today = Carbon::today(config('app.timezone'));

        // Load project defaults once to avoid queries inside the loop
        $timelineDefaults = ProjectNotificationDefault::where('setting_key', ProjectNotificationSetting::NOTIFICATION_TYPE_TIMELINE_ENDING_SOON)->get();

        // Fetch eligible active timelines with valid end dates and active projects
        $timelines = ProjectTimeline::with(['project.notificationPreferences'])
            ->where('status', ProjectTimeline::STATUS_ACTIVE)
            ->whereNotNull('end_date')
            ->whereHas('project', function ($query) {
                // Respect project scoping & soft deletion
                $query->whereNull('projects.deleted_at');
            })
            ->get();

        foreach ($timelines as $timeline) {
            $project = $timeline->project;
            if (! $project || $project->trashed()) {
                continue;
            }

            // Enforce project-level notification preferences
            if (! $this->isTimelineNotificationEnabledForProject($project, $timelineDefaults)) {
                continue;
            }

            $occasion = $this->determineDueOccasionForToday($timeline, $today, $configuredDays);

            if ($occasion !== null) {
                $this->dispatchNotificationForTimeline($timeline, $setting, $today->toDateString(), $occasion, $recipients);
            }
        }
    }

    /**
     * Check whether timeline notification is enabled for a given project.
     * Checks project_notification_preferences first. If missing, resolves via ProjectNotificationDefault policy.
     */
    protected function isTimelineNotificationEnabledForProject(Project $project, $timelineDefaults): bool
    {
        $type = ProjectNotificationSetting::NOTIFICATION_TYPE_TIMELINE_ENDING_SOON;

        $preference = $project->notificationPreferences
            ->firstWhere('notification_type', $type);

        if ($preference !== null) {
            return (bool) $preference->is_enabled;
        }

        // Policy for missing preference: resolve via ProjectNotificationDefault for timeline_ending_soon
        // 1. Try flow-specific condition matching project_flow
        $flow = $project->project_flow;
        if (! empty($flow)) {
            $matchingDefault = $timelineDefaults->first(function ($defaultRecord) use ($flow) {
                $conditions = $defaultRecord->conditions ?? [];

                return isset($conditions['project_flow']) && $conditions['project_flow'] === $flow;
            });

            if ($matchingDefault) {
                return (bool) data_get($matchingDefault->setting_value, 'is_enabled', false);
            }
        }

        // 2. Try general fallback default (conditions = [] or empty)
        $generalDefault = $timelineDefaults->first(function ($defaultRecord) {
            return empty($defaultRecord->conditions ?? []);
        });

        if ($generalDefault) {
            return (bool) data_get($generalDefault->setting_value, 'is_enabled', false);
        }

        // 3. If no matching default exists, use false
        return false;
    }

    /**
     * Process hosting expiry notifications based on global settings.
     */
    public function processHostingExpiryNotifications(): void
    {
        $setting = ProjectNotificationSetting::with(['days', 'users', 'emailRecipients'])
            ->where('notification_type', ProjectNotificationSetting::NOTIFICATION_TYPE_HOSTING_ENDING_SOON)
            ->first();

        // 1. Requirements: Send nothing when the setting does not exist or is disabled
        if (! $setting || ! $setting->is_enabled) {
            return;
        }

        // 2. Retrieve all configured days_before values, normalize to positive integers, unique
        $configuredDays = $setting->days
            ->pluck('days_before')
            ->map(fn ($day) => (int) $day)
            ->filter(fn ($day) => $day > 0)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        // 3. Recipients: Retrieve and deduplicate recipients (active, non-deleted users + external emails)
        $recipients = $this->getRecipients($setting);
        if ($recipients['users']->isEmpty() && empty($recipients['additional_emails'])) {
            return;
        }

        // 4. Date & eligible hosting records
        $today = Carbon::today(config('app.timezone'));

        // Load project defaults for hosting_ending_soon once to avoid queries inside the loop
        $hostingDefaults = ProjectNotificationDefault::where('setting_key', ProjectNotificationSetting::NOTIFICATION_TYPE_HOSTING_ENDING_SOON)->get();

        // Exclude cancelled and terminated records; must have expiry_date; project not deleted.
        $ineligibleStatusIds = HostingServiceStatus::whereIn('code', ['cancelled', 'terminated'])
            ->pluck('id');

        $hostingRecords = ProjectHostingRecord::with(['project.notificationPreferences', 'hostingProvider', 'hostingService', 'hostingServiceStatus'])
            ->whereNotNull('expiry_date')
            ->when($ineligibleStatusIds->isNotEmpty(), function ($query) use ($ineligibleStatusIds) {
                $query->whereNotIn('hosting_service_status_id', $ineligibleStatusIds);
            })
            ->whereHas('project', function ($query) {
                $query->whereNull('projects.deleted_at');
            })
            ->get();

        foreach ($hostingRecords as $record) {
            $project = $record->project;
            if (! $project || $project->trashed()) {
                continue;
            }

            // Enforce project-level notification preferences for hosting_ending_soon
            if (! $this->isHostingNotificationEnabledForProject($project, $hostingDefaults)) {
                continue;
            }

            $occasion = $this->determineHostingDueOccasionForToday($record, $today, $configuredDays);

            if ($occasion !== null) {
                $this->dispatchNotificationForHostingRecord($record, $setting, $today->toDateString(), $occasion, $recipients);
            }
        }
    }

    /**
     * Check whether hosting notification is enabled for a given project.
     * Checks project_notification_preferences first. If missing, resolves via ProjectNotificationDefault policy.
     */
    protected function isHostingNotificationEnabledForProject(Project $project, $hostingDefaults): bool
    {
        $type = ProjectNotificationSetting::NOTIFICATION_TYPE_HOSTING_ENDING_SOON;

        $preference = $project->notificationPreferences
            ->firstWhere('notification_type', $type);

        if ($preference !== null) {
            return (bool) $preference->is_enabled;
        }

        // Policy for missing preference: resolve via ProjectNotificationDefault for hosting_ending_soon
        // 1. Check general fallback default (conditions = [] or empty)
        $generalDefault = $hostingDefaults->first(function ($defaultRecord) {
            return empty($defaultRecord->conditions ?? []);
        });

        if ($generalDefault) {
            return (bool) data_get($generalDefault->setting_value, 'is_enabled', false);
        }

        // 2. If no matching default exists, use false
        return false;
    }

    /**
     * Determine if today matches any notification occasion for the given timeline.
     * Returns the occasion key/name if due today, or null if not due today.
     *
     * Precedence:
     * 1. on_expiry_date
     * 2. 1_day_after
     * 3. Configured interval reminder
     *
     * @param  int|array<int, int>  $daysBefore  Single interval (legacy) or list of configured intervals
     */
    public function determineDueOccasionForToday(ProjectTimeline $timeline, Carbon $today, int|array $daysBefore): ?string
    {
        if (! $timeline->end_date) {
            return null;
        }

        $endDate = Carbon::parse($timeline->end_date, config('app.timezone'))->startOfDay();
        $todayDate = $today->copy()->startOfDay();

        $todayStr = $todayDate->toDateString();
        $expiryDate = $endDate->toDateString();
        $oneDayAfterDate = $endDate->copy()->addDays(1)->toDateString();

        // 1. on_expiry_date has highest precedence
        if ($todayStr === $expiryDate) {
            return 'on_expiry_date';
        }

        // 2. 1_day_after has second highest precedence
        if ($todayStr === $oneDayAfterDate) {
            return '1_day_after';
        }

        // Backward compatibility if called with an integer (e.g. legacy unit tests)
        if (is_int($daysBefore)) {
            $configuredDate = $endDate->copy()->subDays($daysBefore)->toDateString();
            $oneDayBeforeDate = $endDate->copy()->subDays(1)->toDateString();

            if ($todayStr === $configuredDate) {
                return 'days_before_'.$daysBefore;
            }

            if ($todayStr === $oneDayBeforeDate) {
                return '1_day_before';
            }

            return null;
        }

        // 3. Configured intervals: evaluate each interval against today
        $intervals = collect($daysBefore)
            ->map(fn ($d) => (int) $d)
            ->filter(fn ($d) => $d > 0)
            ->unique()
            ->sortDesc()
            ->values();

        foreach ($intervals as $days) {
            $targetDate = $endDate->copy()->subDays($days)->toDateString();
            if ($todayStr === $targetDate) {
                return 'days_before_'.$days;
            }
        }

        return null;
    }

    /**
     * Determine if today matches any notification occasion for the given hosting record.
     * Returns the occasion key/name if due today, or null if not due today.
     *
     * Precedence:
     * 1. on_expiry_date
     * 2. 1_day_after
     * 3. Configured interval reminder
     *
     * @param  int|array<int, int>  $daysBefore  Single interval (legacy) or list of configured intervals
     */
    public function determineHostingDueOccasionForToday(ProjectHostingRecord $record, Carbon $today, int|array $daysBefore): ?string
    {
        if (! $record->expiry_date) {
            return null;
        }

        $expiry = Carbon::parse($record->expiry_date, config('app.timezone'))->startOfDay();
        $todayDate = $today->copy()->startOfDay();

        $todayStr = $todayDate->toDateString();
        $expiryDate = $expiry->toDateString();
        $oneDayAfterDate = $expiry->copy()->addDays(1)->toDateString();

        // 1. on_expiry_date has highest precedence
        if ($todayStr === $expiryDate) {
            return 'on_expiry_date';
        }

        // 2. 1_day_after has second highest precedence
        if ($todayStr === $oneDayAfterDate) {
            return '1_day_after';
        }

        // Backward compatibility if called with an integer (e.g. legacy unit tests)
        if (is_int($daysBefore)) {
            $configuredDate = $expiry->copy()->subDays($daysBefore)->toDateString();
            $oneDayBeforeDate = $expiry->copy()->subDays(1)->toDateString();

            if ($todayStr === $configuredDate) {
                return 'days_before_'.$daysBefore;
            }

            if ($todayStr === $oneDayBeforeDate) {
                return '1_day_before';
            }

            return null;
        }

        // 3. Configured intervals: evaluate each interval against today
        $intervals = collect($daysBefore)
            ->map(fn ($d) => (int) $d)
            ->filter(fn ($d) => $d > 0)
            ->unique()
            ->sortDesc()
            ->values();

        foreach ($intervals as $days) {
            $targetDate = $expiry->copy()->subDays($days)->toDateString();
            if ($todayStr === $targetDate) {
                return 'days_before_'.$days;
            }
        }

        return null;
    }

    /**
     * Dispatch notification for timeline if not already queued or sent today.
     */
    protected function dispatchNotificationForTimeline(ProjectTimeline $timeline, ProjectNotificationSetting $setting, string $todayDateStr, string $occasion, array $recipients): void
    {
        DB::transaction(function () use ($timeline, $setting, $todayDateStr, $occasion, $recipients) {
            // Lock and check if a log already exists for this timeline and date
            $existingLog = ProjectNotificationLog::where('link_type', ProjectTimeline::class)
                ->where('link_id', $timeline->id)
                ->where('scheduled_for', $todayDateStr)
                ->lockForUpdate()
                ->first();

            if ($existingLog) {
                // Already dispatched or queued for this date
                return;
            }

            try {
                $log = ProjectNotificationLog::create([
                    'project_notification_setting_id' => $setting->id,
                    'link_type' => ProjectTimeline::class,
                    'link_id' => $timeline->id,
                    'scheduled_for' => $todayDateStr,
                    'reminder_occasion' => $occasion,
                    'status' => ProjectNotificationLog::STATUS_QUEUED,
                ]);

                $this->sendNotification($timeline, $recipients, $log->id, $occasion);
            } catch (UniqueConstraintViolationException $e) {
                // Handle concurrent duplicate attempts safely
                return;
            }
        });
    }

    /**
     * Dispatch notification for hosting record if not already queued or sent today.
     */
    protected function dispatchNotificationForHostingRecord(ProjectHostingRecord $record, ProjectNotificationSetting $setting, string $todayDateStr, string $occasion, array $recipients): void
    {
        DB::transaction(function () use ($record, $setting, $todayDateStr, $occasion, $recipients) {
            // Lock and check if a log already exists for this hosting record and date
            $existingLog = ProjectNotificationLog::where('link_type', ProjectHostingRecord::class)
                ->where('link_id', $record->id)
                ->where('scheduled_for', $todayDateStr)
                ->lockForUpdate()
                ->first();

            if ($existingLog) {
                // Already dispatched or queued for this date
                return;
            }

            try {
                $log = ProjectNotificationLog::create([
                    'project_notification_setting_id' => $setting->id,
                    'link_type' => ProjectHostingRecord::class,
                    'link_id' => $record->id,
                    'scheduled_for' => $todayDateStr,
                    'reminder_occasion' => $occasion,
                    'status' => ProjectNotificationLog::STATUS_QUEUED,
                ]);

                $this->sendHostingNotification($record, $recipients, $log->id, $occasion, $todayDateStr);
            } catch (UniqueConstraintViolationException $e) {
                // Handle concurrent duplicate attempts safely
                return;
            }
        });
    }

    /**
     * Retrieve and deduplicate recipients between PMS users and additional emails.
     * Excludes inactive or deleted users.
     *
     * @return array{users: EloquentCollection<int, User>, additional_emails: array<int, string>}
     */
    public function getRecipients(ProjectNotificationSetting $setting): array
    {
        // 1. PMS Users: Retrieve selected users through existing relationship, excluding inactive and deleted users
        $users = $setting->users()
            ->whereNotNull('users.email')
            ->where('users.email', '!=', '')
            ->where('users.is_active', true)
            ->where(function ($q) {
                $q->where('users.delete_status', false)
                    ->orWhereNull('users.delete_status');
            })
            ->get();

        $seenEmails = [];
        $validUsers = new EloquentCollection;

        foreach ($users as $user) {
            if (! $user->is_active || (bool) $user->delete_status) {
                continue;
            }

            $normalizedEmail = strtolower(trim((string) $user->email));
            if (filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)) {
                $seenEmails[$normalizedEmail] = true;
                $validUsers->push($user);
            }
        }

        // 2. Additional Email Recipients: Retrieve records where email is populated
        $additionalEmails = [];
        $emailRecords = $setting->emailRecipients()->get();

        foreach ($emailRecords as $record) {
            $rawEmail = (string) $record->email;
            $normalizedEmail = strtolower(trim($rawEmail));

            if (filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) && ! isset($seenEmails[$normalizedEmail])) {
                $seenEmails[$normalizedEmail] = true;
                $additionalEmails[] = $normalizedEmail;
            }
        }

        return [
            'users' => $validUsers,
            'additional_emails' => $additionalEmails,
        ];
    }

    /**
     * Send email notifications using the ProjectNotification class for timelines.
     */
    protected function sendNotification(ProjectTimeline $timeline, array $recipients, int $logId, string $occasion): void
    {
        $projectName = $timeline->project ? $timeline->project->name : 'Project';
        $timelineName = $timeline->name;
        $endDate = $timeline->end_date ? $timeline->end_date->format('Y-m-d') : '';

        $title = 'Timeline Ending Soon';
        $message = "The timeline '{$timelineName}' in project '{$projectName}' is ending soon on {$endDate}.";

        if ($occasion === 'on_expiry_date') {
            $title = 'Timeline Ending Today';
            $message = "The timeline '{$timelineName}' in project '{$projectName}' is ending today ({$endDate}).";
        } elseif ($occasion === '1_day_after') {
            $title = 'Timeline Expired';
            $message = "The timeline '{$timelineName}' in project '{$projectName}' expired yesterday on {$endDate}.";
        }

        $url = $timeline->project ? url('projects/'.$timeline->project_id.'/edit') : null;

        // Email notifications only
        $channels = ['mail'];

        $emailDetails = [
            ['label' => 'Project', 'value' => $projectName],
            ['label' => 'Timeline', 'value' => $timelineName],
            ['label' => 'End Date', 'value' => $endDate],
        ];

        // 1. Send to PMS Users
        if ($recipients['users']->isNotEmpty()) {
            Notification::send(
                $recipients['users'],
                new ProjectNotification(
                    $title,
                    $message,
                    $url,
                    $channels,
                    $timeline->project_id,
                    $emailDetails,
                    $logId,
                    notificationEvent: ProjectNotificationSetting::NOTIFICATION_TYPE_TIMELINE_ENDING_SOON,
                    notificationSettingKey: ProjectNotificationSetting::NOTIFICATION_TYPE_TIMELINE_ENDING_SOON,
                    notificationContext: ['reminder_occasion' => $occasion],
                )
            );
        }

        // 2. Send to Additional Email Recipients
        foreach ($recipients['additional_emails'] as $email) {
            Notification::route('mail', $email)->notify(
                new ProjectNotification(
                    $title,
                    $message,
                    $url,
                    $channels,
                    $timeline->project_id,
                    $emailDetails,
                    $logId,
                    notificationEvent: ProjectNotificationSetting::NOTIFICATION_TYPE_TIMELINE_ENDING_SOON,
                    notificationSettingKey: ProjectNotificationSetting::NOTIFICATION_TYPE_TIMELINE_ENDING_SOON,
                    notificationContext: ['reminder_occasion' => $occasion],
                )
            );
        }
    }

    /**
     * Send email notifications using the ProjectNotification class for hosting records.
     */
    protected function sendHostingNotification(ProjectHostingRecord $record, array $recipients, int $logId, string $occasion, string $todayDateStr): void
    {
        $projectName = $record->project ? $record->project->name : 'Project';
        $hostingName = $record->name;
        $expiryDate = $record->expiry_date ? $record->expiry_date->format('Y-m-d') : '';

        $providerName = $record->hostingProvider ? $record->hostingProvider->name : '-';
        $serviceName = $record->hostingService ? $record->hostingService->name : '-';

        // Calculate remaining or overdue days
        $today = Carbon::parse($todayDateStr, config('app.timezone'))->startOfDay();
        $expiry = Carbon::parse($expiryDate, config('app.timezone'))->startOfDay();
        $diffDays = (int) $today->diffInDays($expiry, false);

        if ($occasion === 'on_expiry_date') {
            $title = 'Hosting Expiring Today';
            $message = "The hosting service '{$hostingName}' in project '{$projectName}' expires today ({$expiryDate}).";
            $daysStatusLabel = 'Expiring today';
        } elseif ($occasion === '1_day_after') {
            $title = 'Hosting Expired';
            $message = "The hosting service '{$hostingName}' in project '{$projectName}' expired yesterday on {$expiryDate}.";
            $daysStatusLabel = '1 day overdue';
        } else {
            $title = 'Hosting Expiring Soon';
            $message = "The hosting service '{$hostingName}' in project '{$projectName}' is expiring soon on {$expiryDate}.";
            $daysStatusLabel = $diffDays > 0 ? "{$diffDays} days remaining" : 'Expiring soon';
        }

        $url = $record->project ? url('projects/'.$record->project_id.'/edit') : null;

        $channels = ['mail'];

        $emailDetails = [
            ['label' => 'Project', 'value' => $projectName],
            ['label' => 'Hosting Name', 'value' => $hostingName],
            ['label' => 'Hosting Provider', 'value' => $providerName],
            ['label' => 'Hosting Service', 'value' => $serviceName],
        ];

        if (! empty($record->domain)) {
            $emailDetails[] = ['label' => 'Domain / Hostname', 'value' => $record->domain];
        }

        $emailDetails[] = ['label' => 'Expiry Date', 'value' => $expiryDate];
        $emailDetails[] = ['label' => 'Status', 'value' => $daysStatusLabel];

        // 1. Send to PMS Users
        if ($recipients['users']->isNotEmpty()) {
            Notification::send(
                $recipients['users'],
                new ProjectNotification(
                    $title,
                    $message,
                    $url,
                    $channels,
                    $record->project_id,
                    $emailDetails,
                    $logId,
                    notificationEvent: ProjectNotificationSetting::NOTIFICATION_TYPE_HOSTING_ENDING_SOON,
                    notificationSettingKey: ProjectNotificationSetting::NOTIFICATION_TYPE_HOSTING_ENDING_SOON,
                    notificationContext: ['reminder_occasion' => $occasion],
                )
            );
        }

        // 2. Send to Additional Email Recipients
        foreach ($recipients['additional_emails'] as $email) {
            Notification::route('mail', $email)->notify(
                new ProjectNotification(
                    $title,
                    $message,
                    $url,
                    $channels,
                    $record->project_id,
                    $emailDetails,
                    $logId,
                    notificationEvent: ProjectNotificationSetting::NOTIFICATION_TYPE_HOSTING_ENDING_SOON,
                    notificationSettingKey: ProjectNotificationSetting::NOTIFICATION_TYPE_HOSTING_ENDING_SOON,
                    notificationContext: ['reminder_occasion' => $occasion],
                )
            );
        }
    }

    /**
     * Send a single email notification when a new project is created, using TO and CC recipients from settings
     * plus any additional CC emails supplied in the payload.
     *
     * @param  array<int, string>  $extraCcEmails
     */
    public function sendProjectCreatedNotification(Project $project, array $extraCcEmails = []): void
    {
        if ($project->is_system) {
            return;
        }

        $setting = ProjectNotificationSetting::where('notification_type', ProjectNotificationSetting::NOTIFICATION_TYPE_PROJECT_CREATED)->first();

        if (! $setting || ! $setting->is_enabled) {
            return;
        }

        $toEmails = $this->getTypedRecipientEmails($setting, ProjectNotificationSettingUser::RECIPIENT_TYPE_TO);
        $ccEmails = $this->getTypedRecipientEmails($setting, ProjectNotificationSettingUser::RECIPIENT_TYPE_CC);

        foreach ($extraCcEmails as $rawEmail) {
            $normalized = strtolower(trim((string) $rawEmail));
            if ($normalized !== '' && filter_var($normalized, FILTER_VALIDATE_EMAIL) && ! in_array($normalized, $ccEmails, true)) {
                $ccEmails[] = $normalized;
            }
        }

        // Ensure an address present in TO is not duplicated in CC
        if (! empty($toEmails) && ! empty($ccEmails)) {
            $toLookup = array_flip($toEmails);
            $ccEmails = array_values(array_filter($ccEmails, fn (string $email) => ! isset($toLookup[$email])));
        }

        if (empty($toEmails) && empty($ccEmails)) {
            return;
        }

        // If only CC recipients are configured, promote them to TO so the mail has a valid To header
        if (empty($toEmails)) {
            $toEmails = $ccEmails;
            $ccEmails = [];
        }

        $project->loadMissing(['customer', 'addedBy']);

        $title = "New Project Created: {$project->name}";
        $message = "A new project '{$project->name}' ({$project->project_code}) has been created.";
        $url = url('projects/'.$project->id.'/edit');

        $emailDetails = [
            ['label' => 'Project Name', 'value' => $project->name],
            ['label' => 'Project Code', 'value' => $project->project_code],
        ];

        if ($project->customer) {
            $emailDetails[] = ['label' => 'Customer', 'value' => $project->customer->name];
        }

        $emailDetails[] = ['label' => 'Project Flow', 'value' => ucfirst((string) $project->project_flow)];
        $emailDetails[] = ['label' => 'Priority', 'value' => ucfirst((string) $project->priority)];

        $createdDate = ($project->created_at ? Carbon::parse($project->created_at) : Carbon::now())
            ->timezone(config('app.timezone'))
            ->format('Y-m-d');

        $createdValue = $project->addedBy
            ? "{$project->addedBy->name} at {$createdDate}"
            : $createdDate;

        $emailDetails[] = ['label' => 'Created', 'value' => $createdValue];

        $todayDateStr = Carbon::now(config('app.timezone'))->toDateString();

        $log = ProjectNotificationLog::create([
            'project_notification_setting_id' => $setting->id,
            'link_type' => Project::class,
            'link_id' => $project->id,
            'scheduled_for' => $todayDateStr,
            'reminder_occasion' => ProjectNotificationSetting::NOTIFICATION_TYPE_PROJECT_CREATED,
            'status' => ProjectNotificationLog::STATUS_QUEUED,
        ]);

        Notification::route('mail', $toEmails)->notify(
            new ProjectNotification(
                $title,
                $message,
                $url,
                ['mail'],
                $project->id,
                $emailDetails,
                $log->id,
                $ccEmails,
                notificationEvent: ProjectNotificationSetting::NOTIFICATION_TYPE_PROJECT_CREATED,
                notificationSettingKey: ProjectNotificationSetting::NOTIFICATION_TYPE_PROJECT_CREATED,
            )
        );
    }

    /**
     * Collect deduplicated valid email addresses for a setting and recipient type ('to' or 'cc').
     *
     * @return array<int, string>
     */
    protected function getTypedRecipientEmails(ProjectNotificationSetting $setting, string $recipientType): array
    {
        $rows = ProjectNotificationSettingUser::with('user')
            ->where('project_notification_setting_id', $setting->id)
            ->where('recipient_type', $recipientType)
            ->get();

        $emails = [];
        $seen = [];

        foreach ($rows as $row) {
            $candidate = null;

            if ($row->user_id !== null) {
                $user = $row->user;
                if (! $user || ! $user->is_active || (bool) $user->delete_status) {
                    continue;
                }
                $candidate = $user->email;
            } elseif ($row->email !== null) {
                $candidate = $row->email;
            }

            $normalized = strtolower(trim((string) $candidate));
            if ($normalized !== '' && filter_var($normalized, FILTER_VALIDATE_EMAIL) && ! isset($seen[$normalized])) {
                $seen[$normalized] = true;
                $emails[] = $normalized;
            }
        }

        return $emails;
    }
}
