<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketActivity;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class TicketActivityService
{
    /**
     * Record a structured ticket activity entry.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     * @param  array<string, mixed>|null  $meta
     */
    public function record(
        Ticket $ticket,
        string $action,
        ?Model $actor = null,
        ?string $description = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?array $meta = null,
        bool $isInternal = true,
        ?CarbonInterface $createdAt = null
    ): TicketActivity {
        if (! array_key_exists($action, TicketActivity::actions())) {
            throw new InvalidArgumentException("Unsupported ticket activity action [{$action}].");
        }

        return TicketActivity::create([
            'ticket_id' => $ticket->getKey(),
            'actor_type' => $actor ? get_class($actor) : null,
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'meta' => $meta,
            'is_internal' => $isInternal,
            'created_at' => ($createdAt ?? now()->utc()),
        ]);
    }
}
