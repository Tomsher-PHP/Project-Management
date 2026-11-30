<?php

namespace Database\Seeders;

use App\Models\TicketCategory;
use Illuminate\Database\Seeder;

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

        $hasDefault = TicketCategory::where('is_default', true)->exists();

        foreach ($categories as $category) {
            $existing = TicketCategory::withTrashed()
                ->where(function ($query) use ($category) {
                    $query->where('code', $category['code'])
                        ->orWhere('name', $category['name']);
                })
                ->first();

            if ($existing) {
                if (empty($existing->code)) {
                    $existing->code = TicketCategory::generateUniqueCode();
                    $existing->save();
                }

                continue;
            }

            if ($category['is_default'] && $hasDefault) {
                $category['is_default'] = false;
            }

            $created = TicketCategory::create($category);

            if ($created->is_default) {
                $hasDefault = true;
            }
        }
    }
}
