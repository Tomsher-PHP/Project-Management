<?php

namespace App\Services;

use App\Mail\BroadcastPublishedMail;
use App\Mail\CustomerPortal\PasswordResetOtpMail as CustomerPortalPasswordResetOtpMail;
use App\Mail\MeetingExternalParticipantAssignedMail;
use App\Mail\MeetingExternalParticipantRemovedMail;
use App\Mail\MeetingExternalParticipantRescheduledMail;
use App\Mail\PasswordResetOtpMail;
use App\Mail\TaskContinuousRunningAlertMail;
use App\Mail\WelcomeUserMail;
use App\Notifications\DailyShiftHoursShortNotification;
use App\Notifications\LeaveExternalRecipientNotification;
use App\Notifications\ProjectNotification;
use App\Notifications\TaskAssignedNotification;
use Illuminate\Contracts\Config\Repository;

class NotificationThemeService
{
    private const DEFAULT_THEME_KEY = 'default';

    /** @var array<string, mixed> */
    private const FALLBACK_THEME = [
        'module' => 'System',
        'title' => 'Notification',
        'icon' => '🔔',
        'color' => '#64748B',
        'background_color' => '#F8FAFC',
        'subject_prefix' => 'Notification',
        'action_required' => false,
    ];

    /** @var array<string, string> */
    private const KEY_ALIASES = [
        'shift_assigned' => 'shift_scheduled',
        'task_time_extend_request' => 'task_time_extension_request',
        'meeting_status_changed' => 'meeting_status_change',
        'project_status_change' => 'project_status_changed',
    ];

    /** @var array<class-string, string> */
    private const NOTIFICATION_CLASS_THEMES = [
        DailyShiftHoursShortNotification::class => 'daily_shift_hours_short',
        TaskContinuousRunningAlertMail::class => 'task_continuous_running_alert',
        LeaveExternalRecipientNotification::class => 'leave_request',
        TaskAssignedNotification::class => 'default',
        ProjectNotification::class => 'default',
        MeetingExternalParticipantAssignedMail::class => 'meeting_external_assigned',
        MeetingExternalParticipantRemovedMail::class => 'meeting_external_removed',
        MeetingExternalParticipantRescheduledMail::class => 'meeting_external_rescheduled',
        WelcomeUserMail::class => 'welcome_user',
        PasswordResetOtpMail::class => 'password_reset_otp',
        CustomerPortalPasswordResetOtpMail::class => 'password_reset_otp',
        BroadcastPublishedMail::class => 'broadcast_published',
    ];

    /** @var array<string, array<string, string>> */
    private const SHARED_KEY_OUTCOMES = [
        'project_assigned' => [
            'assigned' => 'project_assigned',
            'reassigned' => 'project_assigned',
            'removed' => 'project_unassigned',
            'unassigned' => 'project_unassigned',
            'status_changed' => 'project_member_status_updated',
            'role_updated' => 'project_member_role_updated',
        ],
        'project_status_changed' => [
            'status_changed' => 'project_status_changed',
            'completed' => 'project_completed',
        ],
        'task_status_changed' => [
            'status_changed' => 'task_status_changed',
            'timer_stopped' => 'task_timer_stopped',
            'start_reminder' => 'task_start_reminder',
            'completed' => 'task_completed',
        ],
        'task_request' => [
            'submitted' => 'task_request_submitted',
            'approved' => 'task_request_approved',
            'rejected' => 'task_request_rejected',
            'cancelled' => 'task_request_cancelled',
        ],
        'task_log_request' => [
            'submitted' => 'task_time_log_change_request_submitted',
            'approved' => 'task_time_log_change_request_approved',
            'rejected' => 'task_time_log_change_request_rejected',
            'cancelled' => 'request_cancelled',
        ],
        'handoff_request' => [
            'submitted' => 'handoff_request_submitted',
            'assigned' => 'handoff_request_assigned',
            'reassigned' => 'handoff_request_assigned',
            'completed' => 'handoff_request_noted',
            'noted' => 'handoff_request_noted',
            'rejected' => 'request_rejected',
            'cancelled' => 'request_cancelled',
        ],
        'break_request' => [
            'submitted' => 'break_request_submitted',
            'approved' => 'break_request_approved',
            'rejected' => 'break_request_rejected',
            'cancelled' => 'request_cancelled',
        ],
        'task_time_extension_request' => [
            'submitted' => 'task_time_extension_request_submitted',
            'approved' => 'task_time_extension_request_approved',
            'rejected' => 'task_time_extension_request_rejected',
            'cancelled' => 'request_cancelled',
        ],
        'team_assigned' => [
            'assigned' => 'team_assigned',
            'reassigned' => 'team_assigned',
            'removed' => 'team_removed',
            'unassigned' => 'team_removed',
        ],
        'meeting_assigned' => [
            'assigned' => 'meeting_assigned',
            'reassigned' => 'meeting_assigned',
            'removed' => 'meeting_removed',
            'deleted' => 'meeting_deleted',
            'cancelled' => 'meeting_deleted',
        ],
        'leave_request' => [
            'submitted' => 'leave_request_submitted',
            'updated' => 'leave_request_updated',
            'status_changed' => 'leave_request_review_updated',
            'approved' => 'leave_request_approved',
            'rejected' => 'leave_request_rejected',
            'cancelled' => 'leave_request_cancelled',
            'completed' => 'leave_request_approved',
        ],
        'leave_marked_from_attendance' => [
            'information' => 'leave_marked_from_attendance_information',
            'action_required' => 'leave_marked_from_attendance',
        ],
        'timeline_ending_soon' => [
            'expiring_soon' => 'timeline_ending_soon',
            'expired' => 'timeline_expired',
        ],
        'hosting_ending_soon' => [
            'expiring_soon' => 'hosting_ending_soon',
            'expired' => 'hosting_expired',
        ],
    ];

