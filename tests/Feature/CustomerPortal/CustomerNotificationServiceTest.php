<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\CustomerPortal\CustomerNotificationService;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class CustomerNotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    private CustomerNotificationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(CustomerNotificationService::class);
    }

    private function createCustomer(array $overrides = []): Customer
    {
        return Customer::create(array_merge([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'Service Customer',
            'email' => 'svc-' . uniqid() . '@example.com',
            'username' => 'svc_' . uniqid(),
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'login_enabled' => true,
        ], $overrides));
    }

    private function createProjectForCustomer(Customer $customer, array $overrides = []): Project
    {
        return Project::factory()->create(array_merge([
            'customer_id' => $customer->id,
            'is_public' => true,
            'is_active' => true,
            'is_system' => false,
        ], $overrides));
    }

    private function createTicketForCustomer(Customer $customer, Project $project): Ticket
    {
        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketStatusSeeder::class);
        $staff = User::factory()->create();

        return Ticket::forceCreate([
            'ticket_number' => 'TKT-' . random_int(10000, 99999),
            'project_id' => $project->id,
            'customer_id' => $customer->id,
            'category_id' => TicketCategory::query()->firstOrFail()->id,
            'status_id' => TicketStatus::query()->firstOrFail()->id,
            'priority' => Ticket::PRIORITY_MEDIUM,
            'subject' => 'Test Ticket',
            'description' => 'Test ticket description',
            'created_by_type' => User::class,
            'created_by_id' => $staff->id,
        ]);
    }

    public function test_creation_for_eligible_customer_with_metadata_and_without_reference(): void
    {
        $customer = $this->createCustomer();

        $notification = $this->service->createForCustomer(
            customer: $customer,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Portal Welcome',
            message: 'Your portal notifications are active.',
            reference: null,
            data: ['source' => 'portal'],
            actionUrl: route('customer.dashboard', [], false),
        );

        $this->assertNotNull($notification);
        $this->assertNull($notification->read_at);
        $this->assertNull($notification->reference_type);
        $this->assertNull($notification->reference_id);
        $this->assertSame(['source' => 'portal'], $notification->data);
        $this->assertSame('/c-portal/dashboard', $notification->action_url);
    }

    public function test_creation_rejected_for_ineligible_customers(): void
    {
        $inactive = $this->createCustomer(['is_active' => false]);
        $loginDisabled = $this->createCustomer(['login_enabled' => false]);
        $noPassword = $this->createCustomer(['password' => null]);
        $softDeleted = $this->createCustomer();
        $softDeleted->delete();

        foreach ([$inactive, $loginDisabled, $noPassword, $softDeleted] as $ineligible) {
            $result = $this->service->createForCustomer(
                customer: $ineligible,
                type: CustomerNotification::TYPE_TICKET_CREATED,
                title: 'Should Skip',
                message: 'Ineligible customer.',
            );

            $this->assertNull($result);
        }

        $this->assertSame(0, CustomerNotification::count());
    }

    public function test_creation_for_accessible_and_inaccessible_references(): void
    {
        $customerA = $this->createCustomer();
        $customerB = $this->createCustomer();

        $publicProjectA = $this->createProjectForCustomer($customerA);
        $privateProjectA = $this->createProjectForCustomer($customerA, ['is_public' => false]);
        $inactiveProjectA = $this->createProjectForCustomer($customerA, ['is_active' => false]);
        $systemProjectA = $this->createProjectForCustomer($customerA, ['is_system' => true]);
        $projectB = $this->createProjectForCustomer($customerB);

        $ticketA = $this->createTicketForCustomer($customerA, $publicProjectA);
        $ticketB = $this->createTicketForCustomer($customerB, $projectB);

        $createdProjectNotif = $this->service->createForCustomer(
            customer: $customerA,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Project Published',
            message: 'Visible project.',
            reference: $publicProjectA,
            actionUrl: route('customer.projects.show', $publicProjectA, false),
        );
        $this->assertNotNull($createdProjectNotif);

        $createdTicketNotif = $this->service->createForCustomer(
            customer: $customerA,
            type: CustomerNotification::TYPE_TICKET_CREATED,
            title: 'Ticket Created',
            message: 'Visible ticket.',
            reference: $ticketA,
            actionUrl: route('customer.tickets.show', $ticketA, false),
        );
        $this->assertNotNull($createdTicketNotif);

        foreach ([$privateProjectA, $inactiveProjectA, $systemProjectA, $projectB] as $inaccessibleProject) {
            $this->assertNull($this->service->createForCustomer(
                customer: $customerA,
                type: CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
                title: 'Blocked',
                message: 'Inaccessible project reference.',
                reference: $inaccessibleProject,
            ));
        }

        $this->assertNull($this->service->createForCustomer(
            customer: $customerA,
            type: CustomerNotification::TYPE_TICKET_STATUS_CHANGED,
            title: 'Blocked',
            message: 'Inaccessible ticket reference.',
            reference: $ticketB,
        ));

        $this->assertSame(2, CustomerNotification::query()->forCustomer($customerA)->count());
    }

    public function test_unsupported_reference_type_throws_exception(): void
    {
        $customer = $this->createCustomer();
        $user = User::factory()->create();

        $this->expectException(InvalidArgumentException::class);

        $this->service->createForCustomer(
            customer: $customer,
            type: CustomerNotification::TYPE_TICKET_CREATED,
            title: 'Invalid Ref',
            message: 'Unsupported reference.',
            reference: $user,
        );
    }

    public function test_retrieval_ordering_filtering_pagination_and_configurable_limits(): void
    {
        config(['customer_portal.notifications.dropdown_limit' => 2]);
        config(['customer_portal.notifications.pagination_limit' => 3]);

        $customer = $this->createCustomer();

        for ($i = 1; $i <= 5; $i++) {
            $notif = CustomerNotification::create([
                'customer_id' => $customer->id,
                'type' => CustomerNotification::TYPE_TICKET_REPLY,
                'title' => "Item {$i}",
                'message' => "Message {$i}",
                'read_at' => $i <= 2 ? now() : null,
            ]);
            CustomerNotification::query()->whereKey($notif->id)->update([
                'created_at' => now()->subMinutes(10 - $i),
            ]);
        }

        $latest = $this->service->getLatestNotifications($customer);
        $this->assertCount(2, $latest);
        $this->assertSame('Item 5', $latest[0]->title);
        $this->assertSame('Item 4', $latest[1]->title);

        $this->assertCount(2, $this->service->getLatestNotifications($customer, 10, 'read'));
        $this->assertCount(3, $this->service->getLatestNotifications($customer, 10, 'unread'));
        $this->assertSame(3, $this->service->getUnreadCount($customer));

        $paginated = $this->service->getPaginatedNotifications($customer, 'all');
        $this->assertSame(3, $paginated->perPage());
        $this->assertSame(5, $paginated->total());
        $this->assertSame('Item 5', $paginated->items()[0]->title);
    }

    public function test_mark_as_read_preserves_original_timestamp_and_mark_all_as_read(): void
    {
        $this->travelTo(now()->startOfSecond());

        $customerA = $this->createCustomer();
        $customerB = $this->createCustomer();

        $n1 = $this->service->createForCustomer($customerA, CustomerNotification::TYPE_TICKET_CREATED, 'N1', 'M1');
        $n2 = $this->service->createForCustomer($customerA, CustomerNotification::TYPE_TICKET_REPLY, 'N2', 'M2');
        $nB = $this->service->createForCustomer($customerB, CustomerNotification::TYPE_TICKET_CREATED, 'NB', 'MB');

        $marked = $this->service->markAsRead($customerA, $n1);
        $firstReadAt = $marked->read_at;
        $this->assertNotNull($firstReadAt);

        // Cross-customer markAsRead must fail safely.
        $this->assertNull($this->service->markAsRead($customerA, $nB));
        $this->assertNull($nB->fresh()->read_at);

        // Repeated markAsRead must preserve the original read_at timestamp.
        $this->travel(5)->minutes();
        $reMarked = $this->service->markAsRead($customerA, $n1);
        $this->assertTrue($reMarked->read_at->equalTo($firstReadAt));

        // Mark all as read affects only customerA's remaining unread notifications.
        $affected = $this->service->markAllAsRead($customerA);
        $this->assertSame(1, $affected);
        $this->assertSame(0, $this->service->getUnreadCount($customerA));
        $this->assertTrue($n1->fresh()->read_at->equalTo($firstReadAt));
        $this->assertNotNull($n2->fresh()->read_at);
        $this->assertSame(1, $this->service->getUnreadCount($customerB));
    }

    public function test_duplicate_prevention_preserves_existing_read_state(): void
    {
        $customer = $this->createCustomer();

        $first = $this->service->createForCustomer(
            customer: $customer,
            type: CustomerNotification::TYPE_TICKET_CREATED,
            title: 'Ticket Created',
            message: 'First message',
            dedupeKey: 'ticket:125:created',
        );

        $this->service->markAsRead($customer, $first);
        $readAt = $first->fresh()->read_at;

        $duplicate = $this->service->createForCustomer(
            customer: $customer,
            type: CustomerNotification::TYPE_TICKET_CREATED,
            title: 'Ticket Created Again',
            message: 'Duplicate message',
            dedupeKey: 'ticket:125:created',
        );

        $this->assertSame($first->id, $duplicate->id);
        $this->assertTrue($duplicate->read_at->equalTo($readAt));
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());
    }

    public function test_previously_accessible_reference_becoming_inaccessible_is_hidden_from_retrieval_and_counts(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProjectForCustomer($customer);

        $notification = $this->service->createForCustomer(
            customer: $customer,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Project Published',
            message: 'Project is visible.',
            reference: $project,
        );

        $this->assertSame(1, $this->service->getUnreadCount($customer));
        $this->assertNotNull($this->service->getNotification($customer, $notification->id));

        // Project becomes non-public.
        $project->update(['is_public' => false]);

        $this->assertSame(0, $this->service->getUnreadCount($customer));
        $this->assertCount(0, $this->service->getLatestNotifications($customer));
        $this->assertNull($this->service->getNotification($customer, $notification->id));
    }

    public function test_safe_action_url_validation_rejects_external_internal_pms_and_mismatched_urls(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProjectForCustomer($customer);
        $otherProject = $this->createProjectForCustomer($customer);

        $this->assertNull($this->service->validateActionUrl(null));
        $this->assertSame('/c-portal/dashboard', $this->service->validateActionUrl('/c-portal/dashboard'));
        $this->assertSame(
            "/c-portal/projects/{$project->id}",
            $this->service->validateActionUrl(route('customer.projects.show', $project), $project)
        );

        foreach ([
            'https://evil.example.com/c-portal/dashboard',
            '//evil.example.com/c-portal/dashboard',
            '/dashboard',
            '/notifications',
            '/c-portal/non-existent-page',
        ] as $invalidUrl) {
            try {
                $this->service->validateActionUrl($invalidUrl);
                $this->fail("Expected InvalidArgumentException for URL: {$invalidUrl}");
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $this->service->validateActionUrl(route('customer.projects.show', $otherProject, false), $project);
    }

    public function test_stale_in_memory_customer_model_is_rejected_when_db_state_becomes_ineligible(): void
    {
        $scenarios = [
            'inactive' => ['is_active' => false],
            'login_disabled' => ['login_enabled' => false],
            'password_removed' => ['password' => null],
            'soft_deleted' => ['deleted_at' => now()],
        ];

        foreach ($scenarios as $label => $dbUpdate) {
            $staleCustomer = $this->createCustomer();

            // Mutate DB directly without refreshing $staleCustomer.
            Customer::query()->whereKey($staleCustomer->id)->update($dbUpdate);

            $result = $this->service->createForCustomer(
                customer: $staleCustomer,
                type: CustomerNotification::TYPE_TICKET_CREATED,
                title: "Stale {$label}",
                message: 'Should be rejected using fresh DB state.',
            );

            $this->assertNull($result, "Expected null for stale customer scenario: {$label}");
        }

        $this->assertSame(0, CustomerNotification::count());
    }

    public function test_notification_type_must_match_permitted_reference_type(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProjectForCustomer($customer);
        $ticket = $this->createTicketForCustomer($customer, $project);

        // Valid combinations
        $this->assertNotNull($this->service->createForCustomer(
            $customer,
            CustomerNotification::TYPE_TICKET_CREATED,
            'Ticket Created',
            'Valid ticket ref.',
            $ticket
        ));
        $this->assertNotNull($this->service->createForCustomer(
            $customer,
            CustomerNotification::TYPE_PROJECT_PUBLISHED,
            'Project Published',
            'Valid project ref.',
            $project
        ));

        // Invalid: ticket.* type with Project reference
        foreach ([
            CustomerNotification::TYPE_TICKET_CREATED,
            CustomerNotification::TYPE_TICKET_REPLY,
            CustomerNotification::TYPE_TICKET_STATUS_CHANGED,
            CustomerNotification::TYPE_TICKET_REOPENED,
        ] as $ticketType) {
            try {
                $this->service->createForCustomer($customer, $ticketType, 'Mismatch', 'Invalid ref.', $project);
                $this->fail("Expected InvalidArgumentException for {$ticketType} with Project reference.");
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }

        // Invalid: project.* type with Ticket reference
        foreach ([
            CustomerNotification::TYPE_PROJECT_PUBLISHED,
            CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
        ] as $projectType) {
            try {
                $this->service->createForCustomer($customer, $projectType, 'Mismatch', 'Invalid ref.', $ticket);
                $this->fail("Expected InvalidArgumentException for {$projectType} with Ticket reference.");
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_unrelated_database_constraint_exceptions_are_not_suppressed(): void
    {
        $method = new \ReflectionMethod($this->service, 'isDuplicateConstraintViolation');
        $method->setAccessible(true);

        $makeQueryException = function (string $sqlState, int $driverCode, string $message): QueryException {
            $pdoException = new \PDOException($message);
            $pdoException->errorInfo = [$sqlState, $driverCode, $message];

            return new QueryException('mysql', 'insert into customer_notifications ...', [], $pdoException);
        };

        // MySQL FK violation (23000 / 1452) and NOT NULL (23000 / 1048) must NOT be treated as duplicate.
        $this->assertFalse($method->invoke($this->service, $makeQueryException('23000', 1452, 'Cannot add or update a child row: a foreign key constraint fails')));
        $this->assertFalse($method->invoke($this->service, $makeQueryException('23000', 1048, "Column 'title' cannot be null")));

        // SQLite code 19 without UNIQUE constraint failed must NOT be treated as duplicate.
        $this->assertFalse($method->invoke($this->service, $makeQueryException('23000', 19, 'FOREIGN KEY constraint failed')));

        // Actual MySQL duplicate (1062), PostgreSQL (23505), and SQLite UNIQUE (19) ARE duplicates.
        $this->assertTrue($method->invoke($this->service, $makeQueryException('23000', 1062, "Duplicate entry '1-k' for key 'uniq_cn_customer_dedupe'")));
        $this->assertTrue($method->invoke($this->service, $makeQueryException('23505', 7, 'duplicate key value violates unique constraint')));
        $this->assertTrue($method->invoke($this->service, $makeQueryException('23000', 19, 'UNIQUE constraint failed: customer_notifications.customer_id')));

        // End-to-end: inserting with a non-existent customer_id bypasses eligibility if forced,
        // and FK violation during CustomerNotification::create must propagate rather than be suppressed.
        $customer = $this->createCustomer();
        $staleCustomer = clone $customer;
        CustomerNotification::creating(function (CustomerNotification $model): void {
            // Force a FK violation by pointing customer_id to a non-existent customer right before INSERT.
            $model->customer_id = 99999999;
        });

        $this->expectException(QueryException::class);
        try {
            $this->service->createForCustomer(
                $staleCustomer,
                CustomerNotification::TYPE_TICKET_CREATED,
                'FK Error',
                'Must propagate FK QueryException.',
                null,
                null,
                null,
                'dedupe-fk-test'
            );
        } finally {
            CustomerNotification::flushEventListeners();
        }
    }
}
