<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectMember;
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
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CustomerTicketBackendTest extends TestCase
{
    use DatabaseTransactions;

    protected TicketCategory $defaultCategory;
    protected TicketCategory $otherCategory;
    protected TicketStatus $openStatus;
    protected TicketStatus $inProgressStatus;
    protected TicketStatus $awaitingCustomerStatus;
    protected TicketStatus $resolvedStatus;
    protected TicketStatus $cancelledStatus;
    protected ProjectStatus $projectOpenStatus;
    protected ProjectStatus $projectCompletedStatus;
    protected ProjectStatus $projectArchivedStatus;
    protected Customer $customerA;
    protected Customer $customerB;
    protected Project $projectA;
    protected Project $projectB;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['ticket.view', 'ticket.create', 'project.view_all_projects'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketStatusSeeder::class);

        $this->defaultCategory = TicketCategory::query()->active()->default()->firstOrFail();
        $this->otherCategory = TicketCategory::query()
            ->active()
            ->whereKeyNot($this->defaultCategory->getKey())
            ->firstOrFail();

        $this->openStatus = TicketStatus::query()->active()->default()->ofType(TicketStatus::TYPE_OPEN)->firstOrFail();
        $this->inProgressStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_IN_PROGRESS)->firstOrFail();
        $this->awaitingCustomerStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_AWAITING_CUSTOMER)->firstOrFail();
        $this->resolvedStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_RESOLVED)->firstOrFail();
        $this->cancelledStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_CANCELLED)->firstOrFail();

        $this->projectOpenStatus = ProjectStatus::firstOrCreate(
            ['name' => 'CP Test Open Status'],
            ['code' => '991001', 'color' => '#3B82F6', 'type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true, 'is_completed' => false]
        );

        $this->projectCompletedStatus = ProjectStatus::firstOrCreate(
            ['name' => 'CP Test Completed Status'],
            ['code' => '991002', 'color' => '#22C55E', 'type' => ProjectStatus::TYPE_COMPLETED, 'sort_order' => 2, 'is_active' => true, 'is_completed' => true]
        );

        $this->projectArchivedStatus = ProjectStatus::firstOrCreate(
            ['name' => 'CP Test Archived Status'],
            ['code' => '991003', 'color' => '#EF4444', 'type' => ProjectStatus::TYPE_ARCHIVED, 'sort_order' => 3, 'is_active' => true, 'is_completed' => false]
        );

        $this->customerA = $this->makeCustomer('Customer Alpha', 'alpha@example.com', 'alpha_user');
        $this->customerB = $this->makeCustomer('Customer Beta', 'beta@example.com', 'beta_user');

        $this->projectA = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Alpha Web Portal',
            'customer_id' => $this->customerA->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
            'is_public' => true,
        ]);

        $this->projectB = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Beta Mobile App',
            'customer_id' => $this->customerB->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
            'is_public' => true,
        ]);
    }

    protected function makeCustomer(string $name, string $email, string $username, bool $isActive = true, bool $loginEnabled = true): Customer
    {
        return Customer::create([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => $name,
            'email' => $email,
            'username' => $username,
            'password' => Hash::make('SecretPass123!'),
            'password_set_at' => now(),
            'is_active' => $isActive,
            'login_enabled' => $loginEnabled,
        ]);
    }

    private function signInCustomerWithJar(Customer $customer): array
    {
        config(['session.driver' => 'database']);

        $jar = [];
        $loginPage = $this->sendWithJar('GET', route('customer.login', [], false), $jar);
        preg_match('/name="_token"\s+value="([^"]+)"/', $loginPage->getContent(), $matches);
        $csrf = $matches[1] ?? '';

        $this->sendWithJar('POST', route('customer.login.store', [], false), $jar, [
            '_token' => $csrf,
            'username' => $customer->username,
            'password' => 'SecretPass123!',
        ])->assertRedirect(route('customer.dashboard'));

        // Capture fresh post-login CSRF token from dashboard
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

    public function test_authentication_and_session_guards_are_enforced(): void
    {
        $this->getJson(route('customer.tickets.index'))->assertUnauthorized();
        $this->getJson(route('customer.tickets.create'))->assertUnauthorized();
        $this->postJson(route('customer.tickets.store'), [])->assertUnauthorized();

        // Internal PMS web user cannot access Customer Portal ticket endpoints
        $internalUser = User::factory()->create(['is_active' => true, 'is_super_admin' => true]);
        $this->actingAs($internalUser, 'web')
            ->getJson(route('customer.tickets.index'))
            ->assertUnauthorized();

        // Sign in Customer A, then deactivate / disable / revoke session
        $jarA = $this->signInCustomerWithJar($this->customerA);
        $this->sendJsonWithJar('GET', route('customer.tickets.index', [], false), $jarA)->assertOk();

        // Deactivate customer -> next request fails with 403
        $this->customerA->update(['is_active' => false]);
        $this->sendJsonWithJar('GET', route('customer.tickets.index', [], false), $jarA)->assertForbidden();

        // Disabled login customer -> next request fails with 403
        $custC = $this->makeCustomer('Customer C', 'custc@example.com', 'custc_user', true, true);
        $jarC = $this->signInCustomerWithJar($custC);
        $custC->update(['login_enabled' => false]);
        $this->sendJsonWithJar('GET', route('customer.tickets.index', [], false), $jarC)->assertForbidden();
    }

    public function test_customer_ownership_and_project_reassignment_isolation(): void
    {
        $coreService = app(CoreTicketService::class);

        $ticketA = $coreService->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Alpha Support Request',
            'description' => '<p>Alpha body</p>',
        ]);

        $ticketB = $coreService->create($this->customerB, [
            'project_id' => $this->projectB->id,
            'subject' => 'Beta Private Request',
            'description' => '<p>Beta body</p>',
        ]);

        $jarA = $this->signInCustomerWithJar($this->customerA);
        $jarB = $this->signInCustomerWithJar($this->customerB);

        // Customer A sees only Alpha ticket, never Beta
        $res = $this->sendJsonWithJar('GET', route('customer.tickets.index', [], false), $jarA)->assertOk();

        $this->assertCount(1, $res->json('data.tickets.data'));
        $this->assertSame($ticketA->ticket_number, $res->json('data.tickets.data.0.ticket_number'));
        $this->assertSame(1, $res->json('data.summary.total'));

        // Search and project filter cannot leak Customer B's tickets
        $searchBeta = $this->sendJsonWithJar(
            'GET',
            route('customer.tickets.index', ['search' => 'Beta', 'project_id' => $this->projectB->id], false),
            $jarA
        )->assertOk();
        $this->assertCount(0, $searchBeta->json('data.tickets.data'));

        // Reassign projectA to customerB
        $this->projectA->customer_id = $this->customerB->id;
        $this->projectA->save();

        // Customer B must NOT see Customer A's historical ticket on projectA
        $resB = $this->sendJsonWithJar('GET', route('customer.tickets.index', [], false), $jarB)->assertOk();
        $this->assertCount(1, $resB->json('data.tickets.data'));
        $this->assertSame($ticketB->ticket_number, $resB->json('data.tickets.data.0.ticket_number'));

        // Customer A still sees their historical ticket, with restricted project label
        $resA = $this->sendJsonWithJar('GET', route('customer.tickets.index', [], false), $jarA)->assertOk();
        $this->assertCount(1, $resA->json('data.tickets.data'));
        $this->assertTrue($resA->json('data.tickets.data.0.project.is_restricted'));
        $this->assertSame('Archived Project', $resA->json('data.tickets.data.0.project.name'));
    }

    public function test_customer_ticket_creation_eligibility_defaults_numbering_and_assignment(): void
    {
        $leader = User::factory()->create(['is_active' => true]);
        $leader->givePermissionTo('ticket.view');
        ProjectMember::create([
            'project_id' => $this->projectA->id,
            'user_id' => $leader->id,
            'project_role' => 'team_leader',
            'is_active' => true,
        ]);

        $jarA = $this->signInCustomerWithJar($this->customerA);

        // Create dependencies with preselected project
        $deps = $this->sendJsonWithJar(
            'GET',
            route('customer.tickets.create', ['project_id' => $this->projectA->id], false),
            $jarA
        )->assertOk();
        $this->assertSame($this->projectA->id, $deps->json('data.defaults.project_id'));
        $this->assertSame($this->defaultCategory->id, $deps->json('data.defaults.category_id'));
        $this->assertSame(Ticket::PRIORITY_MEDIUM, $deps->json('data.defaults.priority'));

        // Preselected project belonging to another customer returns null silently
        $otherDeps = $this->sendJsonWithJar(
            'GET',
            route('customer.tickets.create', ['project_id' => $this->projectB->id], false),
            $jarA
        )->assertOk();
        $this->assertNull($otherDeps->json('data.defaults.project_id'));

        // Valid creation with XSS payload + protected field injection attempt
        $storeRes = $this->sendJsonWithJar('POST', route('customer.tickets.store', [], false), $jarA, [
            'project_id' => $this->projectA->id,
            'subject' => '  Portal ticket subject  ',
            'description' => '<p>Customer issue</p><script>alert(1)</script>',
            'customer_id' => $this->customerB->id,
            'status_id' => $this->resolvedStatus->id,
            'assigned_to' => null,
            'ticket_number' => 'TKT-FAKE',
        ])->assertCreated();

        $ticketId = $storeRes->json('data.id');
        $ticket = Ticket::findOrFail($ticketId);

        $this->assertSame(sprintf('TKT-%06d', $ticketId), $ticket->ticket_number);
        $this->assertSame($this->customerA->id, $ticket->customer_id);
        $this->assertSame($this->defaultCategory->id, $ticket->category_id);
        $this->assertSame($this->openStatus->id, $ticket->status_id);
        $this->assertSame(Ticket::PRIORITY_MEDIUM, $ticket->priority);
        $this->assertSame(Customer::class, $ticket->created_by_type);
        $this->assertSame($this->customerA->id, $ticket->created_by_id);
        $this->assertNull($ticket->assigned_to);
        $this->assertStringNotContainsString('<script>', $ticket->description);

        // Response must not expose internal fields
        $this->assertArrayNotHasKey('assigned_to', $storeRes->json('data'));
        $this->assertArrayNotHasKey('last_internal_activity_at', $storeRes->json('data'));

        // Activity: public created only (no automatic assignment)
        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivity::ACTION_CREATED,
            'is_internal' => false,
        ]);
        $this->assertDatabaseMissing('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivity::ACTION_ASSIGNED,
        ]);

        // Completed project is eligible
        $completedProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Completed Alpha Project',
            'customer_id' => $this->customerA->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectCompletedStatus->id,
            'is_active' => true,
            'is_public' => true,
        ]);

        $this->sendJsonWithJar('POST', route('customer.tickets.store', [], false), $jarA, [
            'project_id' => $completedProject->id,
            'subject' => 'Completed project support',
            'description' => '<p>Need assistance</p>',
        ])->assertCreated();

        // Other customer's project, archived project, empty sanitized description rejected
        $archivedProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Archived Alpha',
            'customer_id' => $this->customerA->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectArchivedStatus->id,
            'is_active' => true,
            'is_public' => true,
        ]);

        $this->sendJsonWithJar('POST', route('customer.tickets.store', [], false), $jarA, [
            'project_id' => $this->projectB->id,
            'subject' => 'Cross customer',
            'description' => '<p>Body</p>',
        ])->assertUnprocessable();

        $this->sendJsonWithJar('POST', route('customer.tickets.store', [], false), $jarA, [
            'project_id' => $archivedProject->id,
            'subject' => 'Archived',
            'description' => '<p>Body</p>',
        ])->assertUnprocessable();

        $this->sendJsonWithJar('POST', route('customer.tickets.store', [], false), $jarA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Empty HTML',
            'description' => '<script>alert(1)</script><p>   </p>',
        ])->assertUnprocessable();
    }

    public function test_summary_counts_sorting_filters_and_unread_indicators(): void
    {
        $coreService = app(CoreTicketService::class);
        $staff = User::factory()->create(['is_active' => true, 'is_super_admin' => true]);

        // 1. Customer-created open ticket (unread initial by customer must NOT count as unread for customer)
        $tOpen = $coreService->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Open Customer Ticket',
            'description' => '<p>Open</p>',
            'priority' => Ticket::PRIORITY_HIGH,
        ]);

        // 2. Staff-created ticket on behalf of customer (unread by customer -> counts as unread!)
        $tStaffCreated = $coreService->create($staff, [
            'project_id' => $this->projectA->id,
            'category_id' => $this->otherCategory->id,
            'subject' => 'Staff Created Ticket',
            'description' => '<p>Staff created</p>',
        ]);
        $tStaffCreated->status_id = $this->awaitingCustomerStatus->id;
        $tStaffCreated->save();

        // 3. Resolved ticket with unread staff reply + internal note + soft-deleted staff reply
        $tResolved = $coreService->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Resolved Ticket',
            'description' => '<p>Resolved</p>',
        ]);
        $tResolved->status_id = $this->resolvedStatus->id;
        $tResolved->save();

        TicketMessage::create([
            'ticket_id' => $tResolved->id,
            'author_type' => User::class,
            'author_id' => $staff->id,
            'message_type' => TicketMessage::TYPE_STAFF_REPLY,
            'body' => '<p>Fixed</p>',
            'is_internal' => false,
        ]);

        // Internal note on tOpen must NOT trigger unread for customer
        TicketMessage::create([
            'ticket_id' => $tOpen->id,
            'author_type' => User::class,
            'author_id' => $staff->id,
            'message_type' => TicketMessage::TYPE_INTERNAL_NOTE,
            'body' => '<p>Internal note</p>',
            'is_internal' => true,
        ]);

        // Soft-deleted staff reply on tOpen must NOT trigger unread
        $deletedReply = TicketMessage::create([
            'ticket_id' => $tOpen->id,
            'author_type' => User::class,
            'author_id' => $staff->id,
            'message_type' => TicketMessage::TYPE_STAFF_REPLY,
            'body' => '<p>Deleted</p>',
            'is_internal' => false,
        ]);
        $deletedReply->delete();

        // 4. Cancelled ticket counts in total only
        $tCancelled = $coreService->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Cancelled Ticket',
            'description' => '<p>Cancelled</p>',
        ]);
        $tCancelled->status_id = $this->cancelledStatus->id;
        $tCancelled->save();

        $jarA = $this->signInCustomerWithJar($this->customerA);
        $res = $this->sendJsonWithJar('GET', route('customer.tickets.index', [], false), $jarA)->assertOk();

        $this->assertSame(4, $res->json('data.summary.total'));
        $this->assertSame(1, $res->json('data.summary.open'));
        $this->assertSame(1, $res->json('data.summary.awaiting_customer'));
        $this->assertSame(1, $res->json('data.summary.resolved'));
        $this->assertSame(2, $res->json('data.unread_count'));

        // Verify listing did NOT mutate is_read flags
        $this->assertFalse($tStaffCreated->fresh()->is_read);

        // Verify response security (no internal fields leaked)
        $firstItem = $res->json('data.tickets.data.0');
        $this->assertArrayNotHasKey('assigned_to', $firstItem);
        $this->assertArrayNotHasKey('last_internal_activity_at', $firstItem);
        $this->assertArrayNotHasKey('tasks', $firstItem);
        $this->assertArrayNotHasKey('internal_notes', $firstItem);

        // Filter by priority
        $highRes = $this->sendJsonWithJar(
            'GET',
            route('customer.tickets.index', ['priority' => Ticket::PRIORITY_HIGH], false),
            $jarA
        )->assertOk();
        $this->assertCount(1, $highRes->json('data.tickets.data'));
        $this->assertSame($tOpen->ticket_number, $highRes->json('data.tickets.data.0.ticket_number'));
    }
}
