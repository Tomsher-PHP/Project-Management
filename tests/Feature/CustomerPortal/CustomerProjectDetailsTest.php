<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\ProjectStage;
use App\Models\ProjectStageHistory;
use App\Models\ProjectStatus;
use App\Models\ProjectStatusHistory;
use App\Models\ProjectTimeline;
use App\Models\ServiceGroup;
use App\Models\ServiceType;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CustomerProjectDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_visitor_is_redirected_to_customer_login(): void
    {
        $this->get(route('customer.projects.show', 1))
            ->assertRedirect(route('customer.login'));
    }

    public function test_disabled_and_inactive_customers_cannot_access_project_details(): void
    {
        $status = $this->createStatus('Active', ProjectStatus::TYPE_IN_PROGRESS, false);

        $disabledCustomer = $this->createEligibleCustomer(['username' => 'det_disabled_u', 'login_enabled' => true]);
        $project1 = Project::factory()->create([
            'customer_id' => $disabledCustomer->id,
            'status_id' => $status->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);
        $jar1 = $this->signInCustomerWithJar($disabledCustomer);
        Customer::query()->whereKey($disabledCustomer->id)->update(['login_enabled' => false]);

        $this->sendWithJar('GET', route('customer.projects.show', $project1->id, false), $jar1)
            ->assertRedirect(route('customer.login'));

        $inactiveCustomer = $this->createEligibleCustomer(['username' => 'det_inactive_u', 'is_active' => true]);
        $project2 = Project::factory()->create([
            'customer_id' => $inactiveCustomer->id,
            'status_id' => $status->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);
        $jar2 = $this->signInCustomerWithJar($inactiveCustomer);
        Customer::query()->whereKey($inactiveCustomer->id)->update(['is_active' => false]);

        $this->sendWithJar('GET', route('customer.projects.show', $project2->id, false), $jar2)
            ->assertRedirect(route('customer.login'));
    }

    public function test_employee_and_customer_sessions_do_not_cross_grant_project_details_access(): void
    {
        config(['session.driver' => 'database']);

        $employee = User::factory()->create([
            'is_active' => true,
            'delete_status' => false,
            'password' => Hash::make('EmpPass123!'),
        ]);
        $customer = $this->createEligibleCustomer([
            'username' => 'det_iso_cust',
            'password' => Hash::make('CustPass123!'),
        ]);
        $status = $this->createStatus('Active', ProjectStatus::TYPE_IN_PROGRESS, false);
        $project = Project::factory()->create([
            'customer_id' => $customer->id,
            'status_id' => $status->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);

        // Employee-only session cannot open Customer Portal project details
        $empJar = [];
        $pmsLogin = $this->sendWithJar('GET', route('login', [], false), $empJar);
        preg_match('/name="_token"\s+value="([^"]+)"/', $pmsLogin->getContent(), $pmsMatches);
        $this->sendWithJar('POST', route('login.post', [], false), $empJar, [
            '_token' => $pmsMatches[1] ?? '',
            'email' => $employee->email,
            'password' => 'EmpPass123!',
        ])->assertRedirect();

        $this->sendWithJar('GET', route('customer.projects.show', $project->id, false), $empJar)
            ->assertRedirect(route('customer.login'));

        // Customer-only session cannot open PMS admin project edit page
        $custJar = [];
        $custLogin = $this->sendWithJar('GET', route('customer.login', [], false), $custJar);
        preg_match('/name="_token"\s+value="([^"]+)"/', $custLogin->getContent(), $custMatches);
        $this->sendWithJar('POST', route('customer.login.store', [], false), $custJar, [
            '_token' => $custMatches[1] ?? '',
            'username' => 'det_iso_cust',
            'password' => 'CustPass123!',
        ])->assertRedirect(route('customer.dashboard'));

        $this->sendWithJar('GET', route('projects.edit', $project->id, false), $custJar)
            ->assertRedirect(route('login'));
    }

    public function test_customer_can_view_own_active_and_completed_project_details_with_overview_and_back_navigation(): void
    {
        $customer = $this->createEligibleCustomer(['username' => 'det_view_cust']);
        $status = $this->createStatus('In Progress', ProjectStatus::TYPE_IN_PROGRESS, false);
        $completedStatus = $this->createStatus('Completed', ProjectStatus::TYPE_COMPLETED, true);
        $stage = ProjectStage::query()->create([
            'name' => 'Development Stage',
            'code' => ProjectStage::generateUniqueCode(),
            'color' => '#3b82f6',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $category = ProjectCategory::query()->create([
            'name' => 'Portal Category',
            'code' => ProjectCategory::generateUniqueCode(),
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $serviceGroup = ServiceGroup::query()->create([
            'code' => 'SG-DET-1',
            'name' => 'Details Service Group',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $serviceType = ServiceType::query()->create([
            'service_group_id' => $serviceGroup->id,
            'name' => 'Custom Portal Dev',
            'color' => '#22c55e',
            'is_active' => true,
        ]);

        $customerEndDate = now()->addDays(30)->startOfDay();
        $formattedDeliveryDate = AppServiceProvider::formatAppDate($customerEndDate);

        $project = Project::factory()->create([
            'name' => 'Customer Portal Upgrade',
            'project_code' => 'PRJ-DET-001',
            'customer_id' => $customer->id,
            'status_id' => $status->id,
            'project_stage_id' => $stage->id,
            'project_category_ids' => [$category->id],
            'customer_end_date' => $customerEndDate,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);
        $project->serviceTypes()->attach($serviceType->id);

        $completedProject = Project::factory()->create([
            'name' => 'Completed Legacy Project',
            'project_code' => 'PRJ-DET-002',
            'customer_id' => $customer->id,
            'status_id' => $completedStatus->id,
            'project_stage_id' => null,
            'customer_end_date' => null,
            'end_date' => now()->addDays(90),
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);

        $jar = $this->signInCustomerWithJar($customer);

        // Active project with preserved back query parameters
        $response = $this->sendWithJar('GET', route('customer.projects.show', [
            'project' => $project->id,
            'search' => 'Upgrade',
            'page' => 2,
            'redirect_to' => 'https://evil.example.com',
        ], false), $jar);

        $response->assertOk();
        $response->assertSeeText('Customer Portal Upgrade');
        $response->assertSeeText('PRJ-DET-001');
        $response->assertSeeText('Custom Portal Dev');
        $response->assertSeeText('In Progress');
        $response->assertSeeText('Portal Category');
        $response->assertDontSeeText('Development Stage');
        $response->assertSeeText($formattedDeliveryDate);
        $response->assertSeeText('Overview');
        $response->assertSeeText('Project Information');
        $response->assertSee(route('customer.projects.index', ['search' => 'Upgrade', 'page' => 2]));
        $response->assertDontSee('evil.example.com', false);

        // Completed active project with missing stage & missing customer_end_date
        $completedRes = $this->sendWithJar('GET', route('customer.projects.show', $completedProject->id, false), $jar);
        $completedRes->assertOk();
        $completedRes->assertSeeText('Completed Legacy Project');
        $completedRes->assertSeeText('Not Scheduled');
        $completedRes->assertDontSeeText(AppServiceProvider::formatAppDate($completedProject->end_date));
    }

    public function test_unauthorized_inactive_system_deleted_null_and_reassigned_projects_return_404(): void
    {
        $customerA = $this->createEligibleCustomer(['username' => 'det_cust_a']);
        $customerB = $this->createEligibleCustomer(['username' => 'det_cust_b']);
        $status = $this->createStatus('Active', ProjectStatus::TYPE_IN_PROGRESS, false);

        $otherProject = Project::factory()->create([
            'customer_id' => $customerB->id,
            'status_id' => $status->id,
            'is_active' => true,
            'is_system' => false,
        ]);

        $systemProject = Project::factory()->create([
            'customer_id' => $customerA->id,
            'status_id' => $status->id,
            'is_active' => true,
            'is_system' => true,
        ]);

        $inactiveProject = Project::factory()->create([
            'customer_id' => $customerA->id,
            'status_id' => $status->id,
            'is_active' => false,
            'is_public' => true,
            'is_system' => false,
        ]);

        $privateProject = Project::factory()->create([
            'customer_id' => $customerA->id,
            'status_id' => $status->id,
            'is_active' => true,
            'is_public' => false,
            'is_system' => false,
        ]);

        $deletedProject = Project::factory()->create([
            'customer_id' => $customerA->id,
            'status_id' => $status->id,
            'is_active' => true,
            'is_system' => false,
        ]);
        $deletedProject->delete();

        $nullCustomerProject = Project::factory()->create([
            'customer_id' => null,
            'status_id' => $status->id,
            'is_active' => true,
            'is_system' => false,
        ]);

        // Parent/child cross-customer check
        $childOwnedByB = Project::factory()->create([
            'customer_id' => $customerB->id,
            'status_id' => $status->id,
            'is_active' => true,
            'is_system' => false,
        ]);
        $parentOwnedByA = Project::factory()->create([
            'customer_id' => $customerA->id,
            'status_id' => $status->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);
        $childOwnedByB->update(['parent_project_id' => $parentOwnedByA->id]);

        $jar = $this->signInCustomerWithJar($customerA);

        foreach ([
            $otherProject->id,
            $systemProject->id,
            $inactiveProject->id,
            $privateProject->id,
            $deletedProject->id,
            $nullCustomerProject->id,
            $childOwnedByB->id,
            99999999,
        ] as $forbiddenId) {
            $this->sendWithJar('GET', route('customer.projects.show', $forbiddenId, false), $jar)
                ->assertNotFound();
        }

        // Reassigning a project from Customer A to Customer B immediately revokes access
        $this->sendWithJar('GET', route('customer.projects.show', $parentOwnedByA->id, false), $jar)
            ->assertOk();

        $parentOwnedByA->update(['customer_id' => $customerB->id]);

        $this->sendWithJar('GET', route('customer.projects.show', $parentOwnedByA->id, false), $jar)
            ->assertNotFound();
    }

    public function test_confidential_internal_data_is_never_exposed_on_details_page(): void
    {
        $customer = $this->createEligibleCustomer(['username' => 'det_secret_cust']);
        $salesPerson = User::factory()->create(['name' => 'Secret Sales Person']);
        $creator = User::factory()->create(['name' => 'Secret Creator User']);
        $status = $this->createStatus('Active', ProjectStatus::TYPE_IN_PROGRESS, false);

        $parentProject = Project::factory()->create([
            'name' => 'Secret Parent Rework Name',
            'project_code' => 'PRJ-SEC-PARENT',
            'customer_id' => $customer->id,
            'status_id' => $status->id,
            'is_active' => true,
            'is_system' => false,
        ]);

        $internalEndDate = now()->addDays(60)->startOfDay();

        $project = Project::factory()->create([
            'name' => 'Customer Visible Details Project',
            'project_code' => 'PRJ-DET-SAFE',
            'customer_id' => $customer->id,
            'parent_project_id' => $parentProject->id,
            'status_id' => $status->id,
            'priority' => 'urgent',
            'project_flow' => 'agile',
            'end_date' => $internalEndDate,
            'customer_end_date' => null,
            'estimated_time_seconds' => 987 * 3600,
            'customer_estimate_seconds' => 654 * 3600,
            'default_task_estimate_seconds' => 321 * 3600,
            'domain' => 'secret-internal-staging.example',
            'sales_person_id' => $salesPerson->id,
            'added_by' => $creator->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);

        $jar = $this->signInCustomerWithJar($customer);
        $response = $this->sendWithJar('GET', route('customer.projects.show', $project->id, false), $jar);
        $response->assertOk();

        $response->assertDontSeeText(AppServiceProvider::formatAppDate($internalEndDate));
        $response->assertDontSee('987', false);
        $response->assertDontSee('654', false);
        $response->assertDontSee('321', false);
        $response->assertDontSee('secret-internal-staging.example', false);
        $response->assertDontSee('Secret Sales Person', false);
        $response->assertDontSee('Secret Creator User', false);
        $response->assertDontSee('Secret Parent Rework Name', false);
        $response->assertDontSee('PRJ-SEC-PARENT', false);
        $response->assertDontSee('window.ProjectApp', false);
        $response->assertDontSee('/projects/' . $project->id . '/edit', false);
        $response->assertDontSee('Project Flow:', false);
    }

    public function test_ajax_tabs_load_sanitized_timelines_and_history_and_reject_internal_tabs_or_other_customers(): void
    {
        $customerA = $this->createEligibleCustomer(['username' => 'tab_cust_a']);
        $customerB = $this->createEligibleCustomer(['username' => 'tab_cust_b']);
        $employee = User::factory()->create(['name' => 'Internal History Employee']);

        $openStatus = $this->createStatus('Open', ProjectStatus::TYPE_OPEN, false);
        $activeStatus = $this->createStatus('In Progress', ProjectStatus::TYPE_IN_PROGRESS, false);
        $stageOne = ProjectStage::query()->create([
            'name' => 'Stage One',
            'code' => ProjectStage::generateUniqueCode(),
            'color' => '#3b82f6',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $projectA = Project::factory()->create([
            'name' => 'Tab Test Project A',
            'customer_id' => $customerA->id,
            'status_id' => $activeStatus->id,
            'project_stage_id' => $stageOne->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);

        $projectB = Project::factory()->create([
            'customer_id' => $customerB->id,
            'status_id' => $activeStatus->id,
            'is_active' => true,
            'is_system' => false,
        ]);

        $internalEndDate = now()->addDays(50)->startOfDay();
        $customerEndDate = now()->addDays(60)->startOfDay();

        // Active & Completed timelines (visible) + Planned & Cancelled (hidden)
        ProjectTimeline::query()->create([
            'project_id' => $projectA->id,
            'name' => 'Phase 1 Active',
            'type' => 'original',
            'status' => ProjectTimeline::STATUS_ACTIVE,
            'start_date' => now()->subDays(5),
            'end_date' => $internalEndDate,
            'customer_end_date' => $customerEndDate,
            'estimated_time_seconds' => 444 * 3600,
            'actual_time_seconds' => 111 * 3600,
            'sort_order' => 1,
            'notes' => 'Secret internal timeline note',
        ]);
        ProjectTimeline::query()->create([
            'project_id' => $projectA->id,
            'name' => 'Phase 2 Planned Secret',
            'type' => 'extension',
            'status' => ProjectTimeline::STATUS_PLANNED,
            'sort_order' => 2,
        ]);
        ProjectTimeline::query()->create([
            'project_id' => $projectA->id,
            'name' => 'Phase 3 Cancelled Secret',
            'type' => 'renewal',
            'status' => ProjectTimeline::STATUS_CANCELLED,
            'sort_order' => 3,
        ]);

        ProjectStatusHistory::query()->create([
            'project_id' => $projectA->id,
            'from_status_id' => $openStatus->id,
            'status_id' => $activeStatus->id,
            'added_by' => $employee->id,
            'added_at' => now(),
            'remarks' => 'Secret status change remark',
        ]);
        ProjectStageHistory::query()->create([
            'project_id' => $projectA->id,
            'from_stage_id' => null,
            'stage_id' => $stageOne->id,
            'added_by' => $employee->id,
            'added_at' => now(),
            'remarks' => 'Secret stage change remark',
        ]);

        $jar = $this->signInCustomerWithJar($customerA);

        // Timelines tab
        $timelinesRes = $this->sendWithJar('GET', route('customer.projects.tabs.show', [
            'project' => $projectA->id,
            'tab' => 'timelines',
        ], false), $jar);
        $timelinesRes->assertOk()->assertJson(['status' => true, 'tab' => 'timelines']);
        $timelinesHtml = $timelinesRes->json('html');
        $this->assertStringContainsString('Phase 1 Active', $timelinesHtml);
        $this->assertStringContainsString(AppServiceProvider::formatAppDate($customerEndDate), $timelinesHtml);
        $this->assertStringNotContainsString('Phase 2 Planned Secret', $timelinesHtml);
        $this->assertStringNotContainsString('Phase 3 Cancelled Secret', $timelinesHtml);
        $this->assertStringNotContainsString(AppServiceProvider::formatAppDate($internalEndDate), $timelinesHtml);
        $this->assertStringNotContainsString('444', $timelinesHtml);
        $this->assertStringNotContainsString('111', $timelinesHtml);
        $this->assertStringNotContainsString('Secret internal timeline note', $timelinesHtml);

        // History tab
        $historyRes = $this->sendWithJar('GET', route('customer.projects.tabs.show', [
            'project' => $projectA->id,
            'tab' => 'history',
        ], false), $jar);
        $historyRes->assertOk()->assertJson(['status' => true, 'tab' => 'history']);
        $historyHtml = $historyRes->json('html');
        $this->assertStringContainsString('Status Timeline', $historyHtml);
        $this->assertStringNotContainsString('Stage Timeline', $historyHtml);
        $this->assertStringContainsString('In Progress', $historyHtml);
        $this->assertStringNotContainsString('Stage One', $historyHtml);
        $this->assertStringNotContainsString('Internal History Employee', $historyHtml);
        $this->assertStringNotContainsString('Secret status change remark', $historyHtml);
        $this->assertStringNotContainsString('Secret stage change remark', $historyHtml);

        // Disallowed internal tabs & cross-customer access return 404
        foreach (['tasks', 'milestones', 'team', 'notes', 'payments', 'hosting', 'settings'] as $forbiddenTab) {
            $this->sendWithJar('GET', route('customer.projects.tabs.show', [
                'project' => $projectA->id,
                'tab' => $forbiddenTab,
            ], false), $jar)->assertNotFound();
        }

        $this->sendWithJar('GET', route('customer.projects.tabs.show', [
            'project' => $projectB->id,
            'tab' => 'timelines',
        ], false), $jar)->assertNotFound();
    }

    private function createEligibleCustomer(array $overrides = []): Customer
    {
        return Customer::factory()->create(array_merge([
            'is_active' => true,
            'login_enabled' => true,
            'password' => Hash::make('SecretPass123!'),
            'password_set_at' => now(),
        ], $overrides));
    }

    private function createStatus(string $name, string $type, bool $isCompleted): ProjectStatus
    {
        return ProjectStatus::query()->create([
            'name' => $name,
            'code' => ProjectStatus::generateUniqueCode(),
            'color' => '#22c55e',
            'type' => $type,
            'sort_order' => 1,
            'is_default' => false,
            'is_completed' => $isCompleted,
            'is_system' => false,
            'is_active' => true,
        ]);
    }

    private function signInCustomerWithJar(Customer $customer): array
    {
        config(['session.driver' => 'database']);

        $jar = [];
        $loginPage = $this->sendWithJar('GET', route('customer.login', [], false), $jar);
        preg_match('/name="_token"\s+value="([^"]+)"/', $loginPage->getContent(), $matches);

        $this->sendWithJar('POST', route('customer.login.store', [], false), $jar, [
            '_token' => $matches[1] ?? '',
            'username' => $customer->username,
            'password' => 'SecretPass123!',
        ])->assertRedirect(route('customer.dashboard'));

        return $jar;
    }

    private function sendWithJar(string $method, string $uri, array &$jar, array $data = [])
    {
        $cookiesToSend = [];
        foreach ($jar as $name => $cookie) {
            if (str_starts_with($uri, $cookie['path'])) {
                $cookiesToSend[$name] = $cookie['value'];
            }
        }

        $response = $this->call($method, $uri, $data, $cookiesToSend);

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() < time()) {
                unset($jar[$cookie->getName()]);
            } else {
                $jar[$cookie->getName()] = [
                    'value' => $cookie->getValue(),
                    'path' => $cookie->getPath() ?: '/',
                ];
            }
        }

        return $response;
    }
}
