<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketCategory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketCategoryService
{
    /**
     * Allowlisted sortable columns.
     *
     * @var array<int, string>
     */
    private const SORTABLE_COLUMNS = [
        'name',
        'code',
        'sort_order',
        'is_default',
        'is_active',
    ];

    /**
     * List ticket categories with search, allowlisted filtering, sorting, and pagination.
     */
    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = TicketCategory::query();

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
        return ((int) TicketCategory::max('sort_order')) + 1;
    }

    /**
     * Create a new custom ticket category.
     */
    public function create(array $data): TicketCategory
    {
        unset($data['code'], $data['is_system']);

        $data['is_system'] = false;
        $data['is_default'] = (bool) ($data['is_default'] ?? false);
        $data['is_active'] = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;

        if ($data['is_default'] && ! $data['is_active']) {
            throw ValidationException::withMessages([
                'is_default' => ['An inactive ticket category cannot be set as default.'],
            ]);
        }

        return DB::transaction(function () use ($data) {
            if ($data['is_default']) {
                $this->clearExistingDefaults();
            }

            return TicketCategory::create($data);
        });
    }

    /**
     * Update an existing ticket category.
     */
    public function update(TicketCategory $ticketCategory, array $data): TicketCategory
    {
        unset($data['code'], $data['is_system']);

        return DB::transaction(function () use ($ticketCategory, $data) {
            $lockedRows = TicketCategory::query()
                ->where(function ($query) use ($ticketCategory) {
                    $query->whereKey($ticketCategory->id)
                        ->orWhere('is_default', true);
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $locked = $lockedRows->firstWhere('id', $ticketCategory->id)
                ?? TicketCategory::whereKey($ticketCategory->id)->lockForUpdate()->firstOrFail();

            $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active;
            $isDefault = array_key_exists('is_default', $data) ? (bool) $data['is_default'] : $locked->is_default;

            if ($locked->is_system && ! $isActive) {
                throw ValidationException::withMessages([
                    'is_active' => ['System ticket categories cannot be deactivated.'],
                ]);
            }

            if ($locked->is_default && ! $isDefault) {
                throw ValidationException::withMessages([
                    'is_default' => ['The current default ticket category cannot be unset without selecting a replacement.'],
                ]);
            }

            if ($locked->is_default && ! $isActive) {
                throw ValidationException::withMessages([
                    'is_active' => ['The current default ticket category cannot be deactivated.'],
                ]);
            }

            if ($isDefault && ! $isActive) {
                throw ValidationException::withMessages([
                    'is_default' => ['An inactive ticket category cannot be set as default.'],
                ]);
            }

            if ($isDefault && ! $locked->is_default) {
                $this->clearExistingDefaults($locked->id);
            }

            $locked->update([
                'name' => $data['name'],
                'color' => $data['color'] ?? null,
                'sort_order' => (int) $data['sort_order'],
                'is_default' => $isDefault,
                'is_active' => $isActive,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Toggle active/inactive status of a ticket category.
     */
    public function toggleStatus(int $id): TicketCategory
    {
        return DB::transaction(function () use ($id) {
            $locked = TicketCategory::whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $newStatus = ! $locked->is_active;

            if (! $newStatus && $locked->is_system) {
                throw ValidationException::withMessages([
                    'is_active' => ['System ticket categories cannot be deactivated.'],
                ]);
            }

            if (! $newStatus && $locked->is_default) {
                throw ValidationException::withMessages([
                    'is_active' => ['The current default ticket category cannot be deactivated.'],
                ]);
            }

            $locked->is_active = $newStatus;
            $locked->save();

            return $locked->refresh();
        });
    }

    /**
     * Soft-delete a custom, non-default ticket category.
     */
    public function delete(TicketCategory $ticketCategory): void
    {
        DB::transaction(function () use ($ticketCategory) {
            $locked = TicketCategory::whereKey($ticketCategory->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->is_system) {
                throw ValidationException::withMessages([
                    'record' => ['System ticket category cannot be deleted.'],
                ]);
            }

            if ($locked->is_default) {
                throw ValidationException::withMessages([
                    'record' => ['The current default ticket category cannot be deleted.'],
                ]);
            }

            if (Ticket::withTrashed()->where('category_id', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'record' => ['This ticket category cannot be deleted because it is associated with existing tickets.'],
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
        $query = TicketCategory::query()->where('is_default', true);

        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }

        $query->lockForUpdate()->get();

        $updateQuery = TicketCategory::query()->where('is_default', true);
        if ($exceptId !== null) {
            $updateQuery->whereKeyNot($exceptId);
        }

        $updateQuery->update(['is_default' => false]);
    }
}
