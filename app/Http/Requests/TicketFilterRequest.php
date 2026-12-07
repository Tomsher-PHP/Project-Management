<?php

namespace App\Http\Requests;

use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Services\TicketService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TicketFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'search_condition' => ['nullable', 'string', Rule::in(['contains', 'starts_with', 'ends_with', 'equals'])],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'project_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'status_id' => ['nullable', 'integer', 'min:1'],
            'status_type' => ['nullable', 'string', Rule::in(array_keys(TicketStatus::types()))],
            'summary_group' => ['nullable', 'string', Rule::in(array_merge(['all', 'total'], array_keys(TicketStatus::types())))],
            'priority' => ['nullable', 'string', Rule::in(array_keys(Ticket::priorities()))],
            'assigned_to' => ['nullable', 'integer', 'min:1'],
            'assignment' => ['nullable', 'string', Rule::in(['assigned', 'unassigned'])],
            'read_status' => ['nullable', 'string', Rule::in(['read', 'unread'])],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d'],
            'sort_by' => ['nullable', 'string', Rule::in(TicketService::ALLOWED_SORT_COLUMNS)],
            'sort_dir' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', Rule::in(TicketService::ALLOWED_PER_PAGE)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filterParams(): array
    {
        $validated = $this->validated();

        $summaryGroup = $validated['summary_group'] ?? null;
        if ($summaryGroup === 'all' || $summaryGroup === 'total' || $summaryGroup === '') {
            $summaryGroup = null;
        }

        // Prevent conflicting summary card and status_id / status_type filters
        $statusId = isset($validated['status_id']) ? (int) $validated['status_id'] : null;
        $statusType = $validated['status_type'] ?? null;
        if ($summaryGroup !== null) {
            $statusId = null;
            $statusType = $summaryGroup;
        }

        $perPage = isset($validated['per_page']) ? (int) $validated['per_page'] : (int) config('constants.per_page_count', 20);
        if (! in_array($perPage, TicketService::ALLOWED_PER_PAGE, true)) {
            $perPage = 20;
        }

        return [
            'search' => isset($validated['search']) ? trim((string) $validated['search']) : null,
            'search_condition' => $validated['search_condition'] ?? 'contains',
            'customer_id' => isset($validated['customer_id']) ? (int) $validated['customer_id'] : null,
            'project_id' => isset($validated['project_id']) ? (int) $validated['project_id'] : null,
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'status_id' => $statusId,
            'status_type' => $statusType,
            'summary_group' => $summaryGroup,
            'priority' => $validated['priority'] ?? null,
            'assigned_to' => isset($validated['assigned_to']) ? (int) $validated['assigned_to'] : null,
            'assignment' => $validated['assignment'] ?? null,
            'read_status' => $validated['read_status'] ?? null,
            'created_from' => $validated['created_from'] ?? null,
            'created_to' => $validated['created_to'] ?? null,
            'sort_by' => $validated['sort_by'] ?? 'last_internal_activity_at',
            'sort_dir' => strtolower((string) ($validated['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc',
            'per_page' => $perPage,
        ];
    }
}