    /** @var array<string, string> */
    private const GENERIC_OUTCOME_THEMES = [
        'submitted' => 'request_submitted',
        'approved' => 'request_approved',
        'rejected' => 'request_rejected',
        'cancelled' => 'request_cancelled',
        'status_changed' => 'status_changed',
        'completed' => 'completed',
        'assigned' => 'assigned',
        'reassigned' => 'reassigned',
        'expiring_soon' => 'expiring_soon',
        'expired' => 'expired',
    ];

    public function __construct(private readonly Repository $config) {}

    /**
     * Resolve a notification theme in event, setting, class, then default order.
     *
     * @param  object|class-string|null  $notification
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function resolve(
        ?string $event = null,
        ?string $settingKey = null,
        object|string|null $notification = null,
        array $context = [],
        ?bool $actionRequired = null,
    ): array {
        $themeKey = $this->resolveThemeKey($event, $settingKey, $notification, $context);
        $theme = $this->theme($themeKey);

        $actionOverride = $actionRequired ?? $this->contextActionRequirement($context);

        return $this->withActionRequirement($theme, $actionOverride);
    }

    /**
     * Resolve the configuration key selected for a notification.
     *
     * @param  object|class-string|null  $notification
     * @param  array<string, mixed>  $context
     */
    public function resolveThemeKey(
        ?string $event = null,
        ?string $settingKey = null,
        object|string|null $notification = null,
        array $context = [],
    ): string {
        $outcome = $this->resolveOutcome($context);

        foreach ($this->explicitEventCandidates($event, $context) as $candidate) {
            $key = $this->normalizeKey($candidate);
            $outcomeThemeKey = $this->themeKeyForSharedOutcome($key, $outcome);

            if ($outcomeThemeKey !== null) {
                return $outcomeThemeKey;
            }

            if ($this->hasTheme($key)) {
                return $key;
            }
        }

        $settingKey ??= $this->firstStringValue($context, [
            'notification_setting_key',
            'setting_key',
            'notification_type',
        ]);

        if (filled($settingKey)) {
            $normalizedSettingKey = $this->normalizeKey($settingKey);
            $outcomeThemeKey = $this->themeKeyForSharedOutcome($normalizedSettingKey, $outcome);

            if ($outcomeThemeKey !== null) {
                return $outcomeThemeKey;
            }

            if ($this->hasTheme($normalizedSettingKey)) {
                return $normalizedSettingKey;
            }

            $genericOutcomeKey = $outcome !== null
                ? (self::GENERIC_OUTCOME_THEMES[$outcome] ?? null)
                : null;

            if ($genericOutcomeKey !== null && $this->hasTheme($genericOutcomeKey)) {
                return $genericOutcomeKey;
            }
        }

        $classTheme = $this->themeForNotificationClass(
            $notification ?? $this->firstStringValue($context, ['notification_class', 'mail_class'])
        );

        return $classTheme !== null && $this->hasTheme($classTheme)
            ? $classTheme
            : self::DEFAULT_THEME_KEY;
    }

