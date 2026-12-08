<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketStatusService
{
    /**
     * Allowlisted sortable columns.
     *
     * @var array<int, string>
     */
    private const SORTABLE_COLUMNS = [
        'name',
        'code',
        'type',
        'sort_order',
        'is_default',
        'is_active',
    ];

    /**
     * List ticket statuses with search, allowlisted filtering, sorting, and pagination.
     */
    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = TicketStatus::query();

        if (! empty($filters['search'])) {
            $query->filter([
                'search' => $filters['search'],
                'search_condition' => $filters['search_condition'] ?? 'contains',
            ]);
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $isActive = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $query->where('is_active', $isActive);
            }
        }

        if (! empty($filters['type']) && array_key_exists($filters['type'], TicketStatus::types())) {
            $query->where('type', $filters['type']);
        }

        $sortBy = $filters['sort_by'] ?? null;
        if ($sortBy && in_array($sortBy, self::SORTABLE_COLUMNS, true)) {
            $query->sort($filters);
        } else {
            $query->orderBy('sort_order', 'asc')->orderBy('id', 'asc');
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Get the next suggested sort order value.
     */
    public function getNextSortOrder(): int
    {
        return ((int) TicketStatus::max('sort_order')) + 1;
    }

    /**
     * Create a new custom ticket status.
     */
    public function create(array $data): TicketStatus
    {
        unset($data['code'], $data['is_system']);

        $data['is_system'] = false;
        $data['is_default'] = (bool) ($data['is_default'] ?? false);
        $data['is_active'] = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;

        if ($data['is_default']) {
            if (! $data['is_active']) {
                throw ValidationException::withMessages([
                    'is_default' => ['An inactive ticket status cannot be set as default.'],
                ]);
            }

            if (($data['type'] ?? null) !== TicketStatus::TYPE_OPEN) {
                throw ValidationException::withMessages([
                    'is_default' => ['Only an active status with the open type can be selected as default.'],
                ]);
            }
        }

        return DB::transaction(function () use ($data) {
            if ($data['is_default']) {
                $this->clearExistingDefaults();
            }

            return TicketStatus::create($data);
        });
    }

    /**
     * Update an existing ticket status.
     */
    public function update(TicketStatus $ticketStatus, array $data): TicketStatus
    {
        unset($data['code'], $data['is_system']);

        return DB::transaction(function () use ($ticketStatus, $data) {
            $lockedRows = TicketStatus::query()
                ->where(function ($query) use ($ticketStatus) {
                    $query->whereKey($ticketStatus->id)
                        ->orWhere('is_default', true);
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $locked = $lockedRows->firstWhere('id', $ticketStatus->id)
                ?? TicketStatus::whereKey($ticketStatus->id)->lockForUpdate()->firstOrFail();

            $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active;
            $isDefault = array_key_exists('is_default', $data) ? (bool) $data['is_default'] : $locked->is_default;
            $targetType = $data['type'] ?? $locked->type;

            if ($locked->is_system) {
                if (! $isActive) {
                    throw ValidationException::withMessages([
                        'is_active' => ['System ticket statuses cannot be deactivated.'],
                    ]);
                }

                if ($targetType !== $locked->type) {
                    throw ValidationException::withMessages([
                        'type' => ['The type of a system ticket status cannot be modified.'],
                    ]);
                }
            } elseif ($targetType !== $locked->type && Ticket::withTrashed()->where('status_id', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'type' => ['The type of a ticket status associated with existing tickets cannot be modified.'],
                ]);
            }

            if ($locked->is_default && ! $isDefault) {
                throw ValidationException::withMessages([
                    'is_default' => ['The current default ticket status cannot be unset without selecting a replacement.'],
                ]);
            }

            if ($locked->is_default && ! $isActive) {
                throw ValidationException::withMessages([
                    'is_active' => ['The current default ticket status cannot be deactivated.'],
                ]);
            }

            if ($isDefault && ! $isActive) {
                throw ValidationException::withMessages([
                    'is_default' => ['An inactive ticket status cannot be set as default.'],
                ]);
            }

            if ($isDefault && $targetType !== TicketStatus::TYPE_OPEN) {
                $errorKey = $locked->is_default ? 'type' : 'is_default';
                throw ValidationException::withMessages([
                    $errorKey => ['Only an active status with the open type can be selected as default.'],
                ]);
            }

            if ($isDefault && ! $locked->is_default) {
                $this->clearExistingDefaults($locked->id);
            }

            $locked->update([
                'name' => $data['name'],
                'type' => $locked->is_system ? $locked->type : $targetType,
                'color' => $data['color'] ?? null,
                'sort_order' => (int) $data['sort_order'],
                'is_default' => $isDefault,
                'is_active' => $isActive,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Toggle active/inactive status of a ticket status.
     */
    public function toggleStatus(int $id): TicketStatus
    {
        return DB::transaction(function () use ($id) {
            $locked = TicketStatus::whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $newStatus = ! $locked->is_active;

            if (! $newStatus && $locked->is_system) {
                throw ValidationException::withMessages([
                    'is_active' => ['System ticket statuses cannot be deactivated.'],
                ]);
            }

            if (! $newStatus && $locked->is_default) {
                throw ValidationException::withMessages([
                    'is_active' => ['The current default ticket status cannot be deactivated.'],
                ]);
            }

            $locked->is_active = $newStatus;
            $locked->save();

            return $locked->refresh();
        });
    }

    /**
     * Soft-delete a custom, non-default ticket status.
     */
    public function delete(TicketStatus $ticketStatus): void
    {
        DB::transaction(function () use ($ticketStatus) {
            $locked = TicketStatus::whereKey($ticketStatus->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->is_system) {
                throw ValidationException::withMessages([
                    'record' => ['System ticket status cannot be deleted.'],
                ]);
            }

            if ($locked->is_default) {
                throw ValidationException::withMessages([
                    'record' => ['The current default ticket status cannot be deleted.'],
                ]);
            }

            if (Ticket::withTrashed()->where('status_id', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'record' => ['This ticket status cannot be deleted because it is associated with existing tickets.'],
                ]);
            }

            $locked->delete();
        });
    }

    /**
     * Clear existing default flags inside an active transaction with row locking.
     */
    protected function clearExistingDefaults(?int $exceptId = null): void
    {
        $query = TicketStatus::query()->where('is_default', true);

        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }

        $query->lockForUpdate()->get();

        $updateQuery = TicketStatus::query()->where('is_default', true);
        if ($exceptId !== null) {
            $updateQuery->whereKeyNot($exceptId);
        }

        $updateQuery->update(['is_default' => false]);
    }
}
