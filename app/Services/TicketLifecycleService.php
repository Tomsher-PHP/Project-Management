<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketStatus;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class TicketLifecycleService
{
    /**
     * Permitted customer-initiated status type transitions.
     *
     * @var array<string, array<int, string>>
     */
    private const CUSTOMER_ALLOWED_TRANSITIONS = [
        TicketStatus::TYPE_OPEN => [
            TicketStatus::TYPE_CANCELLED,
        ],
        TicketStatus::TYPE_AWAITING_CUSTOMER => [
            TicketStatus::TYPE_IN_PROGRESS,
        ],
        TicketStatus::TYPE_RESOLVED => [
            TicketStatus::TYPE_CLOSED,
            TicketStatus::TYPE_OPEN,
        ],
    ];

    /**
     * Permitted administrator-initiated status type transitions.
     *
     * @var array<string, array<int, string>>
     */
    private const USER_ALLOWED_TRANSITIONS = [
        TicketStatus::TYPE_OPEN => [
            TicketStatus::TYPE_IN_PROGRESS,
            TicketStatus::TYPE_AWAITING_CUSTOMER,
            TicketStatus::TYPE_ON_HOLD,
            TicketStatus::TYPE_RESOLVED,
            TicketStatus::TYPE_CANCELLED,
        ],
        TicketStatus::TYPE_IN_PROGRESS => [
            TicketStatus::TYPE_OPEN,
            TicketStatus::TYPE_AWAITING_CUSTOMER,
            TicketStatus::TYPE_ON_HOLD,
            TicketStatus::TYPE_RESOLVED,
            TicketStatus::TYPE_CANCELLED,
        ],
        TicketStatus::TYPE_AWAITING_CUSTOMER => [
            TicketStatus::TYPE_OPEN,
            TicketStatus::TYPE_IN_PROGRESS,
            TicketStatus::TYPE_ON_HOLD,
            TicketStatus::TYPE_RESOLVED,
            TicketStatus::TYPE_CANCELLED,
        ],
        TicketStatus::TYPE_ON_HOLD => [
            TicketStatus::TYPE_OPEN,
            TicketStatus::TYPE_IN_PROGRESS,
            TicketStatus::TYPE_AWAITING_CUSTOMER,
            TicketStatus::TYPE_RESOLVED,
            TicketStatus::TYPE_CANCELLED,
        ],
        TicketStatus::TYPE_RESOLVED => [
            TicketStatus::TYPE_CLOSED,
            TicketStatus::TYPE_OPEN,
            TicketStatus::TYPE_IN_PROGRESS,
        ],
        TicketStatus::TYPE_CLOSED => [
            TicketStatus::TYPE_OPEN,
        ],
        TicketStatus::TYPE_CANCELLED => [],
    ];

    /**
     * Status types where an administrator may switch between custom statuses of the same type.
     *
     * @var array<int, string>
     */
    private const USER_SAME_TYPE_SWITCHABLE = [
        TicketStatus::TYPE_OPEN,
        TicketStatus::TYPE_IN_PROGRESS,
        TicketStatus::TYPE_AWAITING_CUSTOMER,
        TicketStatus::TYPE_ON_HOLD,
        TicketStatus::TYPE_RESOLVED,
    ];

    public function __construct(
        protected TicketActivityService $ticketActivityService
    ) {}

    /**
     * Determine whether the given actor is permitted to transition between two status types.
     */
    public function canTransition(string $fromType, string $toType, Model $actor): bool
    {
        if (! array_key_exists($fromType, TicketStatus::types()) || ! array_key_exists($toType, TicketStatus::types())) {
            return false;
        }

        if ($fromType === $toType) {
            return false;
        }

        if ($actor instanceof Customer) {
            return in_array($toType, self::CUSTOMER_ALLOWED_TRANSITIONS[$fromType] ?? [], true);
        }

        if ($actor instanceof User) {
            return in_array($toType, self::USER_ALLOWED_TRANSITIONS[$fromType] ?? [], true);
        }

        return false;
    }

    /**
     * Determine whether the given actor can transition from one TicketStatus record to another,
     * including administrator same-type custom status switching.
     */
    public function canTransitionStatus(TicketStatus $fromStatus, TicketStatus $toStatus, Model $actor): bool
    {
        if ((int) $fromStatus->getKey() === (int) $toStatus->getKey()) {
            return false;
        }

        $fromType = (string) $fromStatus->type;
        $toType = (string) $toStatus->type;

        if ($fromType === $toType) {
            return $actor instanceof User
                && in_array($fromType, self::USER_SAME_TYPE_SWITCHABLE, true);
        }

        return $this->canTransition($fromType, $toType, $actor);
    }

    /**
     * Retrieve permitted target static status types for the given source type and actor.
     *
     * @return array<int, string>
     */
    public function allowedTargetTypesFor(string $fromType, Model $actor, bool $includeSameType = false): array
    {
        if ($actor instanceof Customer) {
            return self::CUSTOMER_ALLOWED_TRANSITIONS[$fromType] ?? [];
        }

        if (! ($actor instanceof User)) {
            return [];
        }

        $allowed = self::USER_ALLOWED_TRANSITIONS[$fromType] ?? [];
        if ($includeSameType && in_array($fromType, self::USER_SAME_TYPE_SWITCHABLE, true)) {
            $allowed[] = $fromType;
        }

        return array_values(array_unique($allowed));
    }

    /**
     * Resolve an eligible active, non-deleted TicketStatus for the requested static type.
     */
    public function resolveTargetStatus(string $targetType): ?TicketStatus
    {
        if (! array_key_exists($targetType, TicketStatus::types())) {
            return null;
        }

        if ($targetType === TicketStatus::TYPE_OPEN) {
            return TicketStatus::query()
                ->where('type', TicketStatus::TYPE_OPEN)
                ->where('is_default', true)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->first();
        }

        return TicketStatus::query()
            ->where('type', $targetType)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->first();
    }

    /**
     * Resolve an eligible target status or throw a safe validation error with diagnostics logged.
     */
    public function resolveTargetStatusOrFail(string $targetType, ?Ticket $ticket = null): TicketStatus
    {
        $status = $this->resolveTargetStatus($targetType);

        if (! $status) {
            Log::warning('Ticket lifecycle target status resolution failed.', [
                'ticket_id' => $ticket?->getKey(),
                'target_type' => $targetType,
            ]);

            throw ValidationException::withMessages([
                'status' => ['This ticket action cannot be completed right now because the target status is unavailable.'],
            ]);
        }

        return $status;
    }

    /**
     * Transition a ticket to a target status type or explicit TicketStatus model inside a locked transaction.
     *
     * @param  array{
     *     action?: string,
     *     description?: string,
     *     meta?: array<string, mixed>|null,
     *     is_internal?: bool,
     *     timestamp?: CarbonInterface|null
     * }  $options
     */
    public function changeStatus(
        Ticket $ticket,
        string|TicketStatus $targetStatus,
        Model $actor,
        array $options = []
    ): Ticket {
        if (! ($actor instanceof Customer) && ! ($actor instanceof User)) {
            throw new InvalidArgumentException('Ticket lifecycle actor must be a Customer or User.');
        }

        return DB::transaction(function () use ($ticket, $targetStatus, $actor, $options): Ticket {
            $locked = Ticket::query()
                ->whereKey($ticket->getKey())
                ->with(['status:id,name,color,type,deleted_at'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->trashed()) {
                throw ValidationException::withMessages([
                    'status' => ['This ticket is no longer available for status changes.'],
                ]);
            }

            $currentStatus = $locked->status;
            $currentType = (string) ($currentStatus?->type ?? '');

            $resolvedTarget = $targetStatus instanceof TicketStatus
                ? $targetStatus
                : $this->resolveTargetStatusOrFail($targetStatus, $locked);

            if (! $resolvedTarget->is_active || $resolvedTarget->trashed()) {
                Log::warning('Ticket lifecycle attempted with inactive or deleted target status.', [
                    'ticket_id' => $locked->getKey(),
                    'target_status_id' => $resolvedTarget->getKey(),
                ]);

                throw ValidationException::withMessages([
                    'status' => ['The target ticket status is no longer active.'],
                ]);
            }

            $targetType = (string) $resolvedTarget->type;

            if ($currentStatus && (int) $resolvedTarget->getKey() === (int) $currentStatus->getKey()) {
                return $locked;
            }

            $isAllowed = $currentStatus
                ? $this->canTransitionStatus($currentStatus, $resolvedTarget, $actor)
                : $this->canTransition($currentType, $targetType, $actor);

            if (! $isAllowed) {
                throw ValidationException::withMessages([
                    'status' => ['This ticket cannot be transitioned from its current status.'],
                ]);
            }

            $now = ($options['timestamp'] ?? now()->utc())->copy()->utc();

            $oldValues = [
                'status_id' => $currentStatus?->getKey(),
                'status_name' => $currentStatus?->name,
                'status_type' => $currentType,
            ];

            if ($this->isReopeningTransition($currentType, $targetType)) {
                if ($locked->resolved_at !== null) {
                    $oldValues['resolved_at'] = $locked->resolved_at->toIso8601String();
                }
                if ($locked->closed_at !== null) {
                    $oldValues['closed_at'] = $locked->closed_at->toIso8601String();
                }
            }

            $newValues = [
                'status_id' => $resolvedTarget->getKey(),
                'status_name' => $resolvedTarget->name,
                'status_type' => $targetType,
            ];

            $this->applyLifecycleTimestamps($locked, $currentType, $targetType, $now);

            $locked->status_id = $resolvedTarget->getKey();
            $locked->last_public_activity_at = $now;
            $locked->last_internal_activity_at = $now;
            $locked->save();

            $action = $options['action'] ?? $this->inferActionForTargetType($currentType, $targetType);
            $description = $options['description'] ?? $this->defaultDescription($action, $resolvedTarget, $actor);
            $isInternal = (bool) ($options['is_internal'] ?? false);

            $this->ticketActivityService->record(
                ticket: $locked,
                action: $action,
                actor: $actor,
                description: $description,
                oldValues: $oldValues,
                newValues: $newValues,
                meta: $options['meta'] ?? null,
                isInternal: $isInternal,
                createdAt: $now
            );

            $locked->setRelation('status', $resolvedTarget);

            return $locked;
        });
    }

    /**
     * Resolve an active ticket.
     *
     * @param  array<string, mixed>  $options
     */
    public function resolve(Ticket $ticket, Model $actor, array $options = []): Ticket
    {
        return $this->changeStatus($ticket, TicketStatus::TYPE_RESOLVED, $actor, array_merge([
            'action' => TicketActivity::ACTION_RESOLVED,
            'description' => 'Ticket marked as resolved.',
            'is_internal' => false,
        ], $options));
    }

    /**
     * Close a resolved ticket (e.g., customer resolution confirmation or staff closure).
     *
     * @param  array<string, mixed>  $options
     */
    public function close(Ticket $ticket, Model $actor, array $options = []): Ticket
    {
        return $this->changeStatus($ticket, TicketStatus::TYPE_CLOSED, $actor, array_merge([
            'action' => TicketActivity::ACTION_CLOSED,
            'description' => $actor instanceof Customer
                ? 'Ticket closed after customer confirmation.'
                : 'Ticket closed by Support Team.',
            'is_internal' => false,
        ], $options));
    }

    /**
     * Reopen a resolved or closed ticket.
     *
     * @param  array<string, mixed>  $options
     */
    public function reopen(Ticket $ticket, Model $actor, array $options = []): Ticket
    {
        return $this->changeStatus($ticket, TicketStatus::TYPE_OPEN, $actor, array_merge([
            'action' => TicketActivity::ACTION_REOPENED,
            'description' => $actor instanceof Customer
                ? 'Ticket reopened by customer.'
                : 'Ticket reopened by Support Team.',
            'is_internal' => false,
        ], $options));
    }

    /**
     * Cancel an eligible ticket.
     *
     * @param  array<string, mixed>  $options
     */
    public function cancel(Ticket $ticket, Model $actor, array $options = []): Ticket
    {
        return $this->changeStatus($ticket, TicketStatus::TYPE_CANCELLED, $actor, array_merge([
            'action' => TicketActivity::ACTION_CANCELLED,
            'description' => $actor instanceof Customer
                ? 'Ticket cancelled by customer.'
                : 'Ticket cancelled by Support Team.',
            'is_internal' => false,
        ], $options));
    }

    /**
     * Determine whether a transition represents reopening from Resolved/Closed back to Open/In Progress.
     */
    public function isReopeningTransition(string $fromType, string $toType): bool
    {
        return in_array($fromType, [TicketStatus::TYPE_RESOLVED, TicketStatus::TYPE_CLOSED], true)
            && in_array($toType, [TicketStatus::TYPE_OPEN, TicketStatus::TYPE_IN_PROGRESS], true);
    }

    /**
     * Apply centralised lifecycle timestamp rules without touching read flags or first_staff_response_at.
     */
    protected function applyLifecycleTimestamps(
        Ticket $ticket,
        string $fromType,
        string $toType,
        CarbonInterface $timestamp
    ): void {
        if ($fromType === $toType) {
            return;
        }

        if ($toType === TicketStatus::TYPE_CLOSED) {
            // Preserve existing resolved_at when closing
            $ticket->closed_at = $timestamp;

            return;
        }

        if ($this->isReopeningTransition($fromType, $toType)) {
            $ticket->resolved_at = null;
            $ticket->closed_at = null;
            $ticket->cancelled_at = null;

            return;
        }

        if ($toType === TicketStatus::TYPE_CANCELLED) {
            $ticket->cancelled_at = $timestamp;

            return;
        }

        if ($toType === TicketStatus::TYPE_RESOLVED) {
            $ticket->resolved_at = $timestamp;
        }
    }

    protected function inferActionForTargetType(string $fromType, string $toType): string
    {
        if ($fromType === $toType) {
            return TicketActivity::ACTION_STATUS_CHANGED;
        }

        if ($this->isReopeningTransition($fromType, $toType)) {
            return TicketActivity::ACTION_REOPENED;
        }

        return match ($toType) {
            TicketStatus::TYPE_RESOLVED => TicketActivity::ACTION_RESOLVED,
            TicketStatus::TYPE_CLOSED => TicketActivity::ACTION_CLOSED,
            TicketStatus::TYPE_CANCELLED => TicketActivity::ACTION_CANCELLED,
            default => TicketActivity::ACTION_STATUS_CHANGED,
        };
    }

    protected function defaultDescription(string $action, TicketStatus $targetStatus, ?Model $actor = null): string
    {
        return match ($action) {
            TicketActivity::ACTION_CLOSED => $actor instanceof Customer
                ? 'Ticket closed after customer confirmation.'
                : 'Ticket closed by Support Team.',
            TicketActivity::ACTION_REOPENED => $actor instanceof Customer
                ? 'Ticket reopened by customer.'
                : 'Ticket reopened by Support Team.',
            TicketActivity::ACTION_CANCELLED => $actor instanceof Customer
                ? 'Ticket cancelled by customer.'
                : 'Ticket cancelled by Support Team.',
            TicketActivity::ACTION_RESOLVED => 'Ticket marked as resolved.',
            default => "Ticket status changed to {$targetStatus->name}.",
        };
    }
}
