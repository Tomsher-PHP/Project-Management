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
            return true;
        }

        return false;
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

            if (! $this->canTransition($currentType, $targetType, $actor)) {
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

            if ($currentType === TicketStatus::TYPE_RESOLVED && $targetType === TicketStatus::TYPE_OPEN && $locked->resolved_at !== null) {
                $oldValues['resolved_at'] = $locked->resolved_at->toIso8601String();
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
            $description = $options['description'] ?? $this->defaultDescription($action, $resolvedTarget);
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
     * Close a resolved ticket (e.g., customer resolution confirmation).
     *
     * @param  array<string, mixed>  $options
     */
    public function close(Ticket $ticket, Model $actor, array $options = []): Ticket
    {
        return $this->changeStatus($ticket, TicketStatus::TYPE_CLOSED, $actor, array_merge([
            'action' => TicketActivity::ACTION_CLOSED,
            'description' => $actor instanceof Customer
                ? 'Ticket closed after customer confirmation.'
                : 'Ticket closed.',
            'is_internal' => false,
        ], $options));
    }

    /**
     * Reopen a resolved ticket back to the active default Open status.
     *
     * @param  array<string, mixed>  $options
     */
    public function reopen(Ticket $ticket, Model $actor, array $options = []): Ticket
    {
        return $this->changeStatus($ticket, TicketStatus::TYPE_OPEN, $actor, array_merge([
            'action' => TicketActivity::ACTION_REOPENED,
            'description' => $actor instanceof Customer
                ? 'Ticket reopened by customer.'
                : 'Ticket reopened.',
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
                : 'Ticket cancelled.',
            'is_internal' => false,
        ], $options));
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
        if ($toType === TicketStatus::TYPE_CLOSED) {
            // Preserve existing resolved_at when confirming resolution
            $ticket->closed_at = $timestamp;

            return;
        }

        if ($fromType === TicketStatus::TYPE_RESOLVED && $toType === TicketStatus::TYPE_OPEN) {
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
        if ($fromType === TicketStatus::TYPE_RESOLVED && $toType === TicketStatus::TYPE_OPEN) {
            return TicketActivity::ACTION_REOPENED;
        }

        return match ($toType) {
            TicketStatus::TYPE_RESOLVED => TicketActivity::ACTION_RESOLVED,
            TicketStatus::TYPE_CLOSED => TicketActivity::ACTION_CLOSED,
            TicketStatus::TYPE_CANCELLED => TicketActivity::ACTION_CANCELLED,
            default => TicketActivity::ACTION_STATUS_CHANGED,
        };
    }

    protected function defaultDescription(string $action, TicketStatus $targetStatus): string
    {
        return match ($action) {
            TicketActivity::ACTION_CLOSED => 'Ticket closed after customer confirmation.',
            TicketActivity::ACTION_REOPENED => 'Ticket reopened.',
            TicketActivity::ACTION_CANCELLED => 'Ticket cancelled.',
            TicketActivity::ACTION_RESOLVED => 'Ticket marked as resolved.',
            default => "Ticket status changed to {$targetStatus->name}.",
        };
    }
}
