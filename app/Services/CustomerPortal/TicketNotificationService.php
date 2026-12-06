<?php

namespace App\Services\CustomerPortal;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\TicketStatus;
use App\Models\User;
use App\Notifications\CustomerPortal\CustomerPortalNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class TicketNotificationService
{
    public function __construct(
        private readonly CustomerNotificationService $customerNotificationService,
    ) {}

    public function notifyTicketCreated(Ticket $ticket, Model $actor): bool
    {
        if (! $actor instanceof User) {
            return false;
        }

        return $this->dispatch(
            ticket: $ticket,
            type: CustomerNotification::TYPE_TICKET_CREATED,
            title: 'New ticket created',
            message: "A new ticket #{$ticket->ticket_number} has been created for you.",
            data: [
                'ticket_id' => (int) $ticket->getKey(),
                'ticket_number' => (string) $ticket->ticket_number,
            ],
            dedupeKey: "ticket:{$ticket->getKey()}:created",
        );
    }

    public function notifyTicketReply(Ticket $ticket, TicketMessage $message, Model $actor): bool
    {
        if (! $actor instanceof User) {
            return false;
        }

        if (
            $message->is_internal
            || $message->message_type === TicketMessage::TYPE_INTERNAL_NOTE
            || $message->message_type !== TicketMessage::TYPE_STAFF_REPLY
        ) {
            return false;
        }

        return $this->dispatch(
            ticket: $ticket,
            type: CustomerNotification::TYPE_TICKET_REPLY,
            title: 'New ticket reply',
            message: "A new reply has been added to your ticket #{$ticket->ticket_number}.",
            data: [
                'ticket_id' => (int) $ticket->getKey(),
                'ticket_number' => (string) $ticket->ticket_number,
                'message_id' => (int) $message->getKey(),
            ],
            dedupeKey: "ticket:{$ticket->getKey()}:reply:{$message->getKey()}",
        );
    }

    public function notifyTicketStatusChanged(Ticket $ticket, Model $actor, TicketStatus $previousStatus, TicketStatus $newStatus, ?int $activityId = null,): bool
    {
        if (! $actor instanceof User) {
            return false;
        }

        if ((int) $previousStatus->getKey() === (int) $newStatus->getKey()) {
            return false;
        }

        [$title, $message] = $this->formatStatusChangedContent($ticket, $previousStatus, $newStatus);

        return $this->dispatch(
            ticket: $ticket,
            type: CustomerNotification::TYPE_TICKET_STATUS_CHANGED,
            title: $title,
            message: $message,
            data: [
                'ticket_id' => (int) $ticket->getKey(),
                'ticket_number' => (string) $ticket->ticket_number,
                'previous_status_id' => (int) $previousStatus->getKey(),
                'previous_status_name' => (string) $previousStatus->name,
                'new_status_id' => (int) $newStatus->getKey(),
                'new_status_name' => (string) $newStatus->name,
            ],
            dedupeKey: $activityId ? "ticket:{$ticket->getKey()}:status-change:{$activityId}" : null,
        );
    }

    public function notifyTicketReopened(Ticket $ticket, Model $actor, TicketStatus $previousStatus, TicketStatus $newStatus, ?int $activityId = null,): bool
    {
        if (! $actor instanceof User) {
            return false;
        }

        return $this->dispatch(
            ticket: $ticket,
            type: CustomerNotification::TYPE_TICKET_REOPENED,
            title: 'Ticket reopened',
            message: "Your ticket #{$ticket->ticket_number} has been reopened.",
            data: [
                'ticket_id' => (int) $ticket->getKey(),
                'ticket_number' => (string) $ticket->ticket_number,
                'previous_status_id' => (int) $previousStatus->getKey(),
                'new_status_id' => (int) $newStatus->getKey(),
            ],
            dedupeKey: $activityId ? "ticket:{$ticket->getKey()}:reopened:{$activityId}" : null,
        );
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function formatStatusChangedContent(Ticket $ticket, TicketStatus $previousStatus, TicketStatus $newStatus,): array
    {
        if (in_array($newStatus->type, [TicketStatus::TYPE_RESOLVED, TicketStatus::TYPE_CLOSED], true)) {
            return [
                'Ticket completed',
                "Your ticket #{$ticket->ticket_number} has been marked as completed.",
            ];
        }

        if ($newStatus->type === TicketStatus::TYPE_CANCELLED) {
            return [
                'Ticket cancelled',
                "Your ticket #{$ticket->ticket_number} has been cancelled.",
            ];
        }

        return [
            'Ticket status updated',
            "The status of your ticket #{$ticket->ticket_number} has changed from {$previousStatus->name} to {$newStatus->name}.",
        ];
    }

    private function dispatch(Ticket $ticket, string $type, string $title, string $message, array $data, ?string $dedupeKey,): bool
    {
        if (! $ticket->customer_id) {
            return false;
        }

        $expectedCustomerId = (int) $ticket->customer_id;

        try {
            $customer = $ticket->relationLoaded('customer') && $ticket->customer instanceof Customer
                ? $ticket->customer
                : Customer::query()->find($expectedCustomerId);

            if (! $customer || (int) $customer->getKey() !== $expectedCustomerId) {
                return false;
            }

            if (! $this->customerNotificationService->isCustomerEligible($customer)) {
                return false;
            }

            $customer->notify(new CustomerPortalNotification(
                customerId: $expectedCustomerId,
                type: $type,
                title: $title,
                message: $message,
                referenceType: Ticket::class,
                referenceId: (int) $ticket->getKey(),
                actionUrl: route('customer.tickets.show', $ticket, false),
                data: $data,
                dedupeKey: $dedupeKey,
            ));

            return true;
        } catch (\Throwable $exception) {
            Log::error('Customer portal ticket notification dispatch failed.', [
                'ticket_id' => (int) $ticket->getKey(),
                'type' => $type,
                'exception_class' => $exception::class,
            ]);

            return false;
        }
    }
}
