<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\ProjectStatus;
use App\Models\ServiceGroup;
use App\Models\ServiceType;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CustomerDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_dashboard_renders_all_sections_and_urgent_ticket_notifications(): void
    {
        $customer = $this->createEligibleCustomer(['username' => 'dash_cust']);
        $otherCustomer = $this->createEligibleCustomer(['username' => 'dash_other']);

        $openProjectStatus = $this->createProjectStatus('Open', ProjectStatus::TYPE_OPEN, false);
        $visibleProject = Project::factory()->create([
            'name' => 'Visible Portal Project',
            'customer_id' => $customer->id,
            'status_id' => $openProjectStatus->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);

        $ticketCategory = TicketCategory::query()->create([
            'name' => 'Support',
            'code' => 'SUP-DASH',
            'color' => '#3B82F6',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $openTicketStatus = TicketStatus::query()->create([
            'name' => 'Open',
            'code' => TicketStatus::generateUniqueCode(),
            'type' => TicketStatus::TYPE_OPEN,
            'color' => '#EF4444',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $resolvedTicketStatus = TicketStatus::query()->create([
            'name' => 'Resolved',
            'code' => TicketStatus::generateUniqueCode(),
            'type' => TicketStatus::TYPE_RESOLVED,
            'color' => '#10B981',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $urgentTicket = Ticket::query()->forceCreate([
            'ticket_number' => 'TKT-URG-001',
            'customer_id' => $customer->id,
            'project_id' => $visibleProject->id,
            'category_id' => $ticketCategory->id,
            'status_id' => $openTicketStatus->id,
            'subject' => 'Critical Production Outage',
            'description' => 'Urgent issue',
            'priority' => Ticket::PRIORITY_URGENT,
            'created_by_type' => Customer::class,
            'created_by_id' => $customer->id,
            'is_read' => true,
        ]);

        Ticket::query()->forceCreate([
            'ticket_number' => 'TKT-RES-002',
            'customer_id' => $customer->id,
            'project_id' => $visibleProject->id,
            'category_id' => $ticketCategory->id,
            'status_id' => $resolvedTicketStatus->id,
            'subject' => 'Already Resolved Urgent Ticket',
            'description' => 'Resolved issue',
            'priority' => Ticket::PRIORITY_URGENT,
            'created_by_type' => Customer::class,
            'created_by_id' => $customer->id,
            'is_read' => true,
        ]);

        $otherProject = Project::factory()->create([
            'name' => 'Other Customer Project',
            'customer_id' => $otherCustomer->id,
            'status_id' => $openProjectStatus->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);

        Ticket::query()->forceCreate([
            'ticket_number' => 'TKT-OTH-003',
            'customer_id' => $otherCustomer->id,
            'project_id' => $otherProject->id,
            'category_id' => $ticketCategory->id,
            'status_id' => $openTicketStatus->id,
            'subject' => 'Other Customer Urgent Ticket',
            'description' => 'Should not be visible',
            'priority' => Ticket::PRIORITY_URGENT,
            'created_by_type' => Customer::class,
            'created_by_id' => $otherCustomer->id,
            'is_read' => true,
        ]);

        $jar = $this->signInCustomerWithJar($customer);
        $response = $this->sendWithJar('GET', route('customer.dashboard', [], false), $jar);

        $response->assertOk();
        $response->assertDontSee('aria-label="Breadcrumb"', false);
        $response->assertSeeText('Total Projects');
        $response->assertSeeText('Total Tickets');
        $response->assertSeeText('Projects Bar Chart');
        $response->assertSeeText('Projects by Status');
        $response->assertSeeText('Projects by Service Type');
        $response->assertSeeText('Urgent Ticket Notifications');
        $response->assertSeeText('1 Urgent');
        $response->assertSeeText($urgentTicket->ticket_number);
        $response->assertSeeText('Critical Production Outage');
        $response->assertDontSeeText('Already Resolved Urgent Ticket');
        $response->assertDontSeeText('Other Customer Urgent Ticket');
    }

    public function test_dashboard_endpoints_only_include_public_projects_for_authenticated_customer(): void
    {
        $customer = $this->createEligibleCustomer(['username' => 'api_dash_cust']);
        $otherCustomer = $this->createEligibleCustomer(['username' => 'api_dash_other']);

        $openStatus = $this->createProjectStatus('Open', ProjectStatus::TYPE_OPEN, false);
        $inProgressStatus = $this->createProjectStatus('In Progress', ProjectStatus::TYPE_IN_PROGRESS, false);
        $completedStatus = $this->createProjectStatus('Completed', ProjectStatus::TYPE_COMPLETED, true);

        $categoryWeb = ProjectCategory::query()->create([
            'name' => 'Web Apps',
            'code' => 'WEB-01',
            'color' => '#3B82F6',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $serviceGroup = ServiceGroup::query()->create([
            'code' => 'SG-DASH-1',
            'name' => 'Dashboard Services',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $serviceType = ServiceType::query()->create([
            'service_group_id' => $serviceGroup->id,
            'name' => 'UI/UX Design',
            'color' => '#8B5CF6',
            'is_active' => true,
        ]);

        // 2 public projects for customer
        $p1 = Project::factory()->create([
            'name' => 'Public Project 2025',
            'customer_id' => $customer->id,
            'status_id' => $inProgressStatus->id,
            'project_flow' => 'agile',
            'project_category_ids' => [$categoryWeb->id],
            'start_date' => '2025-03-10',
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);
        $p1->serviceTypes()->attach($serviceType->id);

        $p2 = Project::factory()->create([
            'name' => 'Public Project 2026',
            'customer_id' => $customer->id,
            'status_id' => $completedStatus->id,
            'project_flow' => 'linear',
            'project_category_ids' => [],
            'start_date' => '2026-06-15',
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);

        // Hidden project (is_public = false) - MUST be excluded everywhere
        $hiddenProject = Project::factory()->create([
            'name' => 'Private Internal Project',
            'customer_id' => $customer->id,
            'status_id' => $openStatus->id,
            'project_flow' => 'agile',
            'start_date' => '2024-01-05',
            'is_active' => true,
            'is_public' => false,
            'is_system' => false,
        ]);
        $hiddenProject->serviceTypes()->attach($serviceType->id);

        // Other customer's public project - MUST be excluded everywhere
        Project::factory()->create([
            'name' => 'Other Customer Public Project',
            'customer_id' => $otherCustomer->id,
            'status_id' => $openStatus->id,
            'start_date' => '2023-05-05',
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ]);

        $jar = $this->signInCustomerWithJar($customer);

        // 1. Summary endpoint
        $summaryRes = $this->sendWithJar('GET', route('customer.dashboard.summary', [], false), $jar);
        $summaryRes->assertOk()->assertJson([
            'success' => true,
            'data' => [
                'total_projects' => 2,
                'open_projects' => 0,
                'in_progress_projects' => 1,
                'archived_projects' => 0,
                'completed_projects' => 1,
                'total_tickets' => 0,
            ],
        ]);

        // 2. Projects Bar Chart endpoint (unfiltered)
        $barRes = $this->sendWithJar('GET', route('customer.dashboard.projects-count', [], false), $jar);
        $barRes->assertOk()->assertJson([
            'success' => true,
            'data' => [
                'labels' => [2025, 2026],
                'data' => [1, 1],
            ],
        ]);

        // 2b. Projects Bar Chart endpoint (filtered by flow & category)
        $filteredBarRes = $this->sendWithJar('GET', route('customer.dashboard.projects-count', [
            'project_flow' => 'agile',
            'project_category_ids' => [$categoryWeb->id],
            'month' => 3,
        ], false), $jar);
        $filteredBarRes->assertOk()->assertJson([
            'success' => true,
            'data' => [
                'labels' => [2025],
                'data' => [1],
            ],
        ]);

        // 3. Projects by Status endpoint
        $statusRes = $this->sendWithJar('GET', route('customer.dashboard.projects-by-status', [], false), $jar);
        $statusRes->assertOk()->assertJson([
            'success' => true,
            'data' => [
                'total_projects' => 2,
                'labels' => ['Completed', 'In Progress'],
                'values' => [1, 1],
            ],
        ]);

        // 4. Projects by Service Type endpoint
        $serviceRes = $this->sendWithJar('GET', route('customer.dashboard.projects-by-service-type', [], false), $jar);
        $serviceRes->assertOk()->assertJson([
            'success' => true,
            'data' => [
                'total_projects' => 2,
                'labels' => ['UI/UX Design', 'Unassigned'],
                'values' => [1, 1],
            ],
        ]);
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

    private function createProjectStatus(string $name, string $type, bool $isCompleted): ProjectStatus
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
