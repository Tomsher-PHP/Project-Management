<?php

namespace Database\Seeders;

use App\Models\ProjectStage;
use Illuminate\Database\Seeder;

class ProjectStageSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $stages = [
            ['name' => 'Requirement Analysis', 'color' => '#6366F1', 'is_system' => false],
            ['name' => 'Research & Audit', 'color' => '#0EA5E9', 'is_system' => false],
            ['name' => 'Strategy', 'color' => '#8B5CF6', 'is_system' => false],
            ['name' => 'Planning', 'color' => '#000000', 'is_system' => false],
            ['name' => 'Content Preparation', 'color' => '#EC4899', 'is_system' => false],
            ['name' => 'Design', 'color' => '#9B59B6', 'is_system' => false],
            ['name' => 'Customer Approval', 'color' => '#14B8A6', 'is_system' => false],
            ['name' => 'Configuration', 'color' => '#64748B', 'is_system' => false],
            ['name' => 'Development', 'color' => '#3498DB', 'is_system' => false],
            ['name' => 'Implementation', 'color' => '#2563EB', 'is_system' => false],
            ['name' => 'Integration', 'color' => '#0891B2', 'is_system' => false],
            ['name' => 'Testing', 'color' => '#F1C40F', 'is_system' => false],
            ['name' => 'Issue Analysis', 'color' => '#DC2626', 'is_system' => false],
            ['name' => 'Resolution', 'color' => '#16A34A', 'is_system' => false],
            ['name' => 'Review', 'color' => '#F59E0B', 'is_system' => false],
            ['name' => 'Deployment', 'color' => '#E67E22', 'is_system' => false],
            ['name' => 'Publishing', 'color' => '#F97316', 'is_system' => false],
            ['name' => 'Campaign Launch', 'color' => '#EF4444', 'is_system' => false],
            ['name' => 'Optimisation', 'color' => '#10B981', 'is_system' => false],
            ['name' => 'Monitoring', 'color' => '#06B6D4', 'is_system' => false],
            ['name' => 'Reporting', 'color' => '#4F46E5', 'is_system' => false],
            ['name' => 'Maintenance', 'color' => '#2ECC71', 'is_system' => false],
            ['name' => 'Handover', 'color' => '#22C55E', 'is_system' => false],
        ];

        $hasDefaultStage = ProjectStage::query()->where('is_default', true)->exists();
        $nextSortOrder = ((int) ProjectStage::max('sort_order')) + 1;

        foreach ($stages as $stage) {
            $existing = ProjectStage::withTrashed()
                ->where('name', $stage['name'])
                ->first();

            if ($existing) {
                continue;
            }

            $isDefault = ! $hasDefaultStage && $stage['name'] === 'Planning';
            if ($isDefault) {
                $hasDefaultStage = true;
            }

            ProjectStage::create([
                'name' => $stage['name'],
                'code' => ProjectStage::generateUniqueCode(),
                'color' => $stage['color'],
                'sort_order' => $nextSortOrder++,
                'is_default' => $isDefault,
                'is_system' => $stage['is_system'],
                'is_active' => true,
            ]);
        }
    }
}
