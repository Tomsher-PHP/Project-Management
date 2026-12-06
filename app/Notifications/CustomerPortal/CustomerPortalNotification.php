<?php

namespace App\Notifications\CustomerPortal;

use App\Notifications\Channels\CustomerDatabaseChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class CustomerPortalNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries;

    /**
     * @var array<int, int>
     */
    public array $backoff;

    public int $timeout;

    protected int $customerId;
    protected string $type;
    protected string $title;
    protected string $message;
    protected ?string $referenceType;
    protected ?int $referenceId;
    protected ?string $actionUrl;

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $data;

    protected ?string $dedupeKey;

    /**
     * Create a new queued Customer Portal notification instance.
     *
     * @param  array<string, mixed>|null  $data
     */
    public function __construct(
        int $customerId,
        string $type,
        string $title,
        string $message,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $actionUrl = null,
        ?array $data = null,
        ?string $dedupeKey = null,
    ) {
        $this->customerId = $customerId;
        $this->type = $type;
        $this->title = $title;
        $this->message = $message;
        $this->referenceType = $referenceType;
        $this->referenceId = $referenceId;
        $this->actionUrl = $actionUrl;
        $this->data = $data;
        $this->dedupeKey = $dedupeKey;

        $this->tries = max(1, (int) config('customer_portal.notifications.tries', 3));
        $this->backoff = array_values(array_map(
            'intval',
            (array) config('customer_portal.notifications.backoff', [10, 30, 60])
        ));
        $this->timeout = max(1, (int) config('customer_portal.notifications.timeout', 30));

        $connection = config('customer_portal.notifications.queue_connection');
        if (filled($connection)) {
            $this->onConnection((string) $connection);
        }

        $queue = config('customer_portal.notifications.queue', 'default');
        if (filled($queue)) {
            $this->onQueue((string) $queue);
        }

        $this->afterCommit();
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, class-string>
     */
    public function via(object $notifiable): array
    {
        return [
            CustomerDatabaseChannel::class,
        ];
    }

    public function customerId(): int
    {
        return $this->customerId;
    }

    public function notificationType(): string
    {
        return $this->type;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function message(): string
    {
        return $this->message;
    }

    public function referenceType(): ?string
    {
        return $this->referenceType;
    }

    public function referenceId(): ?int
    {
        return $this->referenceId;
    }

    public function actionUrl(): ?string
    {
        return $this->actionUrl;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function data(): ?array
    {
        return $this->data;
    }

    public function dedupeKey(): ?string
    {
        return $this->dedupeKey;
    }
}
