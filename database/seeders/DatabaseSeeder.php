<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's all system resources.
     */
    public function run(): void
    {
        $this->call([
            // Configuration related seeders
            ConfigurationSeeder::class,

            // User and role related seeders
            RolePermissionSeeder::class,
            SuperAdminUserSeeder::class,

            // Team related seeders
            DefaultShiftSeeder::class,

            // Organization related seeders
            DepartmentSeeder::class,
            DesignationSeeder::class,
            TechnologySeeder::class,
            ProjectCategorySeeder::class,
            IndustrySeeder::class,
            CustomerProfileGradeSeeder::class,

            // Project related seeders
            ServiceGroupSeeder::class,
            ServiceTypeSeeder::class,
            ProjectStatusSeeder::class,
            TaskStatusSeeder::class,
            TaskTypeSeeder::class,
            TaskModeSeeder::class,
            ProjectStageSeeder::class,
            StageTemplateSeeder::class,
            TagsSeeder::class,
            AgileMilestoneSeeder::class,
            SprintGroupSeeder::class,
            AgileSprintSeeder::class,
            AgileMilestoneStatusSeeder::class,
            AgileSprintStatusSeeder::class,
            KpiSeeder::class,
            HandoffPurposesSeeder::class,
            SystemProjectSeeder::class,

            // Hosting related seeders
            HostingProviderSeeder::class,
            HostingServiceSeeder::class,
            HostingServiceStatusSeeder::class,
            HostingBillingCycleSeeder::class,
            HostingEnvironmentSeeder::class,

            // Appraisal related seeders
            AppraisalQuestionUnitSeeder::class,

            // Meeting related seeders
            MeetingSettingsSeeder::class,
            MeetingStatusSeeder::class,

            // Country related seeders
            CountrySeeder::class,
            LeaveTypeSeeder::class,
            BroadcastCategorySeeder::class,

            // Notification related seeders
            ProjectNotificationDefaultSeeder::class,

            // Ticket related seeders
            TicketCategorySeeder::class,
            TicketStatusSeeder::class,

            // SMO related seeders
            SmoPlatformSeeder::class,
            SmoContentTypeSeeder::class,
        ]);
    }
}
