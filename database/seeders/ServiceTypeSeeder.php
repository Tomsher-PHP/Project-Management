<?php

namespace Database\Seeders;

use App\Models\ServiceGroup;
use App\Models\ServiceType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ServiceTypeSeeder extends Seeder
{
    public function run(): void
    {
        $groups = [
            ServiceGroup::DEVELOPMENT => [
                'color' => '#2563EB',
                'types' => [
                    'New Development',
                    'Redevelopment',
                    'Redesign',
                    'Customisation',
                    'Feature Enhancement',
                    'Third-party Integration',
                    'Migration',
                    'Version Upgrade',
                    'Automation',
                    'Product Implementation',
                    'Proof of Concept',
                ],
            ],

            ServiceGroup::MAINTENANCE => [
                'color' => '#16A34A',
                'types' => [
                    'Annual Maintenance (AMC)',
                    'Monthly Maintenance',
                    'On-demand Maintenance',
                    'Preventive Maintenance',
                    'Corrective Maintenance',
                    'Security Maintenance',
                    'Performance Optimisation',
                    'Content Updates',
                    'Infrastructure Maintenance',
                ],
            ],

            ServiceGroup::SEO => [
                'color' => '#7C3AED',
                'types' => [
                    'SEO Audit',
                    'On-page Optimisation',
                    'Off-page Optimisation',
                    'Technical Optimisation',
                    'Local Search Optimisation',
                    'Content Optimisation',
                    'International Search Optimisation',
                    'AI Search Optimisation',
                    'Ongoing SEO Management',
                ],
            ],

            ServiceGroup::SMO => [
                'color' => '#0891B2',
                'types' => [
                    'Profile Optimisation',
                    'Account Management',
                    'Content Planning',
                    'Content Creation',
                    'Content Publishing',
                    'Community Management',
                    'Organic Growth',
                    'Reputation Management',
                ],
            ],

            ServiceGroup::SMM => [
                'color' => '#DB2777',
                'types' => [
                    'Campaign Setup',
                    'Campaign Management',
                    'Campaign Optimisation',
                    'Lead Generation',
                    'Brand Awareness',
                    'Sales & Conversion',
                    'Retargeting',
                    'Audience Growth',
                ],
            ],

            ServiceGroup::SUPPORT => [
                'color' => '#EA580C',
                'types' => [
                    'Technical Assistance',
                    'Troubleshooting',
                    'Bug Fixing',
                    'Incident Resolution',
                    'Emergency Support',
                    'Configuration Support',
                    'Deployment Support',
                    'User Support',
                    'Training & Onboarding',
                    'SLA-based Support',
                ],
            ],

            ServiceGroup::OTHER => [
                'color' => '#64748B',
                'types' => [
                    'Setup & Configuration',
                    'Consultation',
                    'Research & Analysis',
                    'Audit & Assessment',
                    'Subscription',
                    'Renewal',
                    'Procurement',
                    'Creative Production',
                    'Documentation',
                    'Data Processing',
                    'Managed Services',
                ],
            ],
        ];

        DB::transaction(function () use ($groups) {
            foreach ($groups as $groupCode => $config) {

                $serviceGroup = ServiceGroup::where(
                    'code',
                    $groupCode
                )->first();

                if (!$serviceGroup) {
                    throw new RuntimeException(
                        "Service group not found: {$groupCode}"
                    );
                }

                foreach ($config['types'] as $index => $name) {

                    $exists = ServiceType::withTrashed()
                        ->where('service_group_id', $serviceGroup->id)
                        ->where('name', $name)
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    ServiceType::create([
                        'service_group_id' => $serviceGroup->id,
                        'name' => $name,
                        'code' => ServiceType::generateUniqueCode(),
                        'color' => $config['color'],
                        'sort_order' => $index + 1,
                        'is_active' => true,
                    ]);
                }
            }
        });
    }
}
