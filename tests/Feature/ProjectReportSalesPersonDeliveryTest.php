<?php

namespace Tests\Feature;

use App\Jobs\SendProjectReportDelivery;
use App\Mail\ProjectReportMail;
use App\Models\Customer;
use App\Models\DailyWorkReportDelivery;
use App\Models\DailyWorkReportRecipient;
use App\Models\DailyWorkReportSetting;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\Reports\ProjectReportAutomationService;
use App\Services\Reports\ProjectReportSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProjectReportSalesPersonDeliveryTest extends TestCase
{
    use DatabaseTransactions;

    protected ProjectReportAutomationService $automationService;
    protected ProjectReportSettingService $settingService;
    protected User $adminUser;
    protected ProjectStatus $status;
    protected DailyWorkReportSetting $setting;

    protected function setUp(): void
    {
        parent::setUp();

        $this->automationService = app(ProjectReportAutomationService::class);
        $this->settingService = app(ProjectReportSettingService::class);

        Permission::findOrCreate('report_settings.manage', 'web');

        $this->adminUser = User::factory()->create(['is_active' => true]);
        $this->adminUser->givePermissionTo('report_settings.manage');

        $this->status = ProjectStatus::firstOrCreate(
            ['name' => 'Sales Person Test Status'],
            [
                'color' => '#10b981',
                'type' => ProjectStatus::TYPE_IN_PROGRESS,
                'sort_order' => 1,
                'is_active' => true,
            ]
        );

        $this->setting = DailyWorkReportSetting::create([
            'setting_key' => 'project_report_sales_test_' . uniqid(),
            'report_name' => 'Sales Person Test Report',
            'report_key' => 'project_report',
            'enabled' => true,
            'frequency' => 'daily',
            'delivery_time' => '08:00:00',
            'timezone' => 'Asia/Dubai',
            'reporting_period' => 'all_time',
            'settings' => [
                'schedule' => ['monthly_day' => null],
                'filters' => [
                    'project_status_ids' => [$this->status->id],
                    'date_filter' => 'created_at',
                ],
                'columns' => ['project_name', 'status'],
            ],
        ]);
    }

    public function test_include_sales_person_defaults_to_false_and_persists_on_sync_and_config_update(): void
    {
        $this->actingAs($this->adminUser)
            ->getJson(route('settings.project-reports.recipients.index', $this->setting->id))
            ->assertOk()
            ->assertJsonPath('include_sales_person', false);

        $this->actingAs($this->adminUser)
            ->postJson(route('settings.project-reports.recipients.sync', $this->setting->id), [
                'user_ids' => [],
                'include_sales_person' => true,
            ])
            ->assertOk()
            ->assertJsonPath('include_sales_person', true);

        $this->setting->refresh();
        $this->assertTrue((bool) data_get($this->setting->settings, 'recipients.include_sales_person'));

        // Updating general configuration must preserve recipients.include_sales_person
        $this->settingService->updateConfiguration($this->setting, [
            'report_name' => 'Updated Report Name',
            'frequency' => 'daily',
            'delivery_time' => '09:00',
            'timezone' => 'Asia/Dubai',
            'reporting_period' => 'all_time',
            'project_status_ids' => [$this->status->id],
            'date_filter' => 'created_at',
            'columns' => ['project_name', 'status'],
        ], $this->adminUser->id);

        $this->setting->refresh();
        $this->assertTrue((bool) data_get($this->setting->settings, 'recipients.include_sales_person'));

        // Unchecking persists false
        $this->actingAs($this->adminUser)
            ->postJson(route('settings.project-reports.recipients.sync', $this->setting->id), [
                'user_ids' => [],
            ])
            ->assertOk()
            ->assertJsonPath('include_sales_person', false);

        $this->setting->refresh();
        $this->assertFalse((bool) data_get($this->setting->settings, 'recipients.include_sales_person'));
    }

    public function test_disabled_checkbox_preserves_existing_delivery_behaviour(): void
    {
        Mail::fake();

        $salesPerson = User::factory()->create([
            'name' => 'Sales Person One',
            'email' => 'sales1.' . uniqid() . '@example.com',
            'is_active' => true,
        ]);

        $staticRecipient = User::factory()->create([
            'name' => 'Static Internal',
            'email' => 'static.' . uniqid() . '@example.com',
            'is_active' => true,
        ]);

        DailyWorkReportRecipient::create([
            'report_key' => 'project_report',
            'report_setting_id' => $this->setting->id,
            'user_id' => $staticRecipient->id,
            'name' => $staticRecipient->name,
            'email' => $staticRecipient->email,
            'is_active' => true,
        ]);

        Project::create([
            'name' => 'Project With Sales Person',
            'project_code' => 'PRJ-SP-' . rand(1000, 9999),
            'status_id' => $this->status->id,
            'sales_person_id' => $salesPerson->id,
            'project_flow' => 'agile',
        ]);

        $log = $this->automationService->generateAndDeliver($this->setting);

        $this->assertNotNull($log);
        $this->assertSame('sent', $log->fresh()->status);

        $deliveries = DailyWorkReportDelivery::where('daily_work_report_log_id', $log->id)->get();
        $this->assertCount(1, $deliveries);
        $this->assertSame('project_report', $deliveries->first()->recipient_type);

        Mail::assertSent(ProjectReportMail::class, 1);
        Mail::assertNotSent(ProjectReportMail::class, function (ProjectReportMail $mail) use ($salesPerson) {
            return $mail->hasTo($salesPerson->email);
        });
    }

    public function test_enabled_checkbox_resolves_project_and_customer_sales_persons_groups_projects_and_skips_missing(): void
    {
        Mail::fake();

        $settings = $this->setting->settings;
        $settings['recipients']['include_sales_person'] = true;
        $this->setting->update(['settings' => $settings]);

        $staticInternal = User::factory()->create([
            'name' => 'Static Manager',
            'email' => 'manager.' . uniqid() . '@example.com',
            'is_active' => true,
        ]);

        DailyWorkReportRecipient::create([
            'report_key' => 'project_report',
            'report_setting_id' => $this->setting->id,
            'user_id' => $staticInternal->id,
            'name' => $staticInternal->name,
            'email' => $staticInternal->email,
            'is_active' => true,
        ]);

        $salesAlice = User::factory()->create([
            'name' => 'Alice Sales',
            'email' => 'alice.sales.' . uniqid() . '@example.com',
            'is_active' => true,
        ]);

        $salesBob = User::factory()->create([
            'name' => 'Bob Sales',
            'email' => 'bob.sales.' . uniqid() . '@example.com',
            'is_active' => true,
        ]);

        $inactiveSales = User::factory()->create([
            'name' => 'Inactive Sales',
            'email' => 'inactive.sales.' . uniqid() . '@example.com',
            'is_active' => false,
        ]);

        $customerWithAlice = Customer::create([
            'name' => 'Customer Alice ' . uniqid(),
            'customer_code' => 'CUST-A-' . rand(1000, 9999),
            'sales_person_id' => $salesAlice->id,
        ]);

        $customerWithBob = Customer::create([
            'name' => 'Customer Bob ' . uniqid(),
            'customer_code' => 'CUST-B-' . rand(1000, 9999),
            'sales_person_id' => $salesBob->id,
        ]);

        $customerWithoutSales = Customer::create([
            'name' => 'Customer No Sales ' . uniqid(),
            'customer_code' => 'CUST-N-' . rand(1000, 9999),
            'sales_person_id' => null,
        ]);

        // 1. Project has its own sales person (Alice), even though customer has Bob -> priority goes to project's Alice
        $project1 = Project::create([
            'name' => 'Project One (Alice direct)',
            'project_code' => 'PRJ-A1-' . rand(1000, 9999),
            'status_id' => $this->status->id,
            'customer_id' => $customerWithBob->id,
            'sales_person_id' => $salesAlice->id,
            'project_flow' => 'agile',
        ]);

        // 2. Project has no sales_person_id -> falls back to customer's sales person (Alice)
        //    Should be grouped with Project One into a SINGLE email for Alice
        $project2 = Project::create([
            'name' => 'Project Two (Alice fallback)',
            'project_code' => 'PRJ-A2-' . rand(1000, 9999),
            'status_id' => $this->status->id,
            'customer_id' => $customerWithAlice->id,
            'sales_person_id' => null,
            'project_flow' => 'agile',
        ]);

        // 3. Project for Bob via customer fallback
        $project3 = Project::create([
            'name' => 'Project Three (Bob fallback)',
            'project_code' => 'PRJ-B1-' . rand(1000, 9999),
            'status_id' => $this->status->id,
            'customer_id' => $customerWithBob->id,
            'sales_person_id' => null,
            'project_flow' => 'agile',
        ]);

        // 4. Project with neither project nor customer sales person -> skipped for sales person mail
        $project4 = Project::create([
            'name' => 'Project Four (No sales person)',
            'project_code' => 'PRJ-N1-' . rand(1000, 9999),
            'status_id' => $this->status->id,
            'customer_id' => $customerWithoutSales->id,
            'sales_person_id' => null,
            'project_flow' => 'agile',
        ]);

        // 5. Project with inactive sales person -> skipped for sales person mail
        $project5 = Project::create([
            'name' => 'Project Five (Inactive sales person)',
            'project_code' => 'PRJ-I1-' . rand(1000, 9999),
            'status_id' => $this->status->id,
            'customer_id' => $customerWithoutSales->id,
            'sales_person_id' => $inactiveSales->id,
            'project_flow' => 'agile',
        ]);

        $log = $this->automationService->generateAndDeliver($this->setting);

        $this->assertNotNull($log);
        $this->assertSame('sent', $log->fresh()->status);

        // 1 normal delivery (staticInternal) + 2 sales person deliveries (Alice, Bob) = 3
        $deliveries = DailyWorkReportDelivery::where('daily_work_report_log_id', $log->id)->get();
        $this->assertCount(3, $deliveries);

        Mail::assertSentCount(3);

        // Static recipient receives all 5 projects
        Mail::assertSent(ProjectReportMail::class, function (ProjectReportMail $mail) use ($staticInternal) {
            if (! $mail->hasTo($staticInternal->email)) {
                return false;
            }
            $ids = collect($mail->reportData['projects'])->pluck('id')->all();
            return count($ids) === 5;
        });

        // Alice receives exactly 1 email containing only project1 & project2
        $aliceMails = Mail::sent(ProjectReportMail::class, function (ProjectReportMail $mail) use ($salesAlice) {
            return $mail->hasTo($salesAlice->email);
        });
        $this->assertCount(1, $aliceMails);
        $aliceProjectIds = collect($aliceMails->first()->reportData['projects'])->pluck('id')->all();
        sort($aliceProjectIds);
        $expectedAliceIds = [$project1->id, $project2->id];
        sort($expectedAliceIds);
        $this->assertSame($expectedAliceIds, $aliceProjectIds);
        $this->assertSame(2, (int) $aliceMails->first()->reportData['metadata']['total_projects']);

        // Bob receives exactly 1 email containing only project3
        $bobMails = Mail::sent(ProjectReportMail::class, function (ProjectReportMail $mail) use ($salesBob) {
            return $mail->hasTo($salesBob->email);
        });
        $this->assertCount(1, $bobMails);
        $bobProjectIds = collect($bobMails->first()->reportData['projects'])->pluck('id')->all();
        $this->assertSame([$project3->id], $bobProjectIds);
        $this->assertSame(1, (int) $bobMails->first()->reportData['metadata']['total_projects']);

        // Inactive sales person receives nothing
        Mail::assertNotSent(ProjectReportMail::class, function (ProjectReportMail $mail) use ($inactiveSales) {
            return $mail->hasTo($inactiveSales->email);
        });
    }

    public function test_enabled_checkbox_works_without_static_recipients(): void
    {
        Mail::fake();

        $settings = $this->setting->settings;
        $settings['recipients']['include_sales_person'] = true;
        $this->setting->update(['settings' => $settings]);

        $salesPerson = User::factory()->create([
            'name' => 'Solo Sales',
            'email' => 'solo.sales.' . uniqid() . '@example.com',
            'is_active' => true,
        ]);

        $project = Project::create([
            'name' => 'Solo Sales Project',
            'project_code' => 'PRJ-SOLO-' . rand(1000, 9999),
            'status_id' => $this->status->id,
            'sales_person_id' => $salesPerson->id,
            'project_flow' => 'agile',
        ]);

        $log = $this->automationService->generateAndDeliver($this->setting);

        $this->assertNotNull($log);
        $this->assertSame('sent', $log->fresh()->status);

        $deliveries = DailyWorkReportDelivery::where('daily_work_report_log_id', $log->id)->get();
        $this->assertCount(1, $deliveries);
        $this->assertSame('sales_person', $deliveries->first()->recipient_type);

        Mail::assertSent(ProjectReportMail::class, 1, function (ProjectReportMail $mail) use ($salesPerson, $project) {
            $ids = collect($mail->reportData['projects'])->pluck('id')->all();
            return $mail->hasTo($salesPerson->email) && $ids === [$project->id];
        });
    }
}
