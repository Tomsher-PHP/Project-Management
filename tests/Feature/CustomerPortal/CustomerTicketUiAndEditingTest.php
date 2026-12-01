<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketCategory;
use App\Models\TicketMessage;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\TicketService as CoreTicketService;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CustomerTicketUiAndEditingTest extends TestCase
{
    use DatabaseTransactions;

    protected TicketCategory $defaultCategory;
    protected TicketCategory $otherCategory;
    protected TicketCategory $inactiveCategory;
    protected TicketStatus $openStatus;
    protected TicketStatus $inProgressStatus;
    protected TicketStatus $awaitingCustomerStatus;
    protected TicketStatus $resolvedStatus;
    protected ProjectStatus $projectOpenStatus;
    protected ProjectStatus $projectArchivedStatus;
    protected Customer $customerA;
    protected Customer $customerB;
    protected Project $projectA;
    protected Project $projectB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketStatusSeeder::class);

        $this->defaultCategory = TicketCategory::query()->active()->default()->firstOrFail();
        $this->otherCategory = TicketCategory::query()->active()->whereKeyNot($this->defaultCategory->getKey())->firstOrFail();
        $this->inactiveCategory = TicketCategory::create([
            'name' => 'Legacy Inactive Category',
            'sort_order' => 99,
            'is_active' => false,
        ]);

        $this->openStatus = TicketStatus::query()->active()->default()->ofType(TicketStatus::TYPE_OPEN)->firstOrFail();
        $this->inProgressStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_IN_PROGRESS)->firstOrFail();
        $this->awaitingCustomerStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_AWAITING_CUSTOMER)->firstOrFail();
        $this->resolvedStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_RESOLVED)->firstOrFail();

        $this->projectOpenStatus = ProjectStatus::firstOrCreate(
            ['name' => 'UI Test Open Status'],
            ['code' => '992001', 'color' => '#3B82F6', 'type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true, 'is_completed' => false]
        );

        $this->projectArchivedStatus = ProjectStatus::firstOrCreate(
            ['name' => 'UI Test Archived Status'],
            ['code' => '992002', 'color' => '#EF4444', 'type' => ProjectStatus::TYPE_ARCHIVED, 'sort_order' => 2, 'is_active' => true, 'is_completed' => false]
        );

        $this->customerA = $this->makeCustomer('UI Alpha', 'uialpha@example.com', 'ui_alpha');
        $this->customerB = $this->makeCustomer('UI Beta', 'uibeta@example.com', 'ui_beta');

        $this->projectA = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Alpha UI Project',
            'customer_id' => $this->customerA->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);

        $this->projectB = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Beta UI Project',
            'customer_id' => $this->customerB->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);
    }

    protected function makeCustomer(string $name, string $email, string $username): Customer
    {
        return Customer::create([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => $name,
            'email' => $email,
            'username' => $username,
            'password' => Hash::make('SecretPass123!'),
            'password_set_at' => now(),
            'is_active' => true,
            'login_enabled' => true,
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

        $dash = $this->sendWithJar('GET', route('customer.dashboard', [], false), $jar);
        if (preg_match('/name="csrf-token"\s+content="([^"]+)"/', $dash->getContent(), $csrfMatches)) {
            $jar['_csrf'] = $csrfMatches[1];
        }

        return $jar;
    }

    private function sendWithJar(string $method, string $uri, array &$jar, array $data = [], array $server = [])
    {
        $cookiesToSend = [];
        foreach ($jar as $name => $cookie) {
            if ($name === '_csrf') {
                continue;
            }
            if (str_starts_with($uri, $cookie['path'])) {
                $cookiesToSend[$name] = $cookie['value'];
            }
        }

        if ($method !== 'GET' && ! isset($data['_token']) && isset($jar['_csrf'])) {
            $server['HTTP_X_CSRF_TOKEN'] = $jar['_csrf'];
        }

        $response = $this->call($method, $uri, $data, $cookiesToSend, [], $server);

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

    private function sendJsonWithJar(string $method, string $uri, array &$jar, array $data = [])
    {
        return $this->sendWithJar($method, $uri, $jar, $data, [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);
    }

    public function test_tickets_blade_page_sidebar_badge_and_summary_group_filtering(): void
    {
        $this->get(route('customer.tickets.index'))->assertRedirect(route('customer.login'));

        $coreService = app(CoreTicketService::class);
        $staff = User::factory()->create(['is_active' => true, 'is_super_admin' => true]);

        $tOpen = $coreService->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Open Customer Ticket UI',
            'description' => '<p>Open UI</p>',
        ]);

        // Staff-created awaiting customer ticket -> counts in unread badge (1)
        $tAwaiting = $coreService->create($staff, [
            'project_id' => $this->projectA->id,
            'subject' => 'Staff Created Awaiting Reply',
            'description' => '<p>Reply needed</p>',
        ]);
        $tAwaiting->status_id = $this->awaitingCustomerStatus->id;
        $tAwaiting->save();

        // Other customer ticket must not appear
        $coreService->create($this->customerB, [
            'project_id' => $this->projectB->id,
            'subject' => 'Beta Secret Ticket',
            'description' => '<p>Secret</p>',
        ]);

        $jarA = $this->signInCustomerWithJar($this->customerA);

        $page = $this->sendWithJar('GET', route('customer.tickets.index', [], false), $jarA);
        $page->assertOk();
        $page->assertSeeText('Tickets');
        $page->assertSeeText('Create Ticket');
        $page->assertSeeText('Open Customer Ticket UI');
        $page->assertSeeText('Staff Created Awaiting Reply');
        $page->assertDontSeeText('Beta Secret Ticket');
        $page->assertSee('data-cp-sidebar-unread-badge', false);

        // Summary group filter via AJAX
        $awaitingRes = $this->sendJsonWithJar(
            'GET',
            route('customer.tickets.index', ['status_group' => 'awaiting_customer'], false),
            $jarA
        )->assertOk();
        $this->assertCount(1, $awaitingRes->json('data.tickets.data'));
        $this->assertSame($tAwaiting->ticket_number, $awaitingRes->json('data.tickets.data.0.ticket_number'));
    }

    public function test_customer_editing_eligibility_and_update_workflow(): void
    {
        $coreService = app(CoreTicketService::class);
        $staff = User::factory()->create(['is_active' => true, 'is_super_admin' => true]);

        $editableTicket = $coreService->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Editable Subject',
            'description' => '<p>Initial description</p>',
        ]);

        $jarA = $this->signInCustomerWithJar($this->customerA);
        $jarB = $this->signInCustomerWithJar($this->customerB);

        // Customer A can fetch edit dependencies; Customer B cannot
        $this->sendJsonWithJar('GET', route('customer.tickets.edit', ['ticket' => $editableTicket->id], false), $jarA)
            ->assertOk()
            ->assertJsonPath('data.ticket.subject', 'Editable Subject');

        $this->sendJsonWithJar('GET', route('customer.tickets.edit', ['ticket' => $editableTicket->id], false), $jarB)
            ->assertNotFound();

        // Unchanged submission produces no new activities
        $initialCount = $editableTicket->activities()->count();
        $this->sendJsonWithJar('PUT', route('customer.tickets.update', ['ticket' => $editableTicket->id], false), $jarA, [
            'category_id' => $this->defaultCategory->id,
            'subject' => 'Editable Subject',
            'description' => '<p>Initial description</p>',
            'priority' => Ticket::PRIORITY_MEDIUM,
        ])->assertOk()->assertJsonPath('data.updated', false);
        $this->assertSame($initialCount, $editableTicket->activities()->count());

        // Valid update with XSS + protected fields ignored
        $this->sendJsonWithJar('PUT', route('customer.tickets.update', ['ticket' => $editableTicket->id], false), $jarA, [
            'category_id' => $this->otherCategory->id,
            'subject' => 'Updated Subject',
            'description' => '<p>Updated body</p><script>alert(1)</script>',
            'priority' => Ticket::PRIORITY_HIGH,
            'project_id' => $this->projectB->id,
            'customer_id' => $this->customerB->id,
            'status_id' => $this->resolvedStatus->id,
        ])->assertOk()->assertJsonPath('data.updated', true);

        $editableTicket->refresh();
        $this->assertSame('Updated Subject', $editableTicket->subject);
        $this->assertSame($this->otherCategory->id, $editableTicket->category_id);
        $this->assertSame(Ticket::PRIORITY_HIGH, $editableTicket->priority);
        $this->assertSame($this->projectA->id, $editableTicket->project_id);
        $this->assertSame($this->customerA->id, $editableTicket->customer_id);
        $this->assertSame($this->openStatus->id, $editableTicket->status_id);
        $this->assertStringNotContainsString('<script>', $editableTicket->description);

        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $editableTicket->id, 'action' => TicketActivity::ACTION_CATEGORY_CHANGED, 'actor_type' => Customer::class]);
        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $editableTicket->id, 'action' => TicketActivity::ACTION_PRIORITY_CHANGED, 'actor_type' => Customer::class]);
        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $editableTicket->id, 'action' => TicketActivity::ACTION_UPDATED, 'actor_type' => Customer::class]);

        // Switching to inactive category is rejected
        $this->sendJsonWithJar('PUT', route('customer.tickets.update', ['ticket' => $editableTicket->id], false), $jarA, [
            'category_id' => $this->inactiveCategory->id,
            'subject' => 'Updated Subject',
            'description' => '<p>Updated body</p>',
            'priority' => Ticket::PRIORITY_HIGH,
        ])->assertUnprocessable();

        // Once read by internal team -> cannot edit
        $editableTicket->is_read = true;
        $editableTicket->read_at = now();
        $editableTicket->save();
        $this->sendJsonWithJar('GET', route('customer.tickets.edit', ['ticket' => $editableTicket->id], false), $jarA)->assertForbidden();
        $this->sendJsonWithJar('PUT', route('customer.tickets.update', ['ticket' => $editableTicket->id], false), $jarA, [
            'category_id' => $this->otherCategory->id,
            'subject' => 'Blocked',
            'description' => '<p>Blocked</p>',
            'priority' => Ticket::PRIORITY_LOW,
        ])->assertForbidden();

        // Staff-created ticket -> cannot edit
        $staffTicket = $coreService->create($staff, [
            'project_id' => $this->projectA->id,
            'subject' => 'Staff Created',
            'description' => '<p>Staff</p>',
        ]);
        $this->sendJsonWithJar('GET', route('customer.tickets.edit', ['ticket' => $staffTicket->id], false), $jarA)->assertForbidden();

        // Ticket with staff reply -> cannot edit
        $repliedTicket = $coreService->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Replied Ticket',
            'description' => '<p>Body</p>',
        ]);
        TicketMessage::create([
            'ticket_id' => $repliedTicket->id,
            'author_type' => User::class,
            'author_id' => $staff->id,
            'message_type' => TicketMessage::TYPE_STAFF_REPLY,
            'body' => '<p>Reply</p>',
            'is_internal' => false,
        ]);
        $this->sendJsonWithJar('GET', route('customer.tickets.edit', ['ticket' => $repliedTicket->id], false), $jarA)->assertForbidden();

        // Non-open status -> cannot edit
        $inProgTicket = $coreService->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'In Progress Ticket',
            'description' => '<p>Body</p>',
        ]);
        $inProgTicket->status_id = $this->inProgressStatus->id;
        $inProgTicket->save();
        $this->sendJsonWithJar('GET', route('customer.tickets.edit', ['ticket' => $inProgTicket->id], false), $jarA)->assertForbidden();
    }

    public function test_project_detail_tickets_tab_and_eligibility(): void
    {
        $coreService = app(CoreTicketService::class);
        $coreService->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Project A Ticket',
            'description' => '<p>Details</p>',
        ]);

        $archivedProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Archived Project A',
            'customer_id' => $this->customerA->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectArchivedStatus->id,
            'is_active' => true,
        ]);

        $jarA = $this->signInCustomerWithJar($this->customerA);

        // Project show page includes Tickets tab
        $show = $this->sendWithJar('GET', route('customer.projects.show', ['project' => $this->projectA->id], false), $jarA);
        $show->assertOk();
        $show->assertSeeText('Tickets');

        // Eligible project Tickets tab renders ticket & Create Ticket button
        $tabRes = $this->sendJsonWithJar('GET', route('customer.projects.tabs.show', ['project' => $this->projectA->id, 'tab' => 'tickets'], false), $jarA)
            ->assertOk();
        $this->assertStringContainsString('Project A Ticket', $tabRes->json('html'));
        $this->assertStringContainsString('data-cp-ticket-create-trigger', $tabRes->json('html'));

        // Archived project Tickets tab omits Create Ticket button
        $archTabRes = $this->sendJsonWithJar('GET', route('customer.projects.tabs.show', ['project' => $archivedProject->id, 'tab' => 'tickets'], false), $jarA)
            ->assertOk();
        $this->assertStringNotContainsString('data-cp-ticket-create-trigger', $archTabRes->json('html'));
    }

    public function test_sorting_view_button_links_and_filter_options(): void
    {
        $coreService = app(CoreTicketService::class);

        $t1 = $coreService->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'category_id' => $this->defaultCategory->id,
            'subject' => 'Alpha First',
            'description' => '<p>First</p>',
            'priority' => Ticket::PRIORITY_LOW,
        ]);

        $t2 = $coreService->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'category_id' => $this->otherCategory->id,
            'subject' => 'Zulu Second',
            'description' => '<p>Second</p>',
            'priority' => Ticket::PRIORITY_URGENT,
        ]);

        $jarA = $this->signInCustomerWithJar($this->customerA);

        // Main listing renders sortable headers, View button hrefs, and active filter options
        $page = $this->sendWithJar('GET', route('customer.tickets.index', [], false), $jarA);
        $page->assertOk();
        $page->assertSee(route('customer.tickets.show', $t1->id, false), false);
        $page->assertSee('sort_by=subject', false);
        $page->assertSee('sort_by=project.name', false);
        $page->assertSee('sort_by=category.name', false);
        $page->assertSee('sort_by=priority', false);
        $page->assertSee('sort_by=status.name', false);
        $page->assertSee('sort_by=last_public_activity_at', false);
        $page->assertSeeText($this->otherCategory->name);

        // Database-level sorting by subject asc/desc and priority desc
        $ascRes = $this->sendJsonWithJar('GET', route('customer.tickets.index', ['sort_by' => 'subject', 'sort_dir' => 'asc'], false), $jarA)->assertOk();
        $this->assertSame($t1->id, $ascRes->json('data.tickets.data.0.id'));

        $descRes = $this->sendJsonWithJar('GET', route('customer.tickets.index', ['sort_by' => 'subject', 'sort_dir' => 'desc'], false), $jarA)->assertOk();
        $this->assertSame($t2->id, $descRes->json('data.tickets.data.0.id'));

        $prioDesc = $this->sendJsonWithJar('GET', route('customer.tickets.index', ['sort_by' => 'priority', 'sort_dir' => 'desc'], false), $jarA)->assertOk();
        $this->assertSame($t2->id, $prioDesc->json('data.tickets.data.0.id'));

        // Relationship sorting works at DB level
        $this->sendJsonWithJar('GET', route('customer.tickets.index', ['sort_by' => 'project.name', 'sort_dir' => 'asc'], false), $jarA)->assertOk();
        $this->sendJsonWithJar('GET', route('customer.tickets.index', ['sort_by' => 'category.name', 'sort_dir' => 'asc'], false), $jarA)->assertOk();
        $this->sendJsonWithJar('GET', route('customer.tickets.index', ['sort_by' => 'status.name', 'sort_dir' => 'asc'], false), $jarA)->assertOk();

        // Invalid sort_by rejected
        $this->sendJsonWithJar('GET', route('customer.tickets.index', ['sort_by' => 'last_internal_activity_at'], false), $jarA)->assertUnprocessable();

        // Project detail Tickets tab also renders View button href
        $tabRes = $this->sendJsonWithJar('GET', route('customer.projects.tabs.show', ['project' => $this->projectA->id, 'tab' => 'tickets'], false), $jarA)->assertOk();
        $this->assertStringContainsString(route('customer.tickets.show', $t1->id, false), $tabRes->json('html'));
    }
}
