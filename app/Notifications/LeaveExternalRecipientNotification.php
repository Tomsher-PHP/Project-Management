<?php

namespace App\Notifications;

use App\Services\NotificationThemeService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LeaveExternalRecipientNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected string $title;

    protected string $message;

    protected ?string $url;

    protected array $emailDetails;

    protected array $notificationContext;

    protected ?string $notificationSettingKey;

    public function __construct(
        string $title,
        string $message,
        ?string $url = null,
        array $emailDetails = [],
        array $notificationContext = [],
        ?string $notificationSettingKey = null,
    ) {
        $this->title = $title;
        $this->message = $message;
        $this->url = $url;
        $this->emailDetails = $emailDetails;
        $this->notificationContext = $notificationContext;
        $this->notificationSettingKey = $notificationSettingKey;

        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $themeService = app(NotificationThemeService::class);
        $event = is_string($this->notificationContext['type'] ?? null)
            ? $this->notificationContext['type']
            : null;
        $theme = $themeService->attributesForBlade(
            event: $event,
            settingKey: $this->notificationSettingKey,
            notification: self::class,
            context: $this->notificationContext,
            actionRequired: false,
        );
        $subject = $themeService->formatSubject(
            $this->emailDetailValue('Employee') ?? $this->title,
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
                'notificationSettingKey' => $this->notificationSettingKey,
                'notificationContext' => $this->notificationContext,
                'notification' => self::class,
            ]);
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
}
