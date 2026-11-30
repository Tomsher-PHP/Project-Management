<?php

namespace App\Http\Requests\CustomerPortal;

use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Services\CustomerPortal\TicketService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TicketFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('search') && is_string($this->input('search'))) {
            $this->merge([
                'search' => trim($this->input('search')),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'project_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'status_id' => ['nullable', 'integer', 'min:1'],
            'status_type' => ['nullable', 'string', Rule::in(array_keys(TicketStatus::types()))],
            'status_group' => ['nullable', 'string', Rule::in(['open', 'awaiting_customer', 'resolved'])],
            'priority' => ['nullable', 'string', Rule::in(array_keys(Ticket::priorities()))],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date', 'after_or_equal:created_from'],
            'sort_by' => ['nullable', 'string', Rule::in(TicketService::ALLOWED_SORT_COLUMNS)],
            'sort_dir' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in(TicketService::ALLOWED_PER_PAGE)],
        ];
    }

    /**
     * Return sanitized filter values for CustomerPortal\TicketService.
     *
     * @return array<string, mixed>
     */
    public function filterParams(): array
    {
        $validated = $this->validated();

        return [
            'search' => $validated['search'] ?? '',
            'project_id' => isset($validated['project_id']) ? (int) $validated['project_id'] : null,
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'status_id' => isset($validated['status_id']) ? (int) $validated['status_id'] : null,
            'status_type' => $validated['status_type'] ?? null,
            'status_group' => $validated['status_group'] ?? null,
            'priority' => $validated['priority'] ?? null,
            'created_from' => $validated['created_from'] ?? null,
            'created_to' => $validated['created_to'] ?? null,
            'sort_by' => $validated['sort_by'] ?? null,
            'sort_dir' => $validated['sort_dir'] ?? 'asc',
            'per_page' => isset($validated['per_page']) ? (int) $validated['per_page'] : TicketService::DEFAULT_PER_PAGE,
        ];
    }
}
