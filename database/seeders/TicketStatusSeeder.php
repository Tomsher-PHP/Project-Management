<?php

namespace Database\Seeders;

use App\Models\TicketStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;

class TicketStatusSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $statuses = [
            [
                'name' => 'Open',
                'code' => '200001',
                'type' => TicketStatus::TYPE_OPEN,
                'color' => '#3B82F6',
                'sort_order' => 1,
                'is_default' => true,
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'name' => 'In Progress',
                'code' => '200002',
                'type' => TicketStatus::TYPE_IN_PROGRESS,
                'color' => '#F59E0B',
                'sort_order' => 2,
                'is_default' => false,
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'name' => 'Awaiting Customer',
                'code' => '200003',
                'type' => TicketStatus::TYPE_AWAITING_CUSTOMER,
                'color' => '#8B5CF6',
                'sort_order' => 3,
                'is_default' => false,
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'name' => 'On Hold',
                'code' => '200004',
                'type' => TicketStatus::TYPE_ON_HOLD,
                'color' => '#64748B',
                'sort_order' => 4,
                'is_default' => false,
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'name' => 'Resolved',
                'code' => '200005',
                'type' => TicketStatus::TYPE_RESOLVED,
                'color' => '#14B8A6',
                'sort_order' => 5,
                'is_default' => false,
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'name' => 'Closed',
                'code' => '200006',
                'type' => TicketStatus::TYPE_CLOSED,
                'color' => '#22C55E',
                'sort_order' => 6,
                'is_default' => false,
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'name' => 'Cancelled',
                'code' => '200007',
                'type' => TicketStatus::TYPE_CANCELLED,
                'color' => '#EF4444',
                'sort_order' => 7,
                'is_default' => false,
                'is_system' => true,
                'is_active' => true,
            ],
        ];

        $hasValidDefault = TicketStatus::where('is_default', true)
            ->where('is_active', true)
            ->where('type', TicketStatus::TYPE_OPEN)
            ->exists();

        foreach ($statuses as $status) {
            $existingByCode = TicketStatus::withTrashed()
                ->where('code', $status['code'])
                ->first();

            if ($existingByCode) {
                if ($existingByCode->is_system) {
                    continue;
                }

                // Reserved code is occupied by an unrelated non-system record; do not overwrite it.
                Log::warning('Reserved ticket status code collision detected during seeding.', [
                    'reserved_code' => $status['code'],
                    'existing_id' => $existingByCode->id,
                    'seed_name' => $status['name'],
                ]);

                $existingSystemByName = TicketStatus::withTrashed()
                    ->where('is_system', true)
                    ->where('name', $status['name'])
                    ->exists();

                if ($existingSystemByName) {
                    continue;
                }

                $status['code'] = TicketStatus::generateUniqueCode();
            } else {
                $existingSystemByName = TicketStatus::withTrashed()
                    ->where('is_system', true)
                    ->where('name', $status['name'])
                    ->exists();

                if ($existingSystemByName) {
                    continue;
                }
            }

            if ($status['is_default'] && $hasValidDefault) {
                $status['is_default'] = false;
            }

            $created = TicketStatus::create($status);

            if ($created->is_default && $created->is_active && $created->type === TicketStatus::TYPE_OPEN) {
                $hasValidDefault = true;
            }
        }
    }
}
