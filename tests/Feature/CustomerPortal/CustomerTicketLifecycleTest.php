<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketCategory;
use App\Models\TicketMessage;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\AttachmentService;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class CustomerTicketLifecycleTest extends TestCase
{
    use DatabaseTransactions;

    protected TicketCategory $defaultCategory;
    protected TicketStatus $openStatus;
    protected TicketStatus $inProgressStatus;
    protected TicketStatus $awaitingCustomerStatus;
    protected TicketStatus $onHoldStatus;
    protected TicketStatus $resolvedStatus;
    protected TicketStatus $closedStatus;
    protected TicketStatus $cancelledStatus;
    protected ProjectStatus $projectOpenStatus;
    protected ProjectStatus $projectArchivedStatus;
    protected Customer $customerA;
    protected Customer $customerB;
    protected Project $projectA;
    protected Project $projectB;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketStatusSeeder::class);

        $this->defaultCategory = TicketCategory::query()->active()->default()->firstOrFail();
        $this->openStatus = TicketStatus::query()->active()->default()->ofType(TicketStatus::TYPE_OPEN)->firstOrFail();
        $this->inProgressStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_IN_PROGRESS)->firstOrFail();
        $this->awaitingCustomerStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_AWAITING_CUSTOMER)->firstOrFail();
        $this->onHoldStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_ON_HOLD)->firstOrFail();
        $this->resolvedStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_RESOLVED)->firstOrFail();
        $this->closedStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_CLOSED)->firstOrFail();
        $this->cancelledStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_CANCELLED)->firstOrFail();

        $this->projectOpenStatus = ProjectStatus::firstOrCreate(
            ['name' => 'J11 Test Open Status'],
            ['code' => '994001', 'color' => '#3B82F6', 'type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true, 'is_completed' => false]
        );

        $this->projectArchivedStatus = ProjectStatus::firstOrCreate(
            ['name' => 'J11 Test Archived Status'],
            ['code' => '994002', 'color' => '#64748B', 'type' => ProjectStatus::TYPE_ARCHIVED, 'sort_order' => 2, 'is_active' => true, 'is_completed' => false]
        );

        $this->customerA = $this->makeCustomer('J11 Alpha', 'j11alpha@example.com', 'j11_alpha');
        $this->customerB = $this->makeCustomer('J11 Beta', 'j11beta@example.com', 'j11_beta');

        $this->projectA = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'J11 Alpha Project',
            'customer_id' => $this->customerA->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);

        $this->projectB = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'J11 Beta Project',
            'customer_id' => $this->customerB->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);

        $this->staffUser = User::factory()->create();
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

    private function sendWithJar(string $method, string $uri, array &$jar, array $data = [], array $files = [], array $server = [])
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

        $response = $this->call($method, $uri, $data, $cookiesToSend, $files, $server);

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

    private function jsonServer(): array
    {
        return [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ];
    }

    protected function makeTicket(Customer $customer, Project $project, TicketStatus $status, array $overrides = []): Ticket
    {
        $ticket = new Ticket([
            'category_id' => $this->defaultCategory->id,
            'status_id' => $status->id,
            'subject' => $overrides['subject'] ?? 'Lifecycle test ticket',
            'description' => $overrides['description'] ?? '<p>Initial description</p>',
            'priority' => $overrides['priority'] ?? Ticket::PRIORITY_MEDIUM,
            'assigned_to' => $overrides['assigned_to'] ?? $this->staffUser->id,
        ]);

        $ticket->ticket_number = 'TMP-' . uniqid('', true);
        $ticket->customer_id = $customer->id;
        $ticket->project_id = $project->id;
        $ticket->created_by_type = $overrides['created_by_type'] ?? Customer::class;
        $ticket->created_by_id = $overrides['created_by_id'] ?? $customer->id;
        $ticket->is_read = $overrides['is_read'] ?? false;
        $ticket->read_at = $overrides['read_at'] ?? null;
        $ticket->first_staff_response_at = $overrides['first_staff_response_at'] ?? null;
        $ticket->last_staff_reply_at = $overrides['last_staff_reply_at'] ?? null;
        $ticket->resolved_at = $overrides['resolved_at'] ?? ($status->type === TicketStatus::TYPE_RESOLVED ? now()->utc()->subHour() : null);
        $ticket->closed_at = $overrides['closed_at'] ?? null;
        $ticket->cancelled_at = $overrides['cancelled_at'] ?? null;
        $ticket->last_public_activity_at = now()->utc()->subMinutes(10);
        $ticket->last_internal_activity_at = now()->utc()->subMinutes(10);
        $ticket->save();

        $ticket->ticket_number = 'TCK-' . str_pad((string) $ticket->id, 6, '0', STR_PAD_LEFT);
        $ticket->save();

        return $ticket->fresh();
    }

    public function test_confirm_resolution_workflow_and_security(): void
    {
        $jarA = $this->signInCustomerWithJar($this->customerA);
        $jarB = $this->signInCustomerWithJar($this->customerB);

        $resolvedAt = now()->utc()->subHours(2);
        $ticket = $this->makeTicket($this->customerA, $this->projectA, $this->resolvedStatus, [
            'resolved_at' => $resolvedAt,
            'created_by_type' => User::class,
            'created_by_id' => $this->staffUser->id,
        ]);

        // Cross-customer confirm forbidden (404 from ownership scope)
        $this->sendWithJar('POST', route('customer.tickets.confirm_resolution', $ticket->id, false), $jarB, [], [], $this->jsonServer())
            ->assertNotFound();

        // Owner confirms resolved ticket
        $response = $this->sendWithJar('POST', route('customer.tickets.confirm_resolution', $ticket->id, false), $jarA, [], [], $this->jsonServer());

        $response->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.status.type', TicketStatus::TYPE_CLOSED)
            ->assertJsonPath('data.actions.can_confirm_resolution', false)
            ->assertJsonPath('data.actions.can_reopen', false);

        $ticket->refresh();
        $this->assertSame($this->closedStatus->id, $ticket->status_id);
        $this->assertNotNull($ticket->closed_at);
        $this->assertEquals($resolvedAt->timestamp, $ticket->resolved_at->timestamp);

        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivity::ACTION_CLOSED,
            'actor_type' => Customer::class,
            'actor_id' => $this->customerA->id,
            'is_internal' => false,
        ]);

        // Repeated confirmation is rejected and does not duplicate activities
        $this->sendWithJar('POST', route('customer.tickets.confirm_resolution', $ticket->id, false), $jarA, [], [], $this->jsonServer())
            ->assertForbidden();

        $this->assertSame(
            1,
            TicketActivity::query()->where('ticket_id', $ticket->id)->where('action', TicketActivity::ACTION_CLOSED)->count()
        );

        // Open, cancelled, and restricted historical tickets cannot be confirmed
        $openTicket = $this->makeTicket($this->customerA, $this->projectA, $this->openStatus);
        $this->sendWithJar('POST', route('customer.tickets.confirm_resolution', $openTicket->id, false), $jarA, [], [], $this->jsonServer())
            ->assertForbidden();

        $cancelledTicket = $this->makeTicket($this->customerA, $this->projectA, $this->cancelledStatus);
        $this->sendWithJar('POST', route('customer.tickets.confirm_resolution', $cancelledTicket->id, false), $jarA, [], [], $this->jsonServer())
            ->assertForbidden();

        $archivedProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'J11 Archived Project',
            'customer_id' => $this->customerA->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectArchivedStatus->id,
            'is_active' => true,
        ]);
        $restrictedTicket = $this->makeTicket($this->customerA, $archivedProject, $this->resolvedStatus);
        $this->sendWithJar('POST', route('customer.tickets.confirm_resolution', $restrictedTicket->id, false), $jarA, [], [], $this->jsonServer())
            ->assertForbidden();

        // Missing active Closed status is handled safely
        TicketStatus::query()->where('type', TicketStatus::TYPE_CLOSED)->update(['is_active' => false]);
        $resolved2 = $this->makeTicket($this->customerA, $this->projectA, $this->resolvedStatus);
        $this->sendWithJar('POST', route('customer.tickets.confirm_resolution', $resolved2->id, false), $jarA, [], [], $this->jsonServer())
            ->assertUnprocessable();
        $this->assertSame($this->resolvedStatus->id, $resolved2->fresh()->status_id);
    }

    public function test_reopen_workflow_validation_attachments_and_rollback(): void
    {
        $jarA = $this->signInCustomerWithJar($this->customerA);
        $jarB = $this->signInCustomerWithJar($this->customerB);

        $firstResponse = now()->utc()->subHours(5);
        $ticket = $this->makeTicket($this->customerA, $this->projectA, $this->resolvedStatus, [
            'is_read' => true,
            'read_at' => now()->utc()->subHours(6),
            'first_staff_response_at' => $firstResponse,
        ]);

        TicketActivity::create([
            'ticket_id' => $ticket->id,
            'actor_type' => User::class,
            'actor_id' => $this->staffUser->id,
            'action' => TicketActivity::ACTION_RESOLVED,
            'description' => 'Resolved by staff',
            'is_internal' => false,
            'created_at' => now()->utc()->subHour(),
        ]);

        // Empty reason rejected
        $this->sendWithJar('POST', route('customer.tickets.reopen', $ticket->id, false), $jarA, ['reason' => '<p><br></p>'], [], $this->jsonServer())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        // Cross-customer forbidden
        $this->sendWithJar('POST', route('customer.tickets.reopen', $ticket->id, false), $jarB, ['reason' => '<p>Not working</p>'], [], $this->jsonServer())
            ->assertNotFound();

        // Valid reopen with unsafe HTML + attachment
        $file = UploadedFile::fake()->create('reopen-proof.pdf', 120, 'application/pdf');
        $response = $this->sendWithJar(
            'POST',
            route('customer.tickets.reopen', $ticket->id, false),
            $jarA,
            ['reason' => '<p>Issue still happens</p><script>alert(1)</script>'],
            ['attachments' => [$file]],
            $this->jsonServer()
        );

        $response->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.status.type', TicketStatus::TYPE_OPEN)
            ->assertJsonPath('data.actions.can_reopen', false)
            ->assertJsonPath('data.actions.can_reply', true);

        $ticket->refresh();
        $this->assertSame($this->openStatus->id, $ticket->status_id);
        $this->assertNull($ticket->resolved_at);
        $this->assertNull($ticket->closed_at);
        $this->assertSame($this->staffUser->id, $ticket->assigned_to);
        $this->assertEquals($firstResponse->timestamp, $ticket->first_staff_response_at->timestamp);
        $this->assertTrue($ticket->is_read);

        $message = TicketMessage::query()->where('ticket_id', $ticket->id)->latest('id')->firstOrFail();
        $this->assertSame(Customer::class, $message->author_type);
        $this->assertSame($this->customerA->id, $message->author_id);
        $this->assertFalse($message->is_internal);
        $this->assertFalse($message->is_read);
        $this->assertNull($message->read_at);
        $this->assertStringContainsString('Issue still happens', $message->body);
        $this->assertStringNotContainsString('<script', $message->body);

        $attachment = $message->attachments()->firstOrFail();
        Storage::disk('local')->assertExists($attachment->file_path);

        // Both reopened and customer_replied activities recorded, and resolved history preserved
        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivity::ACTION_REOPENED,
            'is_internal' => false,
        ]);
        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivity::ACTION_CUSTOMER_REPLIED,
            'is_internal' => false,
        ]);
        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivity::ACTION_RESOLVED,
        ]);

        // Repeated reopen on now-open ticket is rejected
        $this->sendWithJar('POST', route('customer.tickets.reopen', $ticket->id, false), $jarA, ['reason' => '<p>Again</p>'], [], $this->jsonServer())
            ->assertForbidden();

        // Closed / cancelled cannot be reopened
        $closedTicket = $this->makeTicket($this->customerA, $this->projectA, $this->closedStatus);
        $this->sendWithJar('POST', route('customer.tickets.reopen', $closedTicket->id, false), $jarA, ['reason' => '<p>Reopen closed</p>'], [], $this->jsonServer())
            ->assertForbidden();

        $cancelledTicket = $this->makeTicket($this->customerA, $this->projectA, $this->cancelledStatus);
        $this->sendWithJar('POST', route('customer.tickets.reopen', $cancelledTicket->id, false), $jarA, ['reason' => '<p>Reopen cancelled</p>'], [], $this->jsonServer())
            ->assertForbidden();

        // Missing active default Open status handled safely
        TicketStatus::query()->where('type', TicketStatus::TYPE_OPEN)->update(['is_default' => false]);
        $resolved2 = $this->makeTicket($this->customerA, $this->projectA, $this->resolvedStatus);
        $this->sendWithJar('POST', route('customer.tickets.reopen', $resolved2->id, false), $jarA, ['reason' => '<p>No open status</p>'], [], $this->jsonServer())
            ->assertUnprocessable();
        $this->assertSame($this->resolvedStatus->id, $resolved2->fresh()->status_id);
        $this->assertSame(0, TicketMessage::query()->where('ticket_id', $resolved2->id)->count());
    }

    public function test_failed_attachment_rolls_back_reopen_atomically(): void
    {
        $jarA = $this->signInCustomerWithJar($this->customerA);
        $ticket = $this->makeTicket($this->customerA, $this->projectA, $this->resolvedStatus);

        $mockAttachmentService = Mockery::mock(AttachmentService::class);
        $mockAttachmentService->shouldReceive('upload')->once()->andReturn(null);
        $this->app->instance(AttachmentService::class, $mockAttachmentService);

        $file = UploadedFile::fake()->create('fail.pdf', 100, 'application/pdf');
        $this->sendWithJar(
            'POST',
            route('customer.tickets.reopen', $ticket->id, false),
            $jarA,
            ['reason' => '<p>Should roll back</p>'],
            ['attachments' => [$file]],
            $this->jsonServer()
        )->assertStatus(500);

        $this->assertSame($this->resolvedStatus->id, $ticket->fresh()->status_id);
        $this->assertSame(0, TicketMessage::query()->where('ticket_id', $ticket->id)->count());
        $this->assertSame(0, TicketActivity::query()->where('ticket_id', $ticket->id)->count());
    }

    public function test_cancel_ticket_eligibility_and_workflow(): void
    {
        $jarA = $this->signInCustomerWithJar($this->customerA);
        $jarB = $this->signInCustomerWithJar($this->customerB);

        // Eligible: customer-created, unread, open, no staff reply (even with assigned_to set)
        $ticket = $this->makeTicket($this->customerA, $this->projectA, $this->openStatus, [
            'assigned_to' => $this->staffUser->id,
            'is_read' => false,
            'read_at' => null,
        ]);

        // Cross-customer forbidden
        $this->sendWithJar('POST', route('customer.tickets.cancel', $ticket->id, false), $jarB, [], [], $this->jsonServer())
            ->assertNotFound();

        $this->sendWithJar('POST', route('customer.tickets.cancel', $ticket->id, false), $jarA, [], [], $this->jsonServer())
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.status.type', TicketStatus::TYPE_CANCELLED)
            ->assertJsonPath('data.actions.can_cancel', false)
            ->assertJsonPath('data.actions.can_edit', false)
            ->assertJsonPath('data.actions.can_reply', false);

        $ticket->refresh();
        $this->assertNull($ticket->deleted_at);
        $this->assertSame($this->cancelledStatus->id, $ticket->status_id);
        $this->assertNotNull($ticket->cancelled_at);
        $this->assertFalse($ticket->is_read);
        $this->assertSame($this->staffUser->id, $ticket->assigned_to);

        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivity::ACTION_CANCELLED,
            'actor_type' => Customer::class,
            'actor_id' => $this->customerA->id,
            'is_internal' => false,
        ]);

        // Repeated cancel forbidden & no duplicate activity
        $this->sendWithJar('POST', route('customer.tickets.cancel', $ticket->id, false), $jarA, [], [], $this->jsonServer())
            ->assertForbidden();
        $this->assertSame(1, TicketActivity::query()->where('ticket_id', $ticket->id)->where('action', TicketActivity::ACTION_CANCELLED)->count());

        // Internally created open ticket cannot be cancelled
        $staffCreated = $this->makeTicket($this->customerA, $this->projectA, $this->openStatus, [
            'created_by_type' => User::class,
            'created_by_id' => $this->staffUser->id,
        ]);
        $this->sendWithJar('POST', route('customer.tickets.cancel', $staffCreated->id, false), $jarA, [], [], $this->jsonServer())
            ->assertForbidden();

        // Read by internal team cannot be cancelled
        $readTicket = $this->makeTicket($this->customerA, $this->projectA, $this->openStatus, [
            'is_read' => true,
            'read_at' => now()->utc(),
        ]);
        $this->sendWithJar('POST', route('customer.tickets.cancel', $readTicket->id, false), $jarA, [], [], $this->jsonServer())
            ->assertForbidden();

        // Deleted historical staff reply does not restore cancellation eligibility
        $deletedReplyTicket = $this->makeTicket($this->customerA, $this->projectA, $this->openStatus);
        $staffMsg = TicketMessage::create([
            'ticket_id' => $deletedReplyTicket->id,
            'author_type' => User::class,
            'author_id' => $this->staffUser->id,
            'message_type' => TicketMessage::TYPE_STAFF_REPLY,
            'body' => '<p>Staff reply</p>',
            'is_internal' => false,
        ]);
        $staffMsg->delete();
        $this->sendWithJar('POST', route('customer.tickets.cancel', $deletedReplyTicket->id, false), $jarA, [], [], $this->jsonServer())
            ->assertForbidden();

        // In-progress, awaiting_customer, on_hold, resolved, closed cannot be cancelled
        foreach ([$this->inProgressStatus, $this->awaitingCustomerStatus, $this->onHoldStatus, $this->resolvedStatus, $this->closedStatus] as $status) {
            $nonCancelable = $this->makeTicket($this->customerA, $this->projectA, $status);
            $this->sendWithJar('POST', route('customer.tickets.cancel', $nonCancelable->id, false), $jarA, [], [], $this->jsonServer())
                ->assertForbidden();
        }
    }

    public function test_automatic_status_transition_on_customer_reply(): void
    {
        $jarA = $this->signInCustomerWithJar($this->customerA);

        // Deterministic ordering: custom active In Progress status with lower sort_order wins
        $customInProgress = TicketStatus::create([
            'name' => 'J11 Priority Investigation',
            'type' => TicketStatus::TYPE_IN_PROGRESS,
            'color' => '#3B82F6',
            'sort_order' => 0,
            'is_default' => false,
            'is_system' => false,
            'is_active' => true,
        ]);

        $awaitingTicket = $this->makeTicket($this->customerA, $this->projectA, $this->awaitingCustomerStatus);

        $this->sendWithJar(
            'POST',
            route('customer.tickets.reply', $awaitingTicket->id, false),
            $jarA,
            ['body' => '<p>Here is the requested info.</p>'],
            [],
            $this->jsonServer()
        )->assertCreated();

        $awaitingTicket->refresh();
        $this->assertSame($customInProgress->id, $awaitingTicket->status_id);

        $statusActivity = TicketActivity::query()
            ->where('ticket_id', $awaitingTicket->id)
            ->where('action', TicketActivity::ACTION_STATUS_CHANGED)
            ->firstOrFail();
        $this->assertFalse($statusActivity->is_internal);
        $this->assertSame('customer_reply', $statusActivity->meta['trigger'] ?? null);
        $this->assertTrue($statusActivity->meta['automatic'] ?? false);

        // Open, In Progress, and On Hold retain status without status_changed activity
        foreach ([$this->openStatus, $this->inProgressStatus, $this->onHoldStatus] as $status) {
            $t = $this->makeTicket($this->customerA, $this->projectA, $status);
            $this->sendWithJar('POST', route('customer.tickets.reply', $t->id, false), $jarA, ['body' => '<p>Follow up</p>'], [], $this->jsonServer())
                ->assertCreated();
            $this->assertSame($status->id, $t->fresh()->status_id);
            $this->assertSame(0, TicketActivity::query()->where('ticket_id', $t->id)->where('action', TicketActivity::ACTION_STATUS_CHANGED)->count());
        }

        // Direct reply to resolved, closed, cancelled remains prohibited
        foreach ([$this->resolvedStatus, $this->closedStatus, $this->cancelledStatus] as $status) {
            $t = $this->makeTicket($this->customerA, $this->projectA, $status);
            $this->sendWithJar('POST', route('customer.tickets.reply', $t->id, false), $jarA, ['body' => '<p>Blocked</p>'], [], $this->jsonServer())
                ->assertForbidden();
        }

        // Missing active In Progress status rolls back the reply
        TicketStatus::query()->where('type', TicketStatus::TYPE_IN_PROGRESS)->update(['is_active' => false]);
        $awaiting2 = $this->makeTicket($this->customerA, $this->projectA, $this->awaitingCustomerStatus);
        $this->sendWithJar('POST', route('customer.tickets.reply', $awaiting2->id, false), $jarA, ['body' => '<p>Should roll back</p>'], [], $this->jsonServer())
            ->assertUnprocessable();
        $this->assertSame($this->awaitingCustomerStatus->id, $awaiting2->fresh()->status_id);
        $this->assertSame(0, TicketMessage::query()->where('ticket_id', $awaiting2->id)->count());
    }

    public function test_lifecycle_ui_action_visibility_and_read_unread_regression(): void
    {
        $jarA = $this->signInCustomerWithJar($this->customerA);

        $resolvedTicket = $this->makeTicket($this->customerA, $this->projectA, $this->resolvedStatus);
        $this->sendWithJar('GET', route('customer.tickets.show', $resolvedTicket->id, false), $jarA, [], [], $this->jsonServer())
            ->assertOk()
            ->assertJsonPath('data.actions.can_confirm_resolution', true)
            ->assertJsonPath('data.actions.can_reopen', true)
            ->assertJsonPath('data.actions.can_cancel', false)
            ->assertJsonPath('data.actions.can_reply', false);

        $this->sendWithJar('GET', route('customer.tickets.show', $resolvedTicket->id, false), $jarA)
            ->assertOk()
            ->assertSee('data-cp-ticket-confirm-resolution-trigger', false)
            ->assertSee('data-cp-ticket-reopen-trigger', false)
            ->assertDontSee('data-cp-ticket-cancel-trigger', false);

        $openTicket = $this->makeTicket($this->customerA, $this->projectA, $this->openStatus);
        $this->sendWithJar('GET', route('customer.tickets.show', $openTicket->id, false), $jarA)
            ->assertOk()
            ->assertSee('data-cp-ticket-cancel-trigger', false)
            ->assertDontSee('data-cp-ticket-confirm-resolution-trigger', false)
            ->assertDontSee('data-cp-ticket-reopen-trigger', false);

        $closedTicket = $this->makeTicket($this->customerA, $this->projectA, $this->closedStatus);
        $this->sendWithJar('GET', route('customer.tickets.show', $closedTicket->id, false), $jarA)
            ->assertOk()
            ->assertDontSee('data-cp-ticket-confirm-resolution-trigger', false)
            ->assertDontSee('data-cp-ticket-reopen-trigger', false)
            ->assertDontSee('data-cp-ticket-cancel-trigger', false)
            ->assertDontSee('Send Reply');

        // Read/unread regression: confirming resolution must NOT mark unread staff replies as read
        $resolvedWithUnreadStaff = $this->makeTicket($this->customerA, $this->projectA, $this->resolvedStatus);
        $unreadStaffMsg = TicketMessage::create([
            'ticket_id' => $resolvedWithUnreadStaff->id,
            'author_type' => User::class,
            'author_id' => $this->staffUser->id,
            'message_type' => TicketMessage::TYPE_STAFF_REPLY,
            'body' => '<p>Resolved note</p>',
            'is_internal' => false,
            'is_read' => false,
            'read_at' => null,
        ]);

        $this->sendWithJar('POST', route('customer.tickets.confirm_resolution', $resolvedWithUnreadStaff->id, false), $jarA, [], [], $this->jsonServer())
            ->assertOk();

        $this->assertFalse($unreadStaffMsg->fresh()->is_read);
        $this->assertNull($unreadStaffMsg->fresh()->read_at);
    }
}
