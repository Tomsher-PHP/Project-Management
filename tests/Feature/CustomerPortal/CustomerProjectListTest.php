<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\ProjectStage;
use App\Models\ProjectStatus;
use App\Models\ServiceGroup;
use App\Models\ServiceType;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CustomerProjectListTest extends TestCase
{
    use RefreshDatabase;

    public function test_projects_sidebar_menu_and_empty_state_render_for_customer_without_projects(): void
    {
        $customer = $this->createEligibleCustomer(['username' => 'empty_proj_cust']);
        $jar = $this->signInCustomerWithJar($customer);

        $response = $this->sendWithJar('GET', route('customer.projects.index', [], false), $jar);
        $response->assertOk();
        $response->assertSee(route('customer.projects.index'), false);
        $response->assertSeeText('Projects');
        $response->assertSeeText('No projects are currently available for your account.');
        $response->assertDontSee('View Details', false);
    }

    public function test_summary_cards_search_filters_and_filter_option_scoping_work_correctly(): void
    {
        $customerA = $this->createEligibleCustomer(['username' => 'list_cust_a']);
        $customerB = $this->createEligibleCustomer(['username' => 'list_cust_b']);

        $statusInProgress = $this->createStatus('In Progress', ProjectStatus::TYPE_IN_PROGRESS, false);
        $statusCompleted = $this->createStatus('Completed', ProjectStatus::TYPE_COMPLETED, true);
        $statusOtherCustomerOnly = $this->createStatus('Other Customer Internal', ProjectStatus::TYPE_OPEN, false);

        $stageDesign = ProjectStage::query()->create([
            'name' => 'Design Stage',
            'code' => ProjectStage::generateUniqueCode(),
            'color' => '#3b82f6',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $stageOtherOnly = ProjectStage::query()->create([
            'name' => 'Other Customer Stage',
            'code' => ProjectStage::generateUniqueCode(),
            'color' => '#f59e0b',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $serviceGroup = ServiceGroup::query()->create([
            'code' => 'SG-LIST-1',
            'name' => 'List Service Group',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $serviceWeb = ServiceType::query()->create([
            'service_group_id' => $serviceGroup->id,
            'name' => 'Web Development',
            'color' => '#22c55e',
            'is_active' => true,
        ]);
        $serviceOtherOnly = ServiceType::query()->create([
            'service_group_id' => $serviceGroup->id,
            'name' => 'Other Customer Service',
            'color' => '#ef4444',
            'is_active' => true,
        ]);

        $categoryWeb = ProjectCategory::query()->create([
            'name' => 'Web Category',
            'code' => ProjectCategory::generateUniqueCode(),
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $categoryMobile = ProjectCategory::query()->create([
            'name' => 'Mobile Category',
            'code' => ProjectCategory::generateUniqueCode(),
            'sort_order' => 2,
            'is_active' => true,
        ]);
        $categoryOtherOnly = ProjectCategory::query()->create([
            'name' => 'Other Customer Category',
            'code' => ProjectCategory::generateUniqueCode(),
            'sort_order' => 3,
            'is_active' => true,
        ]);

        $deliveryDate = now()->addDays(20)->startOfDay();
        $formattedDeliveryDate = AppServiceProvider::formatAppDate($deliveryDate);

        $projectAlpha = Project::factory()->create([
            'name' => 'Alpha Portal Build',
            'project_code' => 'PRJ-ALPHA-01',
            'customer_id' => $customerA->id,
            'status_id' => $statusInProgress->id,
            'project_stage_id' => $stageDesign->id,
            'project_category_ids' => [$categoryWeb->id],
            'customer_end_date' => $deliveryDate,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);
        $projectAlpha->serviceTypes()->attach($serviceWeb->id);

        Project::factory()->create([
            'name' => 'Beta Mobile App',
            'project_code' => 'PRJ-BETA-02',
            'customer_id' => $customerA->id,
            'status_id' => $statusCompleted->id,
            'project_stage_id' => null,
            'project_category_ids' => [$categoryMobile->id],
            'customer_end_date' => null,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);

        $projectOther = Project::factory()->create([
            'name' => 'Customer B Project',
            'project_code' => 'PRJ-B-99',
            'customer_id' => $customerB->id,
            'status_id' => $statusOtherCustomerOnly->id,
            'project_stage_id' => $stageOtherOnly->id,
            'project_category_ids' => [$categoryOtherOnly->id],
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);
        $projectOther->serviceTypes()->attach($serviceOtherOnly->id);

        $jar = $this->signInCustomerWithJar($customerA);

        $response = $this->sendWithJar('GET', route('customer.projects.index', [], false), $jar);
        $response->assertOk();
        $response->assertSeeText('Alpha Portal Build');
        $response->assertSeeText('PRJ-ALPHA-01');
        $response->assertSeeText('Web Development');
        $response->assertSeeText('Web Category');
        $response->assertSeeText('Mobile Category');
        $response->assertSeeText('Status / Stage');
        $response->assertSeeText('Design Stage');
        $response->assertSeeText($formattedDeliveryDate);
        $response->assertSeeText('Beta Mobile App');
        $response->assertSee(route('customer.projects.show', $projectAlpha->id), false);

        // Filter dropdowns must not include Customer B's exclusive options
        $response->assertDontSeeText('Other Customer Internal');
        $response->assertDontSeeText('Other Customer Stage');
        $response->assertDontSeeText('Other Customer Category');
        $response->assertDontSeeText('Other Customer Service');

        // Search by code + status/category/service filters
        $filtered = $this->sendWithJar('GET', route('customer.projects.index', [
            'search' => 'PRJ-ALPHA',
            'status_id' => $statusInProgress->id,
            'category_ids' => [$categoryWeb->id],
            'service_type_id' => $serviceWeb->id,
        ], false), $jar);
        $filtered->assertOk();
        $filtered->assertSeeText('Alpha Portal Build');
        $filtered->assertDontSeeText('Beta Mobile App');

        // Multiple select category filter returns projects matching any selected category
        $multiCategoryFiltered = $this->sendWithJar('GET', route('customer.projects.index', [
            'category_ids' => [$categoryWeb->id, $categoryMobile->id],
        ], false), $jar);
        $multiCategoryFiltered->assertOk();
        $multiCategoryFiltered->assertSeeText('Alpha Portal Build');
        $multiCategoryFiltered->assertSeeText('Beta Mobile App');

        // Summary tile links & filtering by status_group
        $response->assertSee(route('customer.projects.index', ['status_group' => 'in_progress']), false);
        $response->assertSee(route('customer.projects.index', ['status_group' => 'completed']), false);

        $inProgressGroup = $this->sendWithJar('GET', route('customer.projects.index', [
            'status_group' => 'in_progress',
        ], false), $jar);
        $inProgressGroup->assertOk();
        $inProgressGroup->assertSeeText('Alpha Portal Build');
        $inProgressGroup->assertDontSeeText('Beta Mobile App');

        $completedGroup = $this->sendWithJar('GET', route('customer.projects.index', [
            'status_group' => 'completed',
        ], false), $jar);
        $completedGroup->assertOk();
        $completedGroup->assertSeeText('Beta Mobile App');
        $completedGroup->assertDontSeeText('Alpha Portal Build');

        // No-match filter shows filtered empty state + Clear Filters
        $emptyFiltered = $this->sendWithJar('GET', route('customer.projects.index', [
            'search' => 'NonExistentKeyword123',
        ], false), $jar);
        $emptyFiltered->assertOk();
        $emptyFiltered->assertSeeText('No projects match your search or selected filters.');
        $emptyFiltered->assertSeeText('Clear Filters');
    }

    public function test_pagination_is_customer_scoped_and_preserves_filter_parameters(): void
    {
        $customerA = $this->createEligibleCustomer(['username' => 'page_cust_a']);
        $customerB = $this->createEligibleCustomer(['username' => 'page_cust_b']);
        $status = $this->createStatus('Active', ProjectStatus::TYPE_IN_PROGRESS, false);

        for ($i = 1; $i <= 12; $i++) {
            Project::factory()->create([
                'name' => sprintf('Paginated Project %02d', $i),
                'project_code' => sprintf('PRJ-PG-%03d', $i),
                'customer_id' => $customerA->id,
                'status_id' => $status->id,
                'is_active' => true,
                'is_public' => true,
                'is_system' => false,
                'created_at' => now()->subMinutes(20 - $i),
            ]);
        }

        Project::factory()->count(5)->create([
            'customer_id' => $customerB->id,
            'status_id' => $status->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);

        $jar = $this->signInCustomerWithJar($customerA);

        $page1 = $this->sendWithJar('GET', route('customer.projects.index', [
            'search' => 'Paginated Project',
            'per_page' => 10,
        ], false), $jar);
        $page1->assertOk();
        $page1->assertSeeText('Paginated Project 12');
        $page1->assertDontSeeText('Paginated Project 01');
        $page1->assertSeeText('Showing 1 to 10 of 12 results');
        $page1->assertSee('tom-select', false);
        $page1->assertSee('sort_by=name', false);
        $page1->assertSee('sort_by=customer_end_date', false);
        $page1->assertSee('View project details', false);
        $page1->assertDontSee('Project Flow:', false);
        $page1->assertSee('page=2', false);
        $page1->assertSee('search=Paginated', false);

        // Sortable column asc/desc
        $sortedAsc = $this->sendWithJar('GET', route('customer.projects.index', [
            'search' => 'Paginated Project',
            'sort_by' => 'name',
            'sort_dir' => 'asc',
            'per_page' => 10,
        ], false), $jar);
        $sortedAsc->assertOk();
        $sortedAsc->assertSeeText('Paginated Project 01');
        $sortedAsc->assertDontSeeText('Paginated Project 12');

        $page2 = $this->sendWithJar('GET', route('customer.projects.index', [
            'search' => 'Paginated Project',
            'per_page' => 10,
            'page' => 2,
        ], false), $jar);
        $page2->assertOk();
        $page2->assertSeeText('Paginated Project 02');
        $page2->assertSeeText('Paginated Project 01');
        $page2->assertDontSeeText('Paginated Project 12');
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
