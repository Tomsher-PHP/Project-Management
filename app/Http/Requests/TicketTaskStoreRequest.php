<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\Ticket;

class TicketTaskStoreRequest extends TaskQuickStoreRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['project_id'] = ['nullable', 'integer'];
        unset($rules['handoff_request_id']);

        return $rules;
    }

    public function validated($key = null, $default = null): mixed
    {
        $validated = parent::validated($key, $default);

        if ($key === null && is_array($validated)) {
            unset($validated['project_id'], $validated['code']);
        }

        return $validated;
    }

    protected function resolveProject(): ?Project
    {
        $ticketId = $this->route('ticket');
        $user = $this->user();

        if (! $ticketId || ! $user) {
            return null;
        }

        return Ticket::query()
            ->accessibleBy($user)
            ->with('project')
            ->whereKey((int) $ticketId)
            ->first()
            ?->project;
    }
}