    /**
     * Format a themed subject without losing the original subject or duplicating prefixes.
     *
     * @param  array<string, mixed>  $theme
     */
    public function formatSubject(
        string $existingSubject,
        array $theme,
        ?string $applicationName = null,
        bool $includeApplicationName = true,
    ): string {
        $subject = trim($existingSubject);
        $applicationName = trim((string) ($applicationName ?? $this->config->get('app.name', '')));
        $existingApplicationPrefix = '';

        if ($applicationName !== '') {
            $prefix = $applicationName.' - ';

            if (str_starts_with($subject, $prefix)) {
                $existingApplicationPrefix = $prefix;
                $subject = trim(substr($subject, strlen($prefix)));
            }
        }

        $subjectPrefix = trim((string) ($theme['subject_prefix'] ?? ''));
        $fallbackTitle = trim((string) ($theme['title'] ?? ''));
        $icon = trim((string) ($theme['icon'] ?? ''));

        if ($subject === '') {
            $subject = $fallbackTitle !== '' ? $fallbackTitle : $subjectPrefix;
        }

        $subject = $this->stripThemedSubjectPrefix($subject, $icon, $subjectPrefix, $fallbackTitle);

        $themedPrefix = collect([
            $icon,
            $subjectPrefix !== '' ? "[{$subjectPrefix}]" : '',
        ])->filter()->implode(' ');

        $subject = trim($themedPrefix.' '.$subject);

        if ($existingApplicationPrefix !== '') {
            return $existingApplicationPrefix.$subject;
        }

        if ($includeApplicationName && $applicationName !== '') {
            return $applicationName.' - '.$subject;
        }

        return $subject;
    }

    /**
     * Resolve and return the stable set of attributes consumed by email views.
     *
     * @param  object|class-string|null  $notification
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function attributesForBlade(
        ?string $event = null,
        ?string $settingKey = null,
        object|string|null $notification = null,
        array $context = [],
        ?bool $actionRequired = null,
    ): array {
        $theme = $this->resolve($event, $settingKey, $notification, $context, $actionRequired);

        return [
            'module' => $theme['module'] ?? self::FALLBACK_THEME['module'],
            'title' => $theme['title'] ?? self::FALLBACK_THEME['title'],
            'icon' => $theme['icon'] ?? self::FALLBACK_THEME['icon'],
            'color' => $theme['color'] ?? self::FALLBACK_THEME['color'],
            'background_color' => $theme['background_color'] ?? self::FALLBACK_THEME['background_color'],
            'subject_prefix' => $theme['subject_prefix'] ?? self::FALLBACK_THEME['subject_prefix'],
            'action_required' => (bool) ($theme['action_required'] ?? self::FALLBACK_THEME['action_required']),
        ];
    }

    /**
     * @param  array<string, mixed>  $theme
     * @return array<string, mixed>
     */
    public function withActionRequirement(array $theme, ?bool $actionRequired): array
    {
        if ($actionRequired !== null) {
            $theme['action_required'] = $actionRequired;
        }

        return $theme;
    }

    /** @return array<string, mixed> */
    private function theme(string $key): array
    {
        $default = $this->config->get('notification_themes.'.self::DEFAULT_THEME_KEY, []);
        $baseTheme = array_replace(self::FALLBACK_THEME, is_array($default) ? $default : []);
        $theme = $this->config->get("notification_themes.{$key}");

        return is_array($theme)
            ? array_replace($baseTheme, $theme)
            : $baseTheme;
    }

    private function hasTheme(string $key): bool
    {
        return is_array($this->config->get("notification_themes.{$key}"));
    }

    private function normalizeKey(string $key): string
    {
        $normalized = strtolower(trim($key));
        $normalized = preg_replace('/[^a-z0-9]+/', '_', $normalized) ?? '';
        $normalized = trim($normalized, '_');

        return self::KEY_ALIASES[$normalized] ?? $normalized;
    }

