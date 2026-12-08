<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketMessage;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\CustomerPortal\CustomerNotificationService;
use App\Services\CustomerPortal\TicketNotificationService as CustomerTicketNotificationService;
use App\Services\TicketService;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CustomerTicketNotificationTest extends TestCase
{
    private static bool $migrated = false;

    /**
     * Tables populated by this test suite; cleaned via DELETE instead of
     * DatabaseTruncation's InnoDB TRUNCATE DDL so DB::afterCommit() runs on
     * real committed transactions in ~2 seconds instead of >4 minutes.
     *
     * @var array<int, string>
     */
    private array $tablesToClean = [
        'activity_log',
        'attachments',
        'customer_notifications',
        'customers',
        'jobs',
        'model_has_permissions',
        'notifications',
        'project_members',
        'projects',
        'sessions',
        'ticket_activities',
        'ticket_messages',
        'tickets',
        'users',
    ];

    private TicketService $ticketService;
    private TicketCategory $category;
    private TicketStatus $openStatus;
    private TicketStatus $inProgressStatus;
    private TicketStatus $onHoldStatus;
    private TicketStatus $resolvedStatus;
    private TicketStatus $closedStatus;
    private TicketStatus $cancelledStatus;
    private ProjectStatus $projectOpenStatus;

    protected function setUp(): void
    {
        parent::setUp();

        if (! self::$migrated) {
            if (! Schema::hasTable('customer_notifications')) {
                Artisan::call('migrate', ['--force' => true]);
            }
            self::$migrated = true;
        }

        $this->cleanTestTables();

        foreach (['ticket.create', 'ticket.view', 'ticket.view_all', 'ticket.edit', 'ticket.reply'] as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketStatusSeeder::class);

        $this->ticketService = app(TicketService::class);
        $this->category = TicketCategory::query()->active()->default()->firstOrFail();
        $this->openStatus = TicketStatus::query()->active()->default()->ofType(TicketStatus::TYPE_OPEN)->firstOrFail();
        $this->inProgressStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_IN_PROGRESS)->firstOrFail();
        $this->onHoldStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_ON_HOLD)->firstOrFail();
        $this->resolvedStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_RESOLVED)->firstOrFail();
        $this->closedStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_CLOSED)->firstOrFail();
        $this->cancelledStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_CANCELLED)->firstOrFail();

        $this->projectOpenStatus = ProjectStatus::firstOrCreate(
            ['name' => 'CTN Open Status'],
            ['code' => '992001', 'color' => '#3B82F6', 'type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true, 'is_completed' => false]
        );
    }

    protected function tearDown(): void
    {
        $this->cleanTestTables();
        parent::tearDown();
    }

    private function cleanTestTables(): void
    {
        if (DB::connection()->getDatabaseName() === 'db_project_management') {
            throw new \RuntimeException('Refusing to clean primary development database.');
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->tablesToClean as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->delete();
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function createStaff(array $permissions = ['ticket.create', 'ticket.view', 'ticket.view_all', 'ticket.edit', 'ticket.reply']): User
    {
        $user = User::factory()->create(['is_active' => true, 'delete_status' => false]);
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function createCustomer(array $overrides = []): Customer
    {
        return Customer::create(array_merge([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'Ticket Notify Customer',
            'email' => 'ctn-' . uniqid() . '@example.com',
            'username' => 'ctn_' . uniqid(),
            'password' => Hash::make('SecretPass123!'),
            'password_set_at' => now(),
            'is_active' => true,
            'login_enabled' => true,
        ], $overrides));
    }

    private function createProject(Customer $customer, User $leader, array $overrides = []): Project
    {
        $project = Project::create(array_merge([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Notify Project ' . uniqid(),
            'customer_id' => $customer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ], $overrides));

        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $leader->id,
            'project_role' => 'team_leader',
            'is_active' => true,
        ]);

        return $project;
    }

    private function createStaffTicket(User $staff, Customer $customer, Project $project): Ticket
    {
        return $this->ticketService->create($staff, [
            'project_id' => $project->id,
            'customer_id' => $customer->id,
            'category_id' => $this->category->id,
            'subject' => 'Confidential internal subject',
            'description' => '<p>Confidential internal description</p>',
            'priority' => Ticket::PRIORITY_HIGH,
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

        if ($method !== 'GET' && ! isset($data['_token']) && isset($jar['_csrf']) && ! array_key_exists('HTTP_X_CSRF_TOKEN', $server)) {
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

    private function sendJsonWithJar(string $method, string $uri, array &$jar, array $data = [], array $server = [])
    {
        $server['HTTP_ACCEPT'] = 'application/json';
        $server['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

        return $this->sendWithJar($method, $uri, $jar, $data, $server);
    }

    public function test_staff_ticket_creation_notifies_eligible_customer_and_customer_creation_does_not(): void
    {
        $staff = $this->createStaff();
        $customer = $this->createCustomer();
        $project = $this->createProject($customer, $staff);

        $ticket = $this->createStaffTicket($staff, $customer, $project);

        $notification = CustomerNotification::query()->forCustomer($customer)->first();
        $this->assertNotNull($notification);
        $this->assertSame(CustomerNotification::TYPE_TICKET_CREATED, $notification->type);
        $this->assertSame('New ticket created', $notification->title);
        $this->assertSame("A new ticket #{$ticket->ticket_number} has been created for you.", $notification->message);
        $this->assertStringNotContainsString('Confidential internal', $notification->message);
        $this->assertSame(Ticket::class, $notification->reference_type);
        $this->assertSame($ticket->id, $notification->reference_id);
        $this->assertSame("/c-portal/tickets/{$ticket->id}", $notification->action_url);
        $this->assertSame("ticket:{$ticket->id}:created", $notification->dedupe_key);

        // Customer creating their own ticket must not generate a customer notification.
        $jar = $this->signInCustomerWithJar($customer);
        $this->sendJsonWithJar('POST', route('customer.tickets.store', [], false), $jar, [
            'project_id' => $project->id,
            'subject' => 'Customer self-created ticket',
            'description' => 'Created by customer',
        ])->assertCreated();

        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());

        // Ticket without a customer produces no notification.
        $ticketWithoutCustomer = new Ticket(['ticket_number' => 'TKT-NOCUST']);
        $this->assertFalse(app(CustomerTicketNotificationService::class)->notifyTicketCreated($ticketWithoutCustomer, $staff));
    }

    public function test_public_staff_reply_and_attachments_notify_once_while_internal_notes_and_customer_replies_do_not(): void
    {
        Storage::fake((string) config('filesystems.default', 'public'));

        $staff = $this->createStaff();
        $customer = $this->createCustomer();
        $project = $this->createProject($customer, $staff);
        $ticket = $this->createStaffTicket($staff, $customer, $project);

        // Clear creation notification for clarity
        CustomerNotification::query()->delete();

        // 1. Internal note -> NO notification
        $this->ticketService->replyToTicket($staff, $ticket->id, [
            'message_type' => TicketMessage::TYPE_INTERNAL_NOTE,
            'body' => '<p>Top secret staff note</p>',
        ]);
        $this->assertSame(0, CustomerNotification::query()->forCustomer($customer)->count());

        // 2. Public reply with multiple attachments -> ONE notification, no private content or attachment URLs
        $reply1 = $this->ticketService->replyToTicket(
            $staff,
            $ticket->id,
            [
                'message_type' => TicketMessage::TYPE_STAFF_REPLY,
                'body' => '<p>Private reply body content that must not appear in notification</p>',
            ],
            [
                UploadedFile::fake()->create('report.pdf', 50, 'application/pdf'),
                UploadedFile::fake()->image('screenshot.png'),
            ]
        );

        $notifications = CustomerNotification::query()->forCustomer($customer)->get();
        $this->assertCount(1, $notifications);
        $this->assertSame(CustomerNotification::TYPE_TICKET_REPLY, $notifications[0]->type);
        $this->assertSame("ticket:{$ticket->id}:reply:{$reply1['message_id']}", $notifications[0]->dedupe_key);
        $this->assertStringNotContainsString('Private reply body', $notifications[0]->message);
        $this->assertStringNotContainsString('report.pdf', $notifications[0]->message);
        $this->assertArrayNotHasKey('attachment_url', $notifications[0]->data ?? []);

        // 3. Second public reply -> second notification
        $reply2 = $this->ticketService->replyToTicket($staff, $ticket->id, [
            'message_type' => TicketMessage::TYPE_STAFF_REPLY,
            'body' => '<p>Follow-up reply</p>',
        ]);
        $this->assertSame(2, CustomerNotification::query()->forCustomer($customer)->count());
        $this->assertNotSame($reply1['message_id'], $reply2['message_id']);

        // 4. Customer reply -> NO notification
        $jar = $this->signInCustomerWithJar($customer);
        $this->sendJsonWithJar('POST', route('customer.tickets.reply', $ticket, false), $jar, [
            'body' => '<p>Customer replying</p>',
        ])->assertCreated();

        $this->assertSame(2, CustomerNotification::query()->forCustomer($customer)->count());
    }

    public function test_status_changes_completion_cancellation_and_repeated_transitions(): void
    {
        $staff = $this->createStaff();
        $customer = $this->createCustomer();
        $project = $this->createProject($customer, $staff);
        $ticket = $this->createStaffTicket($staff, $customer, $project);
        CustomerNotification::query()->delete();

        // 1. Open -> In Progress
        $this->ticketService->updateTicketStatus($staff, $ticket->id, $this->inProgressStatus->id);
        $n1 = CustomerNotification::query()->forCustomer($customer)->latest('id')->firstOrFail();
        $this->assertSame(CustomerNotification::TYPE_TICKET_STATUS_CHANGED, $n1->type);
        $this->assertSame('Ticket status updated', $n1->title);

        // 2. Submitting same status -> NO notification
        $this->ticketService->updateTicketStatus($staff, $ticket->id, $this->inProgressStatus->id);
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());

        // 3. Legitimate repeated transition: In Progress -> On Hold -> In Progress
        $this->ticketService->updateTicketStatus($staff, $ticket->id, $this->onHoldStatus->id);
        $this->ticketService->updateTicketStatus($staff, $ticket->id, $this->inProgressStatus->id);
        $this->assertSame(3, CustomerNotification::query()->forCustomer($customer)->count());

        // 4. Invalid transition (In Progress -> Closed directly) -> ValidationException, NO notification
        try {
            $this->ticketService->updateTicketStatus($staff, $ticket->id, $this->closedStatus->id);
            $this->fail('Expected ValidationException for invalid status transition.');
        } catch (ValidationException) {
            $this->assertSame(3, CustomerNotification::query()->forCustomer($customer)->count());
        }

        // 5. In Progress -> Resolved (completion)
        $this->ticketService->updateTicketStatus($staff, $ticket->id, $this->resolvedStatus->id);
        $completedNotif = CustomerNotification::query()->forCustomer($customer)->latest('id')->firstOrFail();
        $this->assertSame(CustomerNotification::TYPE_TICKET_STATUS_CHANGED, $completedNotif->type);
        $this->assertSame('Ticket completed', $completedNotif->title);

        // 6. Customer confirms resolution (Resolved -> Closed) -> NO customer notification
        $jar = $this->signInCustomerWithJar($customer);
        $this->sendJsonWithJar('POST', route('customer.tickets.confirm_resolution', $ticket, false), $jar)
            ->assertOk();
        $this->assertSame(4, CustomerNotification::query()->forCustomer($customer)->count());

        // 7. Staff cancels a second ticket -> Ticket cancelled
        $ticket2 = $this->createStaffTicket($staff, $customer, $project);
        CustomerNotification::query()->where('reference_id', $ticket2->id)->delete();

        $this->ticketService->updateTicketStatus($staff, $ticket2->id, $this->cancelledStatus->id, 'Duplicate request');
        $cancelNotif = CustomerNotification::query()->where('reference_id', $ticket2->id)->firstOrFail();
        $this->assertSame(CustomerNotification::TYPE_TICKET_STATUS_CHANGED, $cancelNotif->type);
        $this->assertSame('Ticket cancelled', $cancelNotif->title);
    }

    public function test_staff_reopen_generates_only_reopened_notification_and_supports_multiple_reopenings(): void
    {
        $staff = $this->createStaff();
        $customer = $this->createCustomer();
        $project = $this->createProject($customer, $staff);
        $ticket = $this->createStaffTicket($staff, $customer, $project);

        // Resolve ticket
        $this->ticketService->updateTicketStatus($staff, $ticket->id, $this->resolvedStatus->id);
        CustomerNotification::query()->delete();

        // First reopen by staff -> ONLY 1 notification (ticket.reopened)
        $this->ticketService->updateTicketStatus($staff, $ticket->id, $this->openStatus->id, 'Needs another look');
        $reopen1 = CustomerNotification::query()->forCustomer($customer)->get();
        $this->assertCount(1, $reopen1);
        $this->assertSame(CustomerNotification::TYPE_TICKET_REOPENED, $reopen1[0]->type);
        $this->assertSame('Ticket reopened', $reopen1[0]->title);
        $this->assertSame("Your ticket #{$ticket->ticket_number} has been reopened.", $reopen1[0]->message);

        // Resolve again, then reopen a second time -> second ticket.reopened notification
        $this->ticketService->updateTicketStatus($staff, $ticket->id, $this->resolvedStatus->id);
        $this->ticketService->updateTicketStatus($staff, $ticket->id, $this->openStatus->id, 'Reopened second time');

        $reopenCount = CustomerNotification::query()
            ->forCustomer($customer)
            ->where('type', CustomerNotification::TYPE_TICKET_REOPENED)
            ->count();
        $this->assertSame(2, $reopenCount);

        // Customer reopening their own resolved ticket -> NO customer notification
        $this->ticketService->updateTicketStatus($staff, $ticket->id, $this->resolvedStatus->id);
        $beforeCustomerReopen = CustomerNotification::query()->forCustomer($customer)->count();

        $jar = $this->signInCustomerWithJar($customer);
        $this->sendJsonWithJar('POST', route('customer.tickets.reopen', $ticket, false), $jar, [
            'reason' => 'Still experiencing issue',
        ])->assertOk();

        $this->assertSame($beforeCustomerReopen, CustomerNotification::query()->forCustomer($customer)->count());
    }

    public function test_excluded_activities_and_ineligible_customers_produce_no_notifications(): void
    {
        $staff = $this->createStaff();
        $customer = $this->createCustomer();
        $project = $this->createProject($customer, $staff);
        $ticket = $this->createStaffTicket($staff, $customer, $project);
        CustomerNotification::query()->delete();

        // Excluded: assignment and metadata updates without status change
        $this->ticketService->assignTicket($staff, $ticket->id, $staff->id);
        $this->ticketService->updateMetadata($ticket, $staff, [
            'priority' => Ticket::PRIORITY_URGENT,
            'category_id' => $this->category->id,
        ]);
        $this->assertSame(0, CustomerNotification::query()->forCustomer($customer)->count());

        // Ineligible customers: login_disabled, no password, inactive, soft-deleted
        foreach ([
            $this->createCustomer(['login_enabled' => false]),
            $this->createCustomer(['password' => null]),
        ] as $ineligible) {
            $proj = $this->createProject($ineligible, $staff);
            $this->createStaffTicket($staff, $ineligible, $proj);
            $this->assertSame(0, CustomerNotification::query()->forCustomer($ineligible)->count());
        }

        // Inactive customer
        $inactiveCustomer = $this->createCustomer();
        $projInactive = $this->createProject($inactiveCustomer, $staff);
        $tInactive = $this->createStaffTicket($staff, $inactiveCustomer, $projInactive);
        CustomerNotification::query()->forCustomer($inactiveCustomer)->delete();
        $inactiveCustomer->update(['is_active' => false]);
        app(CustomerTicketNotificationService::class)->notifyTicketCreated($tInactive->fresh(), $staff);
        $this->assertSame(0, CustomerNotification::query()->forCustomer($inactiveCustomer)->count());

        $deletedCustomer = $this->createCustomer();
        $projDeleted = $this->createProject($deletedCustomer, $staff);
        $deletedCustomer->delete();
        $tDeleted = Ticket::forceCreate([
            'ticket_number' => 'TKT-DEL-' . random_int(100, 999),
            'project_id' => $projDeleted->id,
            'customer_id' => $deletedCustomer->id,
            'category_id' => $this->category->id,
            'status_id' => $this->openStatus->id,
            'priority' => Ticket::PRIORITY_MEDIUM,
            'subject' => 'Deleted customer ticket',
            'description' => 'Desc',
            'created_by_type' => User::class,
            'created_by_id' => $staff->id,
        ]);
        app(CustomerTicketNotificationService::class)->notifyTicketCreated($tDeleted, $staff);
        $this->assertSame(0, CustomerNotification::query()->forCustomer($deletedCustomer)->count());
    }

    public function test_rolled_back_transaction_and_notification_failure_isolation(): void
    {
        $staff = $this->createStaff();
        $customer = $this->createCustomer();
        $project = $this->createProject($customer, $staff);

        // 1. Rolled-back outer transaction must NOT dispatch DB::afterCommit notification
        try {
            DB::transaction(function () use ($staff, $customer, $project): void {
                $this->createStaffTicket($staff, $customer, $project);
                throw new \RuntimeException('Simulated rollback');
            });
        } catch (\RuntimeException) {
            // expected
        }
        $this->assertSame(0, CustomerNotification::query()->forCustomer($customer)->count());

        // 2. Notification dispatch failure must be logged and must NOT fail ticket creation
        Log::spy();
        $failingCustomerNotificationService = \Mockery::mock(CustomerNotificationService::class);
        $failingCustomerNotificationService->shouldReceive('isCustomerEligible')->andReturn(true);
        $failingCustomerNotificationService->shouldReceive('isReferenceAccessible')->andReturn(true);
        $failingCustomerNotificationService->shouldReceive('createForCustomer')
            ->once()
            ->andThrow(new \RuntimeException('Simulated notification store outage'));
        $this->app->instance(CustomerNotificationService::class, $failingCustomerNotificationService);
        // Rebind TicketService so it picks up the failing CustomerTicketNotificationService
        $this->app->forgetInstance(CustomerTicketNotificationService::class);
        $this->app->forgetInstance(TicketService::class);

        $ticket = app(TicketService::class)->create($staff, [
            'project_id' => $project->id,
            'customer_id' => $customer->id,
            'category_id' => $this->category->id,
            'subject' => 'Resilient ticket',
            'description' => 'Must succeed even if notification fails',
            'priority' => Ticket::PRIORITY_MEDIUM,
        ]);

        $this->assertDatabaseHas('tickets', ['id' => $ticket->id]);
        Log::shouldHaveReceived('error')->once();
    }

    public function test_container_resolution_failure_in_after_commit_is_isolated_and_logged_safely(): void
    {
        $staff = $this->createStaff();
        $customer = $this->createCustomer();
        $project = $this->createProject($customer, $staff);

        Log::spy();

        $this->app->bind(CustomerTicketNotificationService::class, function (): CustomerTicketNotificationService {
            throw new \RuntimeException('Sensitive connection string leak');
        });

        try {
            $ticket = app(TicketService::class)->create($staff, [
                'project_id' => $project->id,
                'customer_id' => $customer->id,
                'category_id' => $this->category->id,
                'subject' => 'Container resilient ticket',
                'description' => 'Must commit even if container resolution fails',
                'priority' => Ticket::PRIORITY_MEDIUM,
            ]);
        } finally {
            $this->app->offsetUnset(CustomerTicketNotificationService::class);
        }

        $this->assertDatabaseHas('tickets', ['id' => $ticket->id]);
        $this->assertSame(0, CustomerNotification::query()->forCustomer($customer)->count());

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(function (string $message, array $context) use ($ticket): bool {
                return ($context['ticket_id'] ?? null) === $ticket->id
                    && ($context['type'] ?? null) === CustomerNotification::TYPE_TICKET_CREATED
                    && ($context['exception_class'] ?? null) === \RuntimeException::class
                    && ! array_key_exists('exception', $context);
            });
    }

    public function test_end_to_end_ticket_notification_feed_listing_read_and_inaccessible_hiding(): void
    {
        $staff = $this->createStaff();
        $customerA = $this->createCustomer();
        $customerB = $this->createCustomer();
        $projectA = $this->createProject($customerA, $staff);

        $ticket = $this->createStaffTicket($staff, $customerA, $projectA);
        $this->ticketService->replyToTicket($staff, $ticket->id, [
            'message_type' => TicketMessage::TYPE_STAFF_REPLY,
            'body' => '<p>We are investigating your ticket.</p>',
        ]);

        $this->assertSame(2, CustomerNotification::query()->forCustomer($customerA)->count());

        $jarA = $this->signInCustomerWithJar($customerA);
        $jarB = $this->signInCustomerWithJar($customerB);

        // Appears in feed & increases unread count
        $feedA = $this->sendJsonWithJar('GET', route('customer.notifications.feed', [], false), $jarA)
            ->assertOk()
            ->assertJsonPath('data.unread_count', 2);
        $this->assertCount(2, $feedA->json('data.items'));
        $this->assertSame("/c-portal/tickets/{$ticket->id}", $feedA->json('data.items.0.action_url'));

        // Appears in listing page
        $this->sendWithJar('GET', route('customer.notifications.index', [], false), $jarA)
            ->assertOk()
            ->assertSee($ticket->ticket_number);

        $notifId = $feedA->json('data.items.0.id');

        // Customer B cannot access or mark Customer A's notification
        $this->sendJsonWithJar('GET', route('customer.notifications.feed', [], false), $jarB)
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);
        $this->sendJsonWithJar('PATCH', route('customer.notifications.mark_read', $notifId, false), $jarB)
            ->assertNotFound();

        // Customer A marks it as read
        $this->sendJsonWithJar('PATCH', route('customer.notifications.mark_read', $notifId, false), $jarA)
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonPath('data.action_url', "/c-portal/tickets/{$ticket->id}");

        // Becomes hidden when the underlying ticket is soft-deleted
        $ticket->delete();

        $this->sendJsonWithJar('GET', route('customer.notifications.feed', [], false), $jarA)
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0)
            ->assertJsonCount(0, 'data.items');
    }

    public function test_ticket_notifications_are_queued_and_processed_via_database_queue_end_to_end(): void
    {
        config(['queue.default' => 'database']);

        try {
            $staff = $this->createStaff();
            $customer = $this->createCustomer();
            $project = $this->createProject($customer, $staff);

            $ticket = $this->createStaffTicket($staff, $customer, $project);

            // Pending jobs exist (1 database + 1 mail); no customer notification created synchronously
            $this->assertSame(2, DB::table('jobs')->where('queue', 'default')->count());
            $this->assertSame(0, CustomerNotification::query()->forCustomer($customer)->count());

            Artisan::call('queue:work', [
                '--stop-when-empty' => true,
            ]);

            $this->assertSame(0, DB::table('jobs')->count());
            $this->assertSame(0, DB::table('failed_jobs')->count());
            $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());

            $jar = $this->signInCustomerWithJar($customer);
            $this->sendJsonWithJar('GET', route('customer.notifications.feed', [], false), $jar)
                ->assertOk()
                ->assertJsonPath('data.unread_count', 1)
                ->assertJsonPath('data.items.0.action_url', "/c-portal/tickets/{$ticket->id}");
        } finally {
            config(['queue.default' => 'sync']);
        }
    }
}
