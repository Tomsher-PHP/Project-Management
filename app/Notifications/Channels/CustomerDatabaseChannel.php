<?php

namespace App\Notifications\Channels;

use App\Models\Customer;
use App\Models\Project;
use App\Models\Ticket;
use App\Notifications\CustomerPortal\CustomerPortalNotification;
use App\Services\CustomerPortal\CustomerNotificationService;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class CustomerDatabaseChannel
{
    public function __construct(
        private readonly CustomerNotificationService $customerNotificationService,
    ) {}

    /**
     * Send the queued Customer Portal notification via CustomerNotificationService.
     */
    public function send(object $notifiable, CustomerPortalNotification $notification): void
    {
        if (! $notifiable instanceof Customer) {
            return;
        }

        $expectedCustomerId = $notification->customerId();

        if ((int) $notifiable->getKey() !== $expectedCustomerId) {
            return;
        }

        $customer = Customer::query()->find($expectedCustomerId);

        if (! $customer || ! $this->customerNotificationService->isCustomerEligible($customer)) {
            return;
        }

        $reference = $this->resolveReference(
            $notification->referenceType(),
            $notification->referenceId(),
        );

        if ($notification->referenceType() !== null && $reference === null) {
            return;
        }

        if ($reference !== null) {
            if (! $this->customerOwnsReference($customer, $reference)) {
                return;
            }

            if (! $this->customerNotificationService->isReferenceAccessible($customer, $reference)) {
                return;
            }
        }

        $this->customerNotificationService->createForCustomer(
            customer: $customer,
            type: $notification->notificationType(),
            title: $notification->title(),
            message: $notification->message(),
            reference: $reference,
            data: $notification->data(),
            actionUrl: $notification->actionUrl(),
            dedupeKey: $notification->dedupeKey(),
        );
    }

    private function resolveReference(?string $referenceType, ?int $referenceId): ?Model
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

    private function customerOwnsReference(Customer $customer, Model $reference): bool
    {
        $customerId = (int) $customer->getKey();

        return match (true) {
            $reference instanceof Project => (int) $reference->customer_id === $customerId,
            $reference instanceof Ticket => (int) $reference->customer_id === $customerId,
            default => false,
        };
    }
}