    private function themeKeyForSharedOutcome(string $key, ?string $outcome): ?string
    {
        if ($outcome === null || ! isset(self::SHARED_KEY_OUTCOMES[$key])) {
            return null;
        }

        $themeKey = self::SHARED_KEY_OUTCOMES[$key][$outcome]
            ?? self::GENERIC_OUTCOME_THEMES[$outcome]
            ?? null;

        return $themeKey !== null && $this->hasTheme($themeKey)
            ? $themeKey
            : null;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<int, string>
     */
    private function explicitEventCandidates(?string $event, array $context): array
    {
        return collect([
            $event,
            $this->firstStringValue($context, ['subject_context_type']),
            $this->firstStringValue($context, ['notification_event']),
            $this->firstStringValue($context, ['event']),
            $this->firstStringValue($context, ['type']),
        ])->filter(fn ($value) => filled($value))->values()->all();
    }

    /** @param array<string, mixed> $context */
    private function resolveOutcome(array $context): ?string
    {
        $outcome = $this->firstStringValue($context, [
            'notification_outcome',
            'outcome',
            'reminder_occasion',
            'occasion',
        ]);

        if ($outcome === null) {
            return null;
        }

        $normalized = $this->normalizeKey($outcome);

        if (preg_match('/^days_before_\d+$/', $normalized) === 1) {
            return 'expiring_soon';
        }

        return match ($normalized) {
            'created', 'requested', 'pending', 'request_submitted' => 'submitted',
            'approve', 'approved', 'request_approved' => 'approved',
            'reject', 'rejected', 'request_rejected' => 'rejected',
            'cancel', 'canceled', 'cancelled', 'request_cancelled' => 'cancelled',
            'complete', 'completed' => 'completed',
            'assign', 'assigned' => 'assigned',
            'reassign', 'reassigned' => 'reassigned',
            'remove', 'removed' => 'removed',
            'unassign', 'unassigned' => 'unassigned',
            'delete', 'deleted' => 'deleted',
            'update', 'updated' => 'updated',
            'role_changed', 'role_updated' => 'role_updated',
            'status_change', 'status_changed', 'status_updated' => 'status_changed',
            'timer_stopped' => 'timer_stopped',
            'start_reminder' => 'start_reminder',
            'noted' => 'noted',
            'ending_soon', 'expiring', 'expiring_soon', 'on_expiry_date', 'one_day_before', '1_day_before' => 'expiring_soon',
            'expired', 'overdue', 'one_day_after', '1_day_after' => 'expired',
            default => $normalized,
        };
    }

    /** @param object|class-string|null $notification */
    private function themeForNotificationClass(object|string|null $notification): ?string
    {
        if ($notification === null) {
            return null;
        }

        $class = is_object($notification) ? $notification::class : ltrim($notification, '\\');

        return self::NOTIFICATION_CLASS_THEMES[$class] ?? null;
    }

    /** @param array<string, mixed> $context */
    private function contextActionRequirement(array $context): ?bool
    {
        foreach (['action_required_override', 'recipient_action_required', 'action_required'] as $key) {
            if (array_key_exists($key, $context) && is_bool($context[$key])) {
                return $context[$key];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<int, string>  $keys
     */
    private function firstStringValue(array $values, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (isset($values[$key]) && is_string($values[$key]) && filled($values[$key])) {
                return $values[$key];
            }
        }

        return null;
    }

    private function stripThemedSubjectPrefix(
        string $subject,
        string $icon,
        string $subjectPrefix,
        string $title,
    ): string {
        $subject = trim($subject);

        if ($icon !== '' && str_starts_with($subject, $icon)) {
            $subject = ltrim(substr($subject, strlen($icon)));
        }

        foreach (array_unique(array_filter([
            $subjectPrefix !== '' ? "[{$subjectPrefix}]" : '',
            $title !== '' ? "[{$title}]" : '',
            $subjectPrefix,
            $title,
        ])) as $prefix) {
            if (strncasecmp($subject, $prefix, strlen($prefix)) !== 0) {
                continue;
            }

            $nextCharacter = substr($subject, strlen($prefix), 1);

            if ($nextCharacter !== '' && ! in_array($nextCharacter, [':', '-', '|', ' ', '–', '—'], true)) {
                continue;
            }

            $subject = ltrim(substr($subject, strlen($prefix)), " \t\n\r\0\x0B:-|–—");

            break;
        }

        return $subject;
    }
}
