<?php

namespace App\Notifications\CustomerPortal;

use App\Models\Customer;
use App\Models\Project;
use App\Models\Ticket;
use App\Notifications\Channels\CustomerDatabaseChannel;
use App\Services\CustomerPortal\CustomerNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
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
     * @return array<int, class-string|string>
     */
    public function via(object $notifiable): array
    {
        $channels = [
            CustomerDatabaseChannel::class,
        ];

        if ($this->canDispatchEmail($notifiable)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /**
     * Revalidate email eligibility, ownership, accessibility, and current email address
     * during queue execution before MailChannel sends the email.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($channel !== 'mail') {
            return true;
        }

        if (! $this->isEmailEnabledForType()) {
            return false;
        }

        $context = app(CustomerNotificationService::class)->resolveDeliverableContext(
            $notifiable,
            $this->customerId,
            $this->referenceType,
            $this->referenceId,
        );

        if ($context === null) {
            return false;
        }

        $freshCustomer = $context['customer'];

        if ($freshCustomer->routeNotificationForMail($this) === null) {
            return false;
        }

        // Ensure MailChannel routes to the latest DB email rather than a stale in-memory value.
        if ($notifiable instanceof Customer) {
            $notifiable->email = $freshCustomer->email;
        }

        return true;
    }

    /**
     * Build the mail representation of the Customer Portal notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->mailSubject())
            ->view('emails.customer-portal.notification', [
                'title' => $this->title,
                'messageText' => $this->message,
                'details' => $this->resolveEmailDetails(),
                'url' => $this->resolveEmailActionUrl(),
                'actionLabel' => $this->resolveEmailActionLabel(),
            ]);
    }

    public function canDispatchEmail(object $notifiable): bool
    {
        if (! $this->isEmailEnabledForType()) {
            return false;
        }

        if (! $notifiable instanceof Customer) {
            return false;
        }

        return $notifiable->routeNotificationForMail($this) !== null;
    }

    public function isEmailEnabledForType(): bool
    {
        if (! (bool) config('customer_portal.notifications.email.enabled', true)) {
            return false;
        }

        $types = (array) config('customer_portal.notifications.email.types', []);

        return (bool) ($types[$this->type] ?? false);
    }

    private function mailSubject(): string
    {
        $cleanTitle = trim((string) preg_replace('/\s+/', ' ', str_replace(["\r", "\n"], ' ', $this->title)));
        $appName = trim((string) preg_replace('/\s+/', ' ', str_replace(["\r", "\n"], ' ', (string) config('app.name', ''))));

        if ($appName === '') {
            return $cleanTitle;
        }

        return "[{$appName}] {$cleanTitle}";
    }

    /**
     * Extract strictly customer-safe detail rows from the notification payload.
     *
     * @return array<int, array{label: string, value: string}>
     */
    private function resolveEmailDetails(): array
    {
        $data = is_array($this->data) ? $this->data : [];
        $details = [];

        if (filled($data['ticket_number'] ?? null)) {
            $details[] = [
                'label' => 'Ticket Number',
                'value' => '#' . ltrim((string) $data['ticket_number'], '#'),
            ];
        }

        if (filled($data['project_name'] ?? null)) {
            $details[] = [
                'label' => 'Project',
                'value' => (string) $data['project_name'],
            ];
        }

        if (filled($data['previous_status_name'] ?? null)) {
            $details[] = [
                'label' => 'Previous Status',
                'value' => (string) $data['previous_status_name'],
            ];
        }

        if (filled($data['new_status_name'] ?? null)) {
            $details[] = [
                'label' => 'New Status',
                'value' => (string) $data['new_status_name'],
            ];
        }

        if (filled($data['previous_stage_name'] ?? null)) {
            $details[] = [
                'label' => 'Previous Stage',
                'value' => (string) $data['previous_stage_name'],
            ];
        }

        if (filled($data['new_stage_name'] ?? null)) {
            $details[] = [
                'label' => 'New Stage',
                'value' => (string) $data['new_stage_name'],
            ];
        }

        return $details;
    }

    private function resolveEmailActionUrl(): ?string
    {
        if (! filled($this->actionUrl)) {
            return null;
        }

        $reference = $this->resolveReferenceModel();

        $validatedPath = rescue(
            fn() => app(CustomerNotificationService::class)->validateActionUrl($this->actionUrl, $reference),
            null,
            false
        );

        if (! filled($validatedPath)) {
            return null;
        }

        $baseUrl = rtrim((string) config('app.url', ''), '/');

        return $baseUrl !== ''
            ? $baseUrl . $validatedPath
            : url($validatedPath);
    }

    private function resolveEmailActionLabel(): string
    {
        return match ($this->referenceType) {
            Ticket::class => 'View Ticket',
            Project::class => 'View Project',
            default => 'View Details',
        };
    }

    private function resolveReferenceModel(): ?Model
    {
        if ($this->referenceType === null || $this->referenceId === null) {
            return null;
        }

        return match ($this->referenceType) {
            Project::class => Project::query()->find($this->referenceId),
            Ticket::class => Ticket::query()->find($this->referenceId),
            default => null,
        };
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
