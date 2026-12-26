<?php

namespace App\Mail;

use App\Mail\Concerns\UsesNotificationTheme;
use App\Models\Task;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TaskContinuousRunningAlertMail extends Mailable
{
    use SerializesModels, UsesNotificationTheme;

    public User $employee;

    public ?Task $task;

    public string $taskName;

    public string $taskCode;

    public string $projectName;

    public string $sessionStartedAtFormatted;

    public string $continuousDurationFormatted;

    public string $thresholdFormatted;

    public int $continuousSeconds;

    public int $thresholdMinutes;

    public ?string $actionUrl;

    public function __construct(
        User $employee,
        ?Task $task,
        CarbonInterface $sessionStartedAt,
        int $continuousSeconds,
        int $thresholdMinutes,
        ?string $actionUrl = null
    ) {
        $this->employee = $employee;
        $this->task = $task;
        $this->taskName = $task?->name ?? 'Active Task';
        $this->taskCode = $task?->code ?? 'N/A';
        $this->projectName = $task?->project?->name ?? 'N/A';
        $this->continuousSeconds = max(0, $continuousSeconds);
        $this->thresholdMinutes = max(0, $thresholdMinutes);
        $this->actionUrl = $actionUrl;

        $this->sessionStartedAtFormatted = AppServiceProvider::formatAppDateTime($sessionStartedAt);
        $this->continuousDurationFormatted = $this->formatDuration($this->continuousSeconds);
        $this->thresholdFormatted = $this->formatThreshold($this->thresholdMinutes);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->themedSubject($this->employee->name),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.notifications.task-continuous-running-alert',
            with: [
                'notificationTheme' => $this->notificationTheme(),
            ],
        );
    }

    protected function notificationThemeEvent(): string
    {
        return 'task_continuous_running_alert';
    }

    /**
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }

    private function formatDuration(int $seconds): string
    {
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return sprintf('%dh %02dm', $hours, $minutes);
    }

    private function formatThreshold(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        if ($hours > 0) {
            return sprintf('%dh %02dm (%d mins)', $hours, $remainingMinutes, $minutes);
        }

        return sprintf('%d mins', $minutes);
    }
}
