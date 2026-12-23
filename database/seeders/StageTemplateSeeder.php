<?php

namespace Database\Seeders;

use App\Models\ProjectStage;
use App\Models\StageTemplate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StageTemplateSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $templates = [
            [
                'name' => 'General Project',
                'description' => 'Default stage sequence for general projects.',
                'is_default_candidate' => true,
                'stages' => ['Planning', 'Implementation', 'Review', 'Handover'],
            ],
            [
                'name' => 'Website Development',
                'description' => 'End-to-end website design, approval, development, and handover.',
                'stages' => ['Requirement Analysis', 'Planning', 'Design', 'Customer Approval', 'Development', 'Testing', 'Deployed', 'Handover'],
            ],
            [
                'name' => 'E-commerce Development',
                'description' => 'Online store build with third-party integrations and deployment.',
                'stages' => ['Requirement Analysis', 'Planning', 'Design', 'Development', 'Integration', 'Testing', 'Deployed', 'Handover'],
            ],
            [
                'name' => 'Software Development',
                'description' => 'Custom software engineering, integration, testing, and release.',
                'stages' => ['Requirement Analysis', 'Planning', 'Design', 'Development', 'Integration', 'Testing', 'Deployed', 'Handover'],
            ],
            [
                'name' => 'Mobile Application Development',
                'description' => 'Mobile app design, engineering, testing, and store publishing.',
                'stages' => ['Requirement Analysis', 'Planning', 'Design', 'Development', 'Testing', 'Publishing', 'Handover'],
            ],
            [
                'name' => 'Website Maintenance',
                'description' => 'Ongoing audit, maintenance updates, testing, and monitoring.',
                'stages' => ['Research & Audit', 'Planning', 'Maintenance', 'Testing', 'Monitoring'],
            ],
            [
                'name' => 'SEO Services',
                'description' => 'Search audit, strategy, optimisation, and performance reporting.',
                'stages' => ['Research & Audit', 'Strategy', 'Implementation', 'Optimisation', 'Monitoring', 'Reporting'],
            ],
            [
                'name' => 'Social Media Optimisation',
                'description' => 'Channel audit, content preparation, approval, publishing, and reporting.',
                'stages' => ['Research & Audit', 'Strategy', 'Content Preparation', 'Customer Approval', 'Publishing', 'Monitoring', 'Reporting'],
            ],
            [
                'name' => 'Social Media Management',
                'description' => 'Ongoing social planning, creative design, publishing, and reporting.',
                'stages' => ['Planning', 'Content Preparation', 'Design', 'Customer Approval', 'Publishing', 'Monitoring', 'Reporting'],
            ],
            [
                'name' => 'Social Media Marketing',
                'description' => 'Paid social campaigns from audit and creative approval to optimisation.',
                'stages' => ['Research & Audit', 'Strategy', 'Content Preparation', 'Design', 'Customer Approval', 'Campaign Launch', 'Optimisation', 'Reporting'],
            ],
            [
                'name' => 'Technical Support',
                'description' => 'Structured issue investigation, resolution, verification, and review.',
                'stages' => ['Issue Analysis', 'Resolution', 'Testing', 'Review'],
            ],
            [
                'name' => 'Graphic Design',
                'description' => 'Creative brief analysis, planning, design, approval, and handover.',
                'stages' => ['Requirement Analysis', 'Planning', 'Design', 'Customer Approval', 'Handover'],
            ],
        ];

        $hasActiveDefaultTemplate = StageTemplate::query()
            ->where('is_active', true)
            ->where('is_default', true)
            ->exists();

        foreach ($templates as $templateData) {
            $existing = StageTemplate::withTrashed()
                ->where('name', $templateData['name'])
                ->first();

            if ($existing) {
                continue;
            }

            $stageIds = array_map(
                fn (string $stageName): int => $this->resolveStageId($stageName),
                $templateData['stages']
            );

            $isDefault = ! $hasActiveDefaultTemplate && ($templateData['is_default_candidate'] ?? false);
            if ($isDefault) {
                $hasActiveDefaultTemplate = true;
            }

            DB::transaction(function () use ($templateData, $stageIds, $isDefault) {
                $template = StageTemplate::create([
                    'name' => $templateData['name'],
                    'description' => $templateData['description'],
                    'is_default' => $isDefault,
                    'is_active' => true,
                ]);

                foreach (array_values($stageIds) as $index => $stageId) {
                    $template->items()->create([
                        'project_stage_id' => $stageId,
                        'sort_order' => $index + 1,
                    ]);
                }
            });
        }
    }

    private function resolveStageId(string $stageName): int
    {
        $candidates = match ($stageName) {
            'Deployed' => ['Deployed', 'Deployment'],
            default => [$stageName],
        };

        foreach ($candidates as $candidate) {
            $stageId = ProjectStage::withTrashed()
                ->where('name', $candidate)
                ->value('id');

            if ($stageId !== null) {
                return (int) $stageId;
            }
        }

        throw new RuntimeException("Required project stage '{$stageName}' was not found. Run ProjectStageSeeder first.");
    }
}
