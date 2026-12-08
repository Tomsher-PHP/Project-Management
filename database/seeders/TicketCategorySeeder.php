<?php

namespace Database\Seeders;

use App\Models\TicketCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;

class TicketCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            [
                'name' => 'General Enquiry',
                'code' => '100001',
                'color' => '#64748B',
                'sort_order' => 1,
                'is_default' => true,
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'name' => 'Technical Issue',
                'code' => '100002',
                'color' => '#EF4444',
                'sort_order' => 2,
                'is_default' => false,
                'is_system' => false,
                'is_active' => true,
            ],
            [
                'name' => 'Bug Report',
                'code' => '100003',
                'color' => '#F97316',
                'sort_order' => 3,
                'is_default' => false,
                'is_system' => false,
                'is_active' => true,
            ],
            [
                'name' => 'Change Request',
                'code' => '100004',
                'color' => '#3B82F6',
                'sort_order' => 4,
                'is_default' => false,
                'is_system' => false,
                'is_active' => true,
            ],
            [
                'name' => 'Feature Request',
                'code' => '100005',
                'color' => '#8B5CF6',
                'sort_order' => 5,
                'is_default' => false,
                'is_system' => false,
                'is_active' => true,
            ],
            [
                'name' => 'Maintenance Request',
                'code' => '100006',
                'color' => '#14B8A6',
                'sort_order' => 6,
                'is_default' => false,
                'is_system' => false,
                'is_active' => true,
            ],
            [
                'name' => 'Other',
                'code' => '100007',
                'color' => '#94A3B8',
                'sort_order' => 7,
                'is_default' => false,
                'is_system' => false,
                'is_active' => true,
            ],
        ];

        $hasValidDefault = TicketCategory::where('is_default', true)
            ->where('is_active', true)
            ->exists();

        foreach ($categories as $category) {
            $existingByCode = TicketCategory::withTrashed()
                ->where('code', $category['code'])
                ->first();

            if ($category['is_system']) {
                if ($existingByCode) {
                    if ($existingByCode->is_system) {
                        continue;
                    }

                    // Reserved code is occupied by an unrelated non-system record; do not overwrite it.
                    Log::warning('Reserved ticket category code collision detected during seeding.', [
                        'reserved_code' => $category['code'],
                        'existing_id' => $existingByCode->id,
                        'seed_name' => $category['name'],
                    ]);

                    $existingSystemByName = TicketCategory::withTrashed()
                        ->where('is_system', true)
                        ->where('name', $category['name'])
                        ->exists();

                    if ($existingSystemByName) {
                        continue;
                    }

                    $category['code'] = TicketCategory::generateUniqueCode();
                } else {
                    $existingSystemByName = TicketCategory::withTrashed()
                        ->where('is_system', true)
                        ->where('name', $category['name'])
                        ->exists();

                    if ($existingSystemByName) {
                        continue;
                    }
                }
            } else {
                if ($existingByCode) {
                    // Preserve existing customisations and never auto-restore soft-deleted optional categories.
                    continue;
                }

                $existingByName = TicketCategory::withTrashed()
                    ->where('name', $category['name'])
                    ->exists();

                if ($existingByName) {
                    continue;
                }
            }

            if ($category['is_default'] && $hasValidDefault) {
                $category['is_default'] = false;
            }

            $created = TicketCategory::create($category);

            if ($created->is_default && $created->is_active) {
                $hasValidDefault = true;
            }
        }
    }
}
