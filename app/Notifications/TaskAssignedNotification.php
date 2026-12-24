<?php

namespace App\Notifications;

use App\Services\NotificationThemeService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TaskAssignedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected string $title;

    protected string $message;

    protected ?string $url;

    protected array $channels = [];

    protected ?int $userId;

    protected ?int $projectId;

    protected array $emailDetails;

    protected array $emailSubjectContext;

    /**
     * Create a new notification instance.
     */
    public function __construct(string $title, string $message, ?string $url = null, array $channels = [], ?int $userId = null, ?int $projectId = null, array $emailDetails = [], array $emailSubjectContext = [])
    {
        $this->title = $title;
        $this->message = $message;
        $this->url = $url;
        $this->channels = $channels;
        $this->userId = $userId;
        $this->projectId = $projectId;
        $this->emailDetails = $emailDetails;
        $this->emailSubjectContext = $emailSubjectContext;
        $this->afterCommit();
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $themeService = app(NotificationThemeService::class);
        $event = $this->contextString('type');
        $settingKey = $this->contextString('notification_setting_key');
        $actionRequired = $this->recipientActionRequirement($notifiable, $event);
        $theme = $themeService->attributesForBlade(
            event: $event,
            settingKey: $settingKey,
            notification: self::class,
            context: $this->emailSubjectContext,
            actionRequired: $actionRequired,
        );
        $subject = $themeService->formatSubject(
            $this->contextualEmailSubject($notifiable) ?? $this->title,
            $theme,
            config('app.name'),
        );

        return (new MailMessage)
            ->subject($subject)
            ->view('emails.notifications.custom', [
                'title' => $theme['title'],
                'messageText' => $this->message,
                'url' => $this->url,
                'details' => $this->emailDetails,
                'notificationTheme' => $theme,
                'notificationEvent' => $event,
                'notificationSettingKey' => $settingKey,
                'notificationContext' => $this->emailSubjectContext,
                'notification' => self::class,
            ]);
    }

    private function recipientActionRequirement(object $notifiable, ?string $event): ?bool
    {
        if (isset($this->emailSubjectContext['recipient_action_required'])
            && is_bool($this->emailSubjectContext['recipient_action_required'])) {
            return $this->emailSubjectContext['recipient_action_required'];
        }

        $recipientId = (int) $notifiable->getKey();
        $actionRecipientIds = $this->emailSubjectContext['action_recipient_ids'] ?? null;

        if (is_array($actionRecipientIds)) {
            return in_array($recipientId, array_map('intval', $actionRecipientIds), true);
        }

        if (in_array($event, ['task_assigned', 'task_assignment'], true)
            && filled($this->emailSubjectContext['assignee_id'] ?? null)) {
            return $recipientId === (int) $this->emailSubjectContext['assignee_id'];
        }

        return null;
    }

    private function contextString(string $key): ?string
    {
        $value = $this->emailSubjectContext[$key] ?? null;

        return is_string($value) && filled($value) ? $value : null;
    }

    private function contextualEmailSubject(object $notifiable): ?string
    {
        $recipientId = (int) $notifiable->getKey();
        $actor = $this->personalizedName($recipientId, 'actor', 'A team member');
        $assignee = $this->personalizedName($recipientId, 'assignee', 'Unassigned');
        $task = $this->emailSubjectContext['task_name'] ?? $this->emailDetailValue('Task') ?? 'Task';
        $project = $this->emailDetailValue('Project') ?? 'Project';
        $employee = $this->emailDetailValue('Employee') ?? $assignee;
        $status = $this->emailDetailValue('Status');
        $ticketNumber = $this->emailSubjectContext['ticket_number'] ?? 'Ticket';
        $ticketSubject = $this->emailSubjectContext['ticket_subject'] ?? null;
        $ticketLabel = filled($ticketSubject) ? "{$ticketNumber} - {$ticketSubject}" : $ticketNumber;

        return match ($this->emailSubjectContext['type'] ?? null) {
            'task_assignment' => ucfirst("{$actor} assigned {$task} to {$assignee}"),
            'task_assigned' => ucfirst("{$actor} assigned {$task} to {$assignee}"),
            'task_timer_stopped', 'task_start_reminder' => $task,
            'break_request_submitted' => "Submitted by {$actor}",
            'break_request_approved', 'break_request_rejected' => "{$assignee} – by {$actor}",
            'task_time_log_change_request_submitted' => "{$task} – submitted by {$actor}",
            'task_time_log_change_request_approved', 'task_time_log_change_request_rejected' => "{$task} – by {$actor} ({$assignee})",
            'task_request_submitted' => "{$task} – submitted by {$actor}",
            'task_request_approved', 'task_request_rejected' => "{$task} – by {$actor} ({$assignee})",
            'task_request_cancelled' => "{$task} – by {$actor}",
            'handoff_request_submitted' => "{$project} – submitted by {$actor}",
            'handoff_request_assigned', 'handoff_request_noted' => "{$project} – by {$actor} ({$assignee})",
            'task_time_extension_request_submitted' => "{$task} – submitted by {$actor}",
            'task_time_extension_request_rejected', 'task_time_extension_request_approved' => "{$task} – by {$actor} ({$assignee})",
            'project_status_changed' => $status ? "{$project} – {$status} – by {$actor}" : "{$project} – by {$actor}",
            'project_stage_changed' => "{$project} – by {$actor}",
            'project_timeline_changed' => "{$project} – by {$actor}",
            'milestone_timeline_changed' => ($this->emailDetailValue('Milestone') ?? $project)." – by {$actor}",
            'sprint_timeline_changed' => ($this->emailDetailValue('Sprint') ?? $project)." – by {$actor}",
            'task_timeline_changed' => "{$task} – by {$actor}",
            'task_status_changed' => $status ? "{$task} – {$status} – by {$actor}" : "{$task} – by {$actor} ({$assignee})",
            'leave_request_submitted', 'leave_request_updated' => $employee,
            'leave_request_review_updated', 'leave_request_approved', 'leave_request_rejected', 'leave_request_cancelled' => $employee,
            'leave_marked_from_attendance' => $employee,
            'appraisal_assigned', 'appraisal_submitted' => $this->emailDetailValue('Month') ?? $assignee,
            'meeting_assigned' => "Meeting Assigned by {$actor}",
            'meeting_removed' => "Removed from Meeting by {$actor}",
            'meeting_status_change' => "Meeting Status Changed by {$actor}",
            'meeting_reminder' => "Upcoming Meeting Reminder: {$task}",
            'ticket_created' => "New Ticket Created ({$ticketLabel}) by {$actor}",
            'ticket_status_changed' => "Ticket Status Updated ({$ticketLabel}) by {$actor}",
            'ticket_reply' => "New Reply on Ticket ({$ticketLabel}) by {$actor}",
            default => null,
        };
    }

    private function personalizedName(int $recipientId, string $role, string $fallback): string
    {
        return $recipientId === (int) ($this->emailSubjectContext["{$role}_id"] ?? 0)
            ? 'you'
            : ($this->emailSubjectContext["{$role}_name"] ?? $fallback);
    }

    private function emailDetailValue(string $label): ?string
    {
        foreach ($this->emailDetails as $detail) {
            if (! is_array($detail)
                || strcasecmp((string) ($detail['label'] ?? ''), $label) !== 0
                || ! filled($detail['value'] ?? null)) {
                continue;
            }

            return (string) $detail['value'];
        }

        return null;
    }

    public function toBroadcast($notifiable)
    {
        return new BroadcastMessage([
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
        ]);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
        ];
    }

    public function databaseColumns(object $notifiable): array
    {
        return [
            'user_id' => $this->userId,
            'project_id' => $this->projectId,
        ];
    }
}
