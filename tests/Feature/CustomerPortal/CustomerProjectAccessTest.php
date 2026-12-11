<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\ProjectStage;
use App\Models\ProjectStatus;
use App\Models\ServiceGroup;
use App\Models\ServiceType;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CustomerProjectAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_visitor_is_redirected_to_customer_portal_login(): void
    {
        $this->get(route('customer.projects.index'))
            ->assertRedirect(route('customer.login'));
    }

    public function test_disabled_and_inactive_customers_cannot_access_projects(): void
    {
        $disabledCustomer = $this->createEligibleCustomer(['username' => 'disabled_proj_u', 'login_enabled' => true]);
        $jar1 = $this->signInCustomerWithJar($disabledCustomer);
        Customer::query()->whereKey($disabledCustomer->id)->update(['login_enabled' => false]);

        $this->sendWithJar('GET', route('customer.projects.index', [], false), $jar1)
            ->assertRedirect(route('customer.login'));

        $inactiveCustomer = $this->createEligibleCustomer(['username' => 'inactive_proj_u', 'is_active' => true]);
        $jar2 = $this->signInCustomerWithJar($inactiveCustomer);
        Customer::query()->whereKey($inactiveCustomer->id)->update(['is_active' => false]);

        $this->sendWithJar('GET', route('customer.projects.index', [], false), $jar2)
            ->assertRedirect(route('customer.login'));
    }

    public function test_employee_and_customer_sessions_do_not_cross_grant_project_access(): void
    {
        config(['session.driver' => 'database']);

        $employee = User::factory()->create([
            'is_active' => true,
            'delete_status' => false,
            'password' => Hash::make('EmpPass123!'),
        ]);

        $customer = $this->createEligibleCustomer([
            'username' => 'cust_proj_iso',
            'password' => Hash::make('CustPass123!'),
        ]);

        // Employee session cannot access Customer Portal Projects.
        $empJar = [];
        $pmsLogin = $this->sendWithJar('GET', route('login', [], false), $empJar);
        preg_match('/name="_token"\s+value="([^"]+)"/', $pmsLogin->getContent(), $pmsMatches);
        $this->sendWithJar('POST', route('login.post', [], false), $empJar, [
            '_token' => $pmsMatches[1] ?? '',
            'email' => $employee->email,
            'password' => 'EmpPass123!',
        ])->assertRedirect();

        $this->sendWithJar('GET', route('customer.projects.index', [], false), $empJar)
            ->assertRedirect(route('customer.login'));

        // Customer session cannot access administrative PMS Projects.
        $custJar = [];
        $custLogin = $this->sendWithJar('GET', route('customer.login', [], false), $custJar);
        preg_match('/name="_token"\s+value="([^"]+)"/', $custLogin->getContent(), $custMatches);
        $this->sendWithJar('POST', route('customer.login.store', [], false), $custJar, [
            '_token' => $custMatches[1] ?? '',
            'username' => 'cust_proj_iso',
            'password' => 'CustPass123!',
        ])->assertRedirect(route('customer.dashboard'));

        $this->sendWithJar('GET', route('projects.index', [], false), $custJar)
            ->assertRedirect(route('login'));
    }

    public function test_customer_only_sees_their_own_active_non_system_non_deleted_projects(): void
    {
        $customerA = $this->createEligibleCustomer(['username' => 'cust_a']);
        $customerB = $this->createEligibleCustomer(['username' => 'cust_b']);

        $activeStatus = $this->createStatus('In Progress', ProjectStatus::TYPE_IN_PROGRESS, false);
        $completedStatus = $this->createStatus('Completed', ProjectStatus::TYPE_COMPLETED, true);

        $visibleActive = Project::factory()->create([
            'name' => 'Customer A Active Project',
            'project_code' => 'PRJ-A-001',
            'customer_id' => $customerA->id,
            'status_id' => $activeStatus->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);

        $visibleCompleted = Project::factory()->create([
            'name' => 'Customer A Completed Project',
            'project_code' => 'PRJ-A-002',
            'customer_id' => $customerA->id,
            'status_id' => $completedStatus->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);

        // Excluded: belongs to Customer B
        Project::factory()->create([
            'name' => 'Customer B Secret Project',
            'project_code' => 'PRJ-B-999',
            'customer_id' => $customerB->id,
            'status_id' => $activeStatus->id,
            'is_active' => true,
            'is_system' => false,
        ]);

        // Excluded: system project assigned to Customer A
        Project::factory()->create([
            'name' => 'Customer A System Project',
            'project_code' => 'PRJ-SYS-001',
            'customer_id' => $customerA->id,
            'status_id' => $activeStatus->id,
            'is_active' => true,
            'is_system' => true,
        ]);

        // Excluded: NULL customer_id
        Project::factory()->create([
            'name' => 'Orphan Null Customer Project',
            'project_code' => 'PRJ-NULL-001',
            'customer_id' => null,
            'status_id' => $activeStatus->id,
            'is_active' => true,
            'is_system' => false,
        ]);

        // Excluded: inactive project
        Project::factory()->create([
            'name' => 'Customer A Inactive Project',
            'project_code' => 'PRJ-INA-001',
            'customer_id' => $customerA->id,
            'status_id' => $activeStatus->id,
            'is_active' => false,
            'is_public' => true,
            'is_system' => false,
        ]);

        // Excluded: non-public (private) project
        Project::factory()->create([
            'name' => 'Customer A Private Project',
            'project_code' => 'PRJ-PRV-001',
            'customer_id' => $customerA->id,
            'status_id' => $activeStatus->id,
            'is_active' => true,
            'is_public' => false,
            'is_system' => false,
        ]);

        // Excluded: soft-deleted project
        $deletedProject = Project::factory()->create([
            'name' => 'Customer A Deleted Project',
            'project_code' => 'PRJ-DEL-001',
            'customer_id' => $customerA->id,
            'status_id' => $activeStatus->id,
            'is_active' => true,
            'is_system' => false,
        ]);
        $deletedProject->delete();

        // Excluded: parent/child cross-customer ownership does not leak
        $parentOwnedByB = Project::factory()->create([
            'name' => 'Parent Owned By B',
            'project_code' => 'PRJ-PB-001',
            'customer_id' => $customerB->id,
            'status_id' => $completedStatus->id,
            'is_active' => true,
            'is_system' => false,
        ]);
        Project::factory()->create([
            'name' => 'Child Owned By A',
            'project_code' => 'PRJ-CA-001',
            'customer_id' => $customerA->id,
            'parent_project_id' => $parentOwnedByB->id,
            'status_id' => $activeStatus->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);
        Project::factory()->create([
            'name' => 'Child Owned By B Under A',
            'project_code' => 'PRJ-CB-001',
            'customer_id' => $customerB->id,
            'parent_project_id' => $visibleCompleted->id,
            'status_id' => $activeStatus->id,
            'is_active' => true,
            'is_system' => false,
        ]);

        $jar = $this->signInCustomerWithJar($customerA);

        $response = $this->sendWithJar('GET', route('customer.projects.index', [], false), $jar);
        $response->assertOk();
        $response->assertSeeText($visibleActive->name);
        $response->assertSeeText($visibleActive->project_code);
        $response->assertSeeText($visibleCompleted->name);
        $response->assertSeeText('Child Owned By A');

        $response->assertDontSeeText('Customer B Secret Project');
        $response->assertDontSeeText('PRJ-B-999');
        $response->assertDontSeeText('Customer A System Project');
        $response->assertDontSeeText('Orphan Null Customer Project');
        $response->assertDontSeeText('Customer A Inactive Project');
        $response->assertDontSeeText('Customer A Private Project');
        $response->assertDontSeeText('Customer A Deleted Project');
        $response->assertDontSeeText('Parent Owned By B');
        $response->assertDontSeeText('Child Owned By B Under A');

        // Manipulating query parameters cannot bypass ownership
        $tampered = $this->sendWithJar('GET', route('customer.projects.index', [
            'customer_id' => $customerB->id,
            'search' => 'Customer B Secret',
        ], false), $jar);
        $tampered->assertOk();
        $tampered->assertDontSeeText('Customer B Secret Project');
        $tampered->assertSeeText('No projects match your search or selected filters.');
    }

    public function test_confidential_fields_and_internal_deadlines_are_never_exposed(): void
    {
        $customer = $this->createEligibleCustomer(['username' => 'cust_confidential']);
        $salesPerson = User::factory()->create(['name' => 'Confidential Sales Manager']);
        $creator = User::factory()->create(['name' => 'Confidential Admin Creator']);
        $status = $this->createStatus('Active', ProjectStatus::TYPE_IN_PROGRESS, false);

        $otherCustomer = $this->createEligibleCustomer(['username' => 'other_parent_cust']);
        $parentProject = Project::factory()->create([
            'name' => 'Confidential Parent Project',
            'project_code' => 'PRJ-PARENT-SECRET',
            'customer_id' => $otherCustomer->id,
            'status_id' => $status->id,
            'is_active' => true,
            'is_system' => false,
        ]);

        $deletedCategory = ProjectCategory::query()->create([
            'name' => 'Deleted Category',
            'code' => '998877',
            'is_active' => true,
        ]);
        $deletedCategory->delete();

        $internalEndDate = now()->addDays(45)->startOfDay();
        $formattedInternalEndDate = AppServiceProvider::formatAppDate($internalEndDate);

        $project = Project::factory()->create([
            'name' => 'Public Safe Project',
            'project_code' => 'PRJ-SAFE-001',
            'customer_id' => $customer->id,
            'parent_project_id' => $parentProject->id,
            'status_id' => $status->id,
            'project_stage_id' => null,
            'project_category_ids' => [$deletedCategory->id],
            'priority' => 'urgent',
            'project_flow' => 'agile',
            'end_date' => $internalEndDate,
            'customer_end_date' => null,
            'estimated_time_seconds' => 987 * 3600,
            'customer_estimate_seconds' => 654 * 3600,
            'default_task_estimate_seconds' => 321 * 3600,
            'domain' => 'secret-staging.internal.example',
            'sales_person_id' => $salesPerson->id,
            'added_by' => $creator->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);

        $jar = $this->signInCustomerWithJar($customer);

        $response = $this->sendWithJar('GET', route('customer.projects.index', [], false), $jar);
        $response->assertOk();
        $response->assertSeeText($project->name);
        $response->assertSeeText($project->project_code);

        // Missing stage & missing customer_end_date display placeholder and never internal end_date
        $response->assertDontSeeText($formattedInternalEndDate);
        $response->assertDontSee('987', false);
        $response->assertDontSee('654', false);
        $response->assertDontSee('321', false);
        $response->assertDontSee('secret-staging.internal.example', false);
        $response->assertDontSee('Confidential Sales Manager', false);
        $response->assertDontSee('Confidential Admin Creator', false);
        $response->assertDontSee('PRJ-PARENT-SECRET', false);
        $response->assertDontSee('/projects/' . $project->id . '/edit', false);
    }

    public function test_manipulating_status_stage_service_type_or_category_filters_does_not_leak_other_customer_projects(): void
    {
        $customerA = $this->createEligibleCustomer(['username' => 'cust_filter_a']);
        $customerB = $this->createEligibleCustomer(['username' => 'cust_filter_b']);

        $statusB = $this->createStatus('Status B Only', ProjectStatus::TYPE_IN_PROGRESS, false);
        $stageB = ProjectStage::query()->create([
            'name' => 'Stage B Only',
            'code' => ProjectStage::generateUniqueCode(),
            'color' => '#3b82f6',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $serviceGroup = ServiceGroup::query()->create([
            'code' => 'SG-TEST-1',
            'name' => 'Test Service Group',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $serviceTypeB = ServiceType::query()->create([
            'service_group_id' => $serviceGroup->id,
            'name' => 'Service B Only',
            'color' => '#10b981',
            'is_active' => true,
        ]);
        $categoryB = ProjectCategory::query()->create([
            'name' => 'Category B Only',
            'code' => '776655',
            'is_active' => true,
        ]);

        $projectB = Project::factory()->create([
            'name' => 'Customer B Filtered Target',
            'project_code' => 'PRJ-B-FLT',
            'customer_id' => $customerB->id,
            'status_id' => $statusB->id,
            'project_stage_id' => $stageB->id,
            'project_category_ids' => [$categoryB->id],
            'is_active' => true,
            'is_system' => false,
        ]);
        $projectB->serviceTypes()->attach($serviceTypeB->id);

        $jar = $this->signInCustomerWithJar($customerA);

        foreach ([
            ['status_id' => $statusB->id],
            ['service_type_id' => $serviceTypeB->id],
            ['category_id' => $categoryB->id],
            ['category_ids' => [$categoryB->id]],
        ] as $params) {
            $res = $this->sendWithJar('GET', route('customer.projects.index', $params, false), $jar);
            $res->assertOk();
            $res->assertDontSeeText('Customer B Filtered Target');
        }
    }

    public function test_disallowed_internal_sort_columns_are_rejected(): void
    {
        $customer = $this->createEligibleCustomer(['username' => 'cust_sort_guard']);
        $jar = $this->signInCustomerWithJar($customer);

        foreach (['end_date', 'deleted_at', 'customer.name', 'estimated_time_seconds'] as $disallowedColumn) {
            $res = $this->sendWithJar('GET', route('customer.projects.index', [
                'sort_by' => $disallowedColumn,
                'sort_dir' => 'asc',
            ], false), $jar);

            $res->assertRedirect();
        }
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
