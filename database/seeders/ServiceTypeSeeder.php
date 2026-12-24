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
                    'Redevelopment & Redesign',
                    'Customisation & Enhancement',
                    'Integration',
                    'Migration & Upgrade',
                    'Automation',
                ],
            ],

            ServiceGroup::MAINTENANCE => [
                'color' => '#16A34A',
                'types' => [
                    'Annual Maintenance (AMC)',
                    'Monthly Maintenance',
                    'On-demand Maintenance',
                    'Content Updates',
                    'Security & Performance Maintenance',
                ],
            ],

            ServiceGroup::SEO => [
                'color' => '#7C3AED',
                'types' => [
                    'SEO Audit',
                    'On-page & Technical SEO',
                    'Off-page SEO',
                    'Local SEO',
                    'AI Search Optimisation',
                    'Ongoing SEO Management',
                ],
            ],

            ServiceGroup::SMO => [
                'color' => '#0891B2',
                'types' => [
                    'Profile Optimisation',
                    'Account Management',
                    'Content Creation & Publishing',
                    'Community Management',
                    'Organic Growth',
                ],
            ],

            ServiceGroup::SMM => [
                'color' => '#DB2777',
                'types' => [
                    'Campaign Setup',
                    'Campaign Management',
                    'Lead Generation',
                    'Brand Awareness',
                    'Sales & Conversion',
                ],
            ],

            ServiceGroup::SUPPORT => [
                'color' => '#EA580C',
                'types' => [
                    'Technical Support',
                    'Troubleshooting & Bug Fixing',
                    'Emergency Support',
                    'Deployment & Configuration',
                    'Training & Onboarding',
                ],
            ],

            ServiceGroup::OTHER => [
                'color' => '#64748B',
                'types' => [
                    'Consultation',
                    'Audit & Assessment',
                    'Subscription & Renewal',
                    'Procurement',
                    'Creative & Documentation',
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
