<?php

namespace App\Services\CustomerPortal;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Project;
use App\Models\Ticket;
use App\Services\CustomerPortal\Auth\CustomerAuthService;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class CustomerNotificationService
{
    private const ALLOWED_FILTERS = ['all', 'read', 'unread'];

    private const TYPE_REFERENCE_MAP = [
        CustomerNotification::TYPE_TICKET_CREATED => Ticket::class,
        CustomerNotification::TYPE_TICKET_REPLY => Ticket::class,
        CustomerNotification::TYPE_TICKET_STATUS_CHANGED => Ticket::class,
        CustomerNotification::TYPE_TICKET_REOPENED => Ticket::class,
        CustomerNotification::TYPE_PROJECT_PUBLISHED => Project::class,
        CustomerNotification::TYPE_PROJECT_STATUS_CHANGED => Project::class,
        CustomerNotification::TYPE_PROJECT_STAGE_CHANGED => Project::class,
    ];

    private const ALLOWED_ACTION_ROUTES = [
        'customer.dashboard',
        'customer.projects.index',
        'customer.projects.show',
        'customer.tickets.index',
        'customer.tickets.show',
    ];

    public function __construct(
        private readonly CustomerAuthService $customerAuthService,
        private readonly ProjectService $projectService,
        private readonly TicketService $ticketService,
    ) {}

    /**
     * Create a Customer Portal notification for an eligible customer.
     */
    public function createForCustomer(
        Customer $customer,
        string $type,
        string $title,
        string $message,
        ?Model $reference = null,
        ?array $data = null,
        ?string $actionUrl = null,
        ?string $dedupeKey = null,
    ): ?CustomerNotification {
        if (! isset(self::TYPE_REFERENCE_MAP[$type])) {
            throw new InvalidArgumentException("Unsupported customer notification type: {$type}");
        }

        $normalizedTitle = trim($title);
        $normalizedMessage = trim($message);

        if ($normalizedTitle === '' || $normalizedMessage === '') {
            throw new InvalidArgumentException('Customer notification title and message are required.');
        }

        if ($reference !== null) {
            if (! $this->isSupportedReferenceModel($reference)) {
                throw new InvalidArgumentException('Unsupported customer notification reference type.');
            }

            $expectedReferenceClass = self::TYPE_REFERENCE_MAP[$type];
            if (! $reference instanceof $expectedReferenceClass) {
                throw new InvalidArgumentException(
                    "Notification type [{$type}] cannot reference " . $reference::class . '.'
                );
            }
        }

        $validatedActionUrl = $this->validateActionUrl($actionUrl, $reference);

        if (! $this->isCustomerEligible($customer)) {
            return null;
        }

        if ($reference !== null && ! $this->isReferenceAccessible($customer, $reference)) {
            return null;
        }

        $normalizedDedupeKey = $dedupeKey !== null ? trim($dedupeKey) : null;
        if ($normalizedDedupeKey === '') {
            $normalizedDedupeKey = null;
        }

        if ($normalizedDedupeKey !== null) {
            $existing = CustomerNotification::query()
                ->forCustomer($customer)
                ->where('dedupe_key', $normalizedDedupeKey)
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        $payload = [
            'customer_id' => $customer->getKey(),
            'type' => $type,
            'title' => $normalizedTitle,
            'message' => $normalizedMessage,
            'data' => $data,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'action_url' => $validatedActionUrl,
            'dedupe_key' => $normalizedDedupeKey,
            'read_at' => null,
        ];

        try {
            return CustomerNotification::create($payload);
        } catch (QueryException $exception) {
            if ($normalizedDedupeKey !== null && $this->isDuplicateConstraintViolation($exception)) {
                $existing = CustomerNotification::query()
                    ->forCustomer($customer)
                    ->where('dedupe_key', $normalizedDedupeKey)
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            throw $exception;
        }
    }

    /**
     * Validate whether the customer is eligible for Customer Portal notifications
     * using the latest database state rather than potentially stale in-memory attributes.
     */
    public function isCustomerEligible(?Customer $customer): bool
    {
        if (! $customer instanceof Customer || ! $customer->getKey()) {
            return false;
        }

        $freshCustomer = Customer::query()
            ->whereKey($customer->getKey())
            ->first();

        return $this->customerAuthService->isEligibleCustomer($freshCustomer);
    }

    /**
     * Validate whether the given reference model is supported and accessible to the customer.
     */
    public function isReferenceAccessible(Customer $customer, Model $reference): bool
    {
        if (! $this->isSupportedReferenceModel($reference) || ! $reference->exists) {
            return false;
        }

        return match (true) {
            $reference instanceof Project => $this->projectService
                ->baseCustomerQuery($customer)
                ->whereKey($reference->getKey())
                ->exists(),
            $reference instanceof Ticket => $this->ticketService
                ->baseCustomerQuery($customer)
                ->whereKey($reference->getKey())
                ->exists(),
            default => false,
        };
    }

    /**
     * Validate notifiable identity, customer eligibility, and reference ownership/accessibility
     * for queued Customer Portal notification delivery.
     *
     * @return array{customer: Customer, reference: ?Model}|null
     */
    public function resolveDeliverableContext(
        object $notifiable,
        int $expectedCustomerId,
        ?string $referenceType,
        ?int $referenceId,
    ): ?array {
        if (! $notifiable instanceof Customer || (int) $notifiable->getKey() !== $expectedCustomerId) {
            return null;
        }

        $customer = Customer::query()->find($expectedCustomerId);

        if (! $customer || ! $this->isCustomerEligible($customer)) {
            return null;
        }

        $reference = $this->resolveSupportedReference($referenceType, $referenceId);

        if ($referenceType !== null && $reference === null) {
            return null;
        }

        if ($reference !== null) {
            $ownsReference = match (true) {
                $reference instanceof Project => (int) $reference->customer_id === (int) $customer->getKey(),
                $reference instanceof Ticket => (int) $reference->customer_id === (int) $customer->getKey(),
                default => false,
            };

            if (! $ownsReference || ! $this->isReferenceAccessible($customer, $reference)) {
                return null;
            }
        }

        return [
            'customer' => $customer,
            'reference' => $reference,
        ];
    }

    private function resolveSupportedReference(?string $referenceType, ?int $referenceId): ?Model
    {
        if ($referenceType === null && $referenceId === null) {
            return null;
        }

        if ($referenceType === null || $referenceId === null) {
            throw new InvalidArgumentException('Customer notification reference type and ID must both be provided.');
        }

        return match ($referenceType) {
            Project::class => Project::query()->find($referenceId),
            Ticket::class => Ticket::query()->find($referenceId),
            default => throw new InvalidArgumentException("Unsupported customer notification reference type: {$referenceType}"),
        };
    }

    /**
     * Retrieve the latest accessible notifications for a customer.
     */
    public function getLatestNotifications(Customer $customer, ?int $limit = null, string $filter = 'all'): Collection
    {
        $this->assertValidFilter($filter);

        $resolvedLimit = max(1, $limit ?? (int) config('customer_portal.notifications.dropdown_limit', 10));

        return $this->applyReadFilter($this->accessibleNotificationsQuery($customer), $filter)
            ->with('reference')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($resolvedLimit)
            ->get();
    }

    /**
     * Retrieve paginated accessible notifications for a customer.
     */
    public function getPaginatedNotifications(Customer $customer, string $filter = 'all', ?int $perPage = null,): LengthAwarePaginator
    {
        $this->assertValidFilter($filter);

        $resolvedPerPage = max(1, $perPage ?? (int) config('customer_portal.notifications.pagination_limit', 20));

        return $this->applyReadFilter($this->accessibleNotificationsQuery($customer), $filter)
            ->with('reference')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($resolvedPerPage);
    }

    /**
     * Retrieve a single accessible notification belonging to the customer.
     */
    public function getNotification(Customer $customer, int $notificationId): ?CustomerNotification
    {
        return $this->accessibleNotificationsQuery($customer)
            ->with('reference')
            ->whereKey($notificationId)
            ->first();
    }

    /**
     * Count unread accessible notifications for the customer.
     */
    public function getUnreadCount(Customer $customer): int
    {
        return $this->accessibleNotificationsQuery($customer)
            ->unread()
            ->count();
    }

    /**
     * Mark a single customer-owned notification as read without overwriting an existing read timestamp.
     */
    public function markAsRead(Customer $customer, CustomerNotification|int $notification): ?CustomerNotification
    {
        $notificationId = $notification instanceof CustomerNotification ? $notification->getKey() : $notification;
        $record = $this->getNotification($customer, (int) $notificationId);

        if (! $record) {
            return null;
        }

        if ($record->read_at === null) {
            CustomerNotification::query()
                ->forCustomer($customer)
                ->whereKey($record->getKey())
                ->whereNull('read_at')
                ->update(['read_at' => now()]);

            $record->refresh();
        }

        return $record;
    }

    /**
     * Mark all unread accessible notifications for the customer as read in a single query.
     */
    public function markAllAsRead(Customer $customer): int
    {
        return $this->accessibleNotificationsQuery($customer)
            ->unread()
            ->update(['read_at' => now()]);
    }

    /**
     * Resolve a safe action URL for a notification, returning null if invalid or unauthorized.
     */
    public function resolveSafeActionUrl(CustomerNotification $notification): ?string
    {
        return rescue(
            fn() => $this->validateActionUrl($notification->action_url, $notification->reference),
            null,
            false
        );
    }

    /**
     * Hydrate transient validated action URLs on a collection of notifications for view rendering.
     *
     * @param  iterable<int, CustomerNotification>  $notifications
     */
    public function attachSafeActionUrls(iterable $notifications): void
    {
        foreach ($notifications as $notification) {
            $notification->setAttribute('safe_action_url', $this->resolveSafeActionUrl($notification));
        }
    }

    /**
     * Validate that an action URL points only to an authorized Customer Portal route.
     */
    public function validateActionUrl(?string $actionUrl, ?Model $reference = null): ?string
    {
        if ($actionUrl === null) {
            return null;
        }

        $trimmed = trim($actionUrl);
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, '//') || str_contains($trimmed, '\\') || preg_match('/[\x00-\x1F\x7F]/', $trimmed)) {
            throw new InvalidArgumentException('Invalid customer notification action URL.');
        }

        $parsed = parse_url($trimmed);
        if ($parsed === false) {
            throw new InvalidArgumentException('Malformed customer notification action URL.');
        }

        if (isset($parsed['scheme']) || isset($parsed['host']) || isset($parsed['user']) || isset($parsed['pass'])) {
            $appHost = parse_url(url('/'), PHP_URL_HOST);
            $appScheme = parse_url(url('/'), PHP_URL_SCHEME);

            if (
                ! isset($parsed['host'])
                || strcasecmp((string) $parsed['host'], (string) $appHost) !== 0
                || (isset($parsed['scheme']) && strcasecmp((string) $parsed['scheme'], (string) $appScheme) !== 0)
            ) {
                throw new InvalidArgumentException('External customer notification action URLs are not allowed.');
            }
        }

        $path = '/' . ltrim((string) ($parsed['path'] ?? ''), '/');
        $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?' . $parsed['query'] : '';

        try {
            $route = app('router')->getRoutes()->match(Request::create($path, 'GET'));
        } catch (HttpExceptionInterface) {
            throw new InvalidArgumentException('Customer notification action URL does not match a valid route.');
        }

        $routeName = $route->getName();
        if (! is_string($routeName) || ! in_array($routeName, self::ALLOWED_ACTION_ROUTES, true)) {
            throw new InvalidArgumentException('Customer notification action URL must target an allowed Customer Portal route.');
        }

        if ($routeName === 'customer.projects.show') {
            if (! $reference instanceof Project || (int) $route->parameter('project') !== (int) $reference->getKey()) {
                throw new InvalidArgumentException('Customer notification action URL does not match the referenced project.');
            }
        }

        if ($routeName === 'customer.tickets.show') {
            if (! $reference instanceof Ticket || (int) $route->parameter('ticket') !== (int) $reference->getKey()) {
                throw new InvalidArgumentException('Customer notification action URL does not match the referenced ticket.');
            }
        }

        return $path . $query;
    }

    private function accessibleNotificationsQuery(Customer $customer): Builder
    {
        return CustomerNotification::query()
            ->forCustomer($customer)
            ->where(function (Builder $query) use ($customer) {
                $query->whereNull('reference_type')
                    ->orWhere(function (Builder $projectQuery) use ($customer) {
                        $projectQuery->where('reference_type', Project::class)
                            ->whereIn('reference_id', $this->projectService->baseCustomerQuery($customer)->select('projects.id'));
                    })
                    ->orWhere(function (Builder $ticketQuery) use ($customer) {
                        $ticketQuery->where('reference_type', Ticket::class)
                            ->whereIn('reference_id', $this->ticketService->baseCustomerQuery($customer)->select('tickets.id'));
                    });
            });
    }

    private function applyReadFilter(Builder $query, string $filter): Builder
    {
        return match ($filter) {
            'read' => $query->read(),
            'unread' => $query->unread(),
            default => $query,
        };
    }

    private function assertValidFilter(string $filter): void
    {
        if (! in_array($filter, self::ALLOWED_FILTERS, true)) {
            throw new InvalidArgumentException("Unsupported customer notification filter: {$filter}");
        }
    }

    private function isSupportedReferenceModel(Model $reference): bool
    {
        return $reference instanceof Project || $reference instanceof Ticket;
    }

    private function isDuplicateConstraintViolation(QueryException $exception): bool
    {
        if ($exception instanceof UniqueConstraintViolationException) {
            return true;
        }

        $sqlState = $exception->errorInfo[0] ?? null;
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        if ($driverCode === 1062 || $sqlState === '23505') {
            return true;
        }

        if ($driverCode === 19) {
            return str_contains($exception->getMessage(), 'UNIQUE constraint failed');
        }

        return false;
    }

    /**
     * Resolve and validate the notification retention period in days.
     */
    public function resolveRetentionDays(mixed $retentionDays = null): int
    {
        $raw = $retentionDays ?? config('customer_portal.notifications.retention_days');

        if (is_bool($raw) || ! is_numeric($raw) || (int) $raw != $raw) {
            throw new InvalidArgumentException('Customer notification retention period must be a positive integer.');
        }

        $days = (int) $raw;
        if ($days < 1) {
            throw new InvalidArgumentException('Customer notification retention period must be at least 1 day.');
        }

        return $days;
    }

    /**
     * Validate the cleanup batch size within safe bounds.
     */
    public function validateCleanupChunkSize(mixed $chunkSize): int
    {
        if (is_bool($chunkSize) || ! is_numeric($chunkSize) || (int) $chunkSize != $chunkSize) {
            throw new InvalidArgumentException('Cleanup batch size must be a positive integer.');
        }

        $size = (int) $chunkSize;
        if ($size < 1 || $size > 10000) {
            throw new InvalidArgumentException('Cleanup batch size must be between 1 and 10000.');
        }

        return $size;
    }

    /**
     * Count read Customer Portal notifications older than the retention cutoff.
     */
    public function countExpiredReadNotifications(mixed $retentionDays = null, ?CarbonInterface $cutoff = null): int
    {
        $days = $this->resolveRetentionDays($retentionDays);
        $resolvedCutoff = $cutoff ?? now()->subDays($days);

        return $this->expiredReadNotificationsQuery($resolvedCutoff)->count();
    }

    /**
     * Hard-delete read Customer Portal notifications older than the retention cutoff in batches.
     * Unread notifications are never deleted.
     */
    public function pruneExpiredReadNotifications(mixed $retentionDays = null, mixed $chunkSize = 1000, ?CarbonInterface $cutoff = null,): int
    {
        $days = $this->resolveRetentionDays($retentionDays);
        $validatedChunk = $this->validateCleanupChunkSize($chunkSize);
        $resolvedCutoff = $cutoff ?? now()->subDays($days);

        $deleted = 0;

        do {
            $batchDeleted = $this->expiredReadNotificationsQuery($resolvedCutoff)
                ->limit($validatedChunk)
                ->delete();

            $deleted += $batchDeleted;
        } while ($batchDeleted > 0);

        return $deleted;
    }

    private function expiredReadNotificationsQuery(CarbonInterface $cutoff): Builder
    {
        return CustomerNotification::query()
            ->whereNotNull('read_at')
            ->where('read_at', '<', $cutoff);
    }
}
