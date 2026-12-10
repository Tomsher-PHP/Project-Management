<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketStatus;
use App\Models\User;
use App\Notifications\Channels\CustomerDatabaseChannel;
use App\Notifications\Channels\DatabaseChannel as InternalDatabaseChannel;
use App\Notifications\CustomerPortal\CustomerPortalNotification;
use App\Services\CustomerPortal\CustomerNotificationService;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class CustomerNotificationQueueTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'queue.default' => 'database',
            'customer_portal.notifications.queue_connection' => null,
            'customer_portal.notifications.queue' => 'default',
            'customer_portal.notifications.tries' => 3,
            'customer_portal.notifications.backoff' => [10, 30, 60],
            'customer_portal.notifications.timeout' => 30,
            'customer_portal.notifications.email.enabled' => false,
        ]);
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('customer_notifications')) {
            DB::table('customer_notifications')->delete();
        }
        if (Schema::hasTable('jobs')) {
            DB::table('jobs')->delete();
        }
        if (Schema::hasTable('failed_jobs')) {
            DB::table('failed_jobs')->delete();
        }

        parent::tearDown();
    }

    private function createCustomer(array $overrides = []): Customer
    {
        return Customer::create(array_merge([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'Queue Test Customer',
            'email' => 'queue-' . uniqid() . '@example.com',
            'username' => 'queue_' . uniqid(),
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
            'subject' => 'Queued Test Ticket',
            'description' => 'Queued test ticket description',
            'created_by_type' => User::class,
            'created_by_id' => $staff->id,
        ]);
    }

    public function test_notification_class_implements_should_queue_and_approved_configuration(): void
    {
        $customer = $this->createCustomer();
        $notification = new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Project published',
            message: 'Your project is now available.',
            referenceType: Project::class,
            referenceId: 42,
            actionUrl: '/c-portal/projects/42',
            data: ['project_id' => 42],
            dedupeKey: 'project:42:published:created',
        );

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertSame([CustomerDatabaseChannel::class], $notification->via($customer));
        $this->assertNotContains('database', $notification->via($customer));
        $this->assertNotContains('mail', $notification->via($customer));
        $this->assertNotContains('broadcast', $notification->via($customer));
        $this->assertNotContains(InternalDatabaseChannel::class, $notification->via($customer));

        $this->assertSame(3, $notification->tries);
        $this->assertSame([10, 30, 60], $notification->backoff);
        $this->assertSame(30, $notification->timeout);
        $this->assertSame('default', $notification->queue);
        $this->assertTrue($notification->afterCommit);

        $unserialized = unserialize(serialize($notification));
        $this->assertInstanceOf(CustomerPortalNotification::class, $unserialized);
        $this->assertSame((int) $customer->id, $unserialized->customerId());
        $this->assertSame('project:42:published:created', $unserialized->dedupeKey());
        $this->assertSame(Project::class, $unserialized->referenceType());
        $this->assertSame(42, $unserialized->referenceId());
        $this->assertSame('/c-portal/projects/42', $unserialized->actionUrl());
        $this->assertSame(['project_id' => 42], $unserialized->data());
    }

    public function test_queued_project_notification_is_processed_and_stored_only_in_customer_notifications(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProjectForCustomer($customer);

        $customer->notify(new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'New project available',
            message: "Your project {$project->name} is now available in the Customer Portal.",
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            data: ['project_id' => (int) $project->id],
            dedupeKey: "project:{$project->id}:published:created",
        ));

        $this->assertSame(1, DB::table('jobs')->where('queue', 'default')->count());
        $this->assertSame(0, CustomerNotification::query()->count());

        Artisan::call('queue:work', [
            '--stop-when-empty' => true,
            '--tries' => 3,
        ]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());

        $stored = CustomerNotification::query()->forCustomer($customer)->firstOrFail();
        $this->assertSame(CustomerNotification::TYPE_PROJECT_PUBLISHED, $stored->type);
        $this->assertSame(Project::class, $stored->reference_type);
        $this->assertSame((int) $project->id, (int) $stored->reference_id);
        $this->assertSame("project:{$project->id}:published:created", $stored->dedupe_key);

        if (Schema::hasTable('notifications')) {
            $this->assertSame(0, DB::table('notifications')->count());
        }
    }

    public function test_queued_ticket_notification_is_processed_via_database_queue(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProjectForCustomer($customer);
        $ticket = $this->createTicketForCustomer($customer, $project);

        $customer->notify(new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_TICKET_CREATED,
            title: 'New ticket created',
            message: "A new ticket #{$ticket->ticket_number} has been created for you.",
            referenceType: Ticket::class,
            referenceId: (int) $ticket->id,
            actionUrl: route('customer.tickets.show', $ticket, false),
            data: ['ticket_id' => (int) $ticket->id],
            dedupeKey: "ticket:{$ticket->id}:created",
        ));

        $this->assertSame(1, DB::table('jobs')->count());

        Artisan::call('queue:work', [
            '--stop-when-empty' => true,
        ]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());
    }

    public function test_channel_rejects_invalid_type_unsupported_reference_and_invalid_action_url(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProjectForCustomer($customer);
        $channel = app(CustomerDatabaseChannel::class);

        try {
            $channel->send($customer, new CustomerPortalNotification(
                customerId: (int) $customer->id,
                type: 'invalid.type',
                title: 'Invalid',
                message: 'Invalid type',
                referenceType: Project::class,
                referenceId: (int) $project->id,
            ));
            $this->fail('Expected InvalidArgumentException for invalid notification type.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        try {
            $channel->send($customer, new CustomerPortalNotification(
                customerId: (int) $customer->id,
                type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
                title: 'Invalid Ref',
                message: 'Unsupported reference',
                referenceType: User::class,
                referenceId: 1,
            ));
            $this->fail('Expected InvalidArgumentException for unsupported reference type.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        try {
            $channel->send($customer, new CustomerPortalNotification(
                customerId: (int) $customer->id,
                type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
                title: 'Invalid URL',
                message: 'External URL',
                referenceType: Project::class,
                referenceId: (int) $project->id,
                actionUrl: 'https://evil.example.com/phish',
            ));
            $this->fail('Expected InvalidArgumentException for invalid action URL.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(0, CustomerNotification::query()->count());
    }

    public function test_channel_skips_ineligible_and_deleted_customers_safely(): void
    {
        $channel = app(CustomerDatabaseChannel::class);

        $inactive = $this->createCustomer(['is_active' => false]);
        $loginDisabled = $this->createCustomer(['login_enabled' => false]);
        $noPassword = $this->createCustomer(['password' => null]);
        $softDeleted = $this->createCustomer();
        $softDeletedId = (int) $softDeleted->id;
        $softDeleted->delete();

        foreach ([$inactive, $loginDisabled, $noPassword, $softDeleted] as $candidate) {
            $channel->send($candidate, new CustomerPortalNotification(
                customerId: (int) $candidate->getKey(),
                type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
                title: 'Skipped',
                message: 'Should be skipped',
            ));
        }

        $hardDeleted = $this->createCustomer();
        $hardDeleted->notify(new CustomerPortalNotification(
            customerId: (int) $hardDeleted->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Hard deleted',
            message: 'Should be skipped when customer is deleted before processing.',
        ));
        $hardDeleted->forceDelete();

        Artisan::call('queue:work', [
            '--stop-when-empty' => true,
        ]);

        $this->assertSame(0, CustomerNotification::query()->count());
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSoftDeleted('customers', ['id' => $softDeletedId]);
    }

    public function test_channel_skips_missing_inaccessible_and_reassigned_references(): void
    {
        $owner = $this->createCustomer();
        $otherCustomer = $this->createCustomer();
        $privateProject = $this->createProjectForCustomer($owner, ['is_public' => false]);
        $ownedProject = $this->createProjectForCustomer($owner);
        $ticket = $this->createTicketForCustomer($owner, $ownedProject);

        // Ownership changed before queue execution
        $ownedProject->update(['customer_id' => $otherCustomer->id]);
        $ticket->forceFill(['customer_id' => $otherCustomer->id])->save();

        // Clear any synchronous notifications created by existing observers during fixture setup
        CustomerNotification::query()->delete();

        $channel = app(CustomerDatabaseChannel::class);

        // Missing reference
        $channel->send($owner, new CustomerPortalNotification(
            customerId: (int) $owner->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Missing',
            message: 'Missing project',
            referenceType: Project::class,
            referenceId: 999999,
        ));

        // Inaccessible (private) project
        $channel->send($owner, new CustomerPortalNotification(
            customerId: (int) $owner->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Private',
            message: 'Private project',
            referenceType: Project::class,
            referenceId: (int) $privateProject->id,
            actionUrl: route('customer.projects.show', $privateProject, false),
        ));

        // Project ownership changed before queue execution
        $channel->send($owner, new CustomerPortalNotification(
            customerId: (int) $owner->id,
            type: CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
            title: 'Reassigned project',
            message: 'Should not deliver to old or new owner.',
            referenceType: Project::class,
            referenceId: (int) $ownedProject->id,
            actionUrl: route('customer.projects.show', $ownedProject, false),
        ));

        // Ticket ownership changed before queue execution
        $channel->send($owner, new CustomerPortalNotification(
            customerId: (int) $owner->id,
            type: CustomerNotification::TYPE_TICKET_REPLY,
            title: 'Reassigned ticket',
            message: 'Should not deliver after ownership change.',
            referenceType: Ticket::class,
            referenceId: (int) $ticket->id,
            actionUrl: route('customer.tickets.show', $ticket, false),
        ));

        // Notifiable mismatch
        $channel->send($otherCustomer, new CustomerPortalNotification(
            customerId: (int) $owner->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Mismatch',
            message: 'Notifiable mismatch',
        ));

        $this->assertSame(0, CustomerNotification::query()->count());
    }

    public function test_reprocessing_same_notification_deduplicates_and_preserves_read_at(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProjectForCustomer($customer);
        $channel = app(CustomerDatabaseChannel::class);

        $notification = new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'New project available',
            message: "Your project {$project->name} is now available.",
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            dedupeKey: "project:{$project->id}:published:created",
        );

        $channel->send($customer, $notification);

        $stored = CustomerNotification::query()->forCustomer($customer)->firstOrFail();
        $readAt = now()->subMinutes(15)->startOfSecond();
        $stored->update(['read_at' => $readAt]);

        $channel->send($customer, $notification);

        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());
        $stored->refresh();
        $this->assertSame($readAt->toDateTimeString(), $stored->read_at?->toDateTimeString());
    }

    public function test_unexpected_exceptions_propagate_and_temporary_failures_can_be_retried(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProjectForCustomer($customer);

        $attempts = 0;
        $mockService = $this->mock(CustomerNotificationService::class, function ($mock) use (&$attempts, $customer, $project) {
            $mock->shouldReceive('isCustomerEligible')->andReturn(true);
            $mock->shouldReceive('isReferenceAccessible')->andReturn(true);
            $mock->shouldReceive('createForCustomer')->twice()->andReturnUsing(function () use (&$attempts, $customer, $project) {
                $attempts++;
                if ($attempts === 1) {
                    throw new RuntimeException('Temporary database connection failure');
                }

                return CustomerNotification::create([
                    'customer_id' => $customer->id,
                    'type' => CustomerNotification::TYPE_PROJECT_PUBLISHED,
                    'title' => 'Retried',
                    'message' => 'Succeeded on retry.',
                    'reference_type' => Project::class,
                    'reference_id' => $project->id,
                    'dedupe_key' => "project:{$project->id}:published:retry",
                ]);
            });
        });
        $this->app->instance(CustomerNotificationService::class, $mockService);

        $customer->notify(new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Retried',
            message: 'Succeeded on retry.',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            dedupeKey: "project:{$project->id}:published:retry",
        ));

        // First attempt throws and releases job back onto queue (tries = 3)
        try {
            Artisan::call('queue:work', [
                '--once' => true,
            ]);
        } catch (RuntimeException $e) {
            $this->assertSame('Temporary database connection failure', $e->getMessage());
        }

        $this->assertSame(1, $attempts);
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());

        // Make released job immediately available to verify second attempt succeeds
        DB::table('jobs')->update(['available_at' => now()->subSecond()->timestamp]);

        Artisan::call('queue:work', [
            '--once' => true,
        ]);

        $this->assertSame(2, $attempts);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());
    }

    public function test_after_commit_dispatches_on_commit_and_suppresses_on_rollback(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProjectForCustomer($customer);

        // 1. Rolled-back transaction must not leave a pending job
        try {
            DB::transaction(function () use ($customer, $project) {
                $customer->notify(new CustomerPortalNotification(
                    customerId: (int) $customer->id,
                    type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
                    title: 'Rolled back',
                    message: 'Should never be queued.',
                    referenceType: Project::class,
                    referenceId: (int) $project->id,
                ));

                throw new RuntimeException('Rollback transaction');
            });
        } catch (RuntimeException) {
            // Expected rollback
        }

        $this->assertSame(0, DB::table('jobs')->count());

        // 2. Nested transaction where outer rolls back must suppress dispatch
        try {
            DB::transaction(function () use ($customer, $project) {
                DB::transaction(function () use ($customer, $project) {
                    $customer->notify(new CustomerPortalNotification(
                        customerId: (int) $customer->id,
                        type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
                        title: 'Nested rollback',
                        message: 'Should never be queued.',
                        referenceType: Project::class,
                        referenceId: (int) $project->id,
                    ));
                });

                throw new RuntimeException('Outer rollback');
            });
        } catch (RuntimeException) {
            // Expected outer rollback
        }

        $this->assertSame(0, DB::table('jobs')->count());

        // 3. Committed transaction dispatches the queued job
        DB::transaction(function () use ($customer, $project) {
            $customer->notify(new CustomerPortalNotification(
                customerId: (int) $customer->id,
                type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
                title: 'Committed',
                message: 'Should be queued after commit.',
                referenceType: Project::class,
                referenceId: (int) $project->id,
            ));

            // Before commit, job is not in jobs table yet
            $this->assertSame(0, DB::table('jobs')->count());
        });

        $this->assertSame(1, DB::table('jobs')->count());
    }

    public function test_customer_model_relationships_remain_isolated_and_default_database_channel_is_blocked(): void
    {
        $customerA = $this->createCustomer();
        $customerB = $this->createCustomer();

        CustomerNotification::create([
            'customer_id' => $customerA->id,
            'type' => CustomerNotification::TYPE_PROJECT_PUBLISHED,
            'title' => 'Unread A',
            'message' => 'Message A',
            'read_at' => null,
        ]);

        CustomerNotification::create([
            'customer_id' => $customerA->id,
            'type' => CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
            'title' => 'Read A',
            'message' => 'Message A read',
            'read_at' => now(),
        ]);

        CustomerNotification::create([
            'customer_id' => $customerB->id,
            'type' => CustomerNotification::TYPE_PROJECT_PUBLISHED,
            'title' => 'Unread B',
            'message' => 'Message B',
            'read_at' => null,
        ]);

        $this->assertCount(2, $customerA->notifications);
        $this->assertContainsOnlyInstancesOf(CustomerNotification::class, $customerA->notifications);
        $this->assertCount(1, $customerA->unreadNotifications);
        $this->assertCount(1, $customerB->notifications);

        $this->expectException(LogicException::class);
        $customerA->routeNotificationFor('database');
    }

    public function test_ownership_race_after_queue_dispatch_prevents_delivery_for_project_and_ticket(): void
    {
        $customerA = $this->createCustomer();
        $customerB = $this->createCustomer();
        $project = $this->createProjectForCustomer($customerA);
        $ticket = $this->createTicketForCustomer($customerA, $project);

        CustomerNotification::query()->delete();

        $customerA->notify(new CustomerPortalNotification(
            customerId: (int) $customerA->id,
            type: CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
            title: 'Project status updated',
            message: 'Status changed while Customer A owned the project.',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            dedupeKey: "project:{$project->id}:status-change:1001",
        ));

        $customerA->notify(new CustomerPortalNotification(
            customerId: (int) $customerA->id,
            type: CustomerNotification::TYPE_TICKET_STATUS_CHANGED,
            title: 'Ticket status updated',
            message: 'Status changed while Customer A owned the ticket.',
            referenceType: Ticket::class,
            referenceId: (int) $ticket->id,
            actionUrl: route('customer.tickets.show', $ticket, false),
            dedupeKey: "ticket:{$ticket->id}:status-change:1002",
        ));

        $this->assertSame(2, DB::table('jobs')->count());

        // Transfer ownership to Customer B after jobs were queued, before worker execution
        $project->update(['customer_id' => $customerB->id]);
        $ticket->forceFill(['customer_id' => $customerB->id])->save();
        CustomerNotification::query()->delete();

        Artisan::call('queue:work', [
            '--stop-when-empty' => true,
        ]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(0, CustomerNotification::query()->forCustomer($customerA)->count());
        $this->assertSame(0, CustomerNotification::query()->forCustomer($customerB)->count());
    }

    public function test_multiple_status_changes_preserve_original_event_snapshots_in_queue(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProjectForCustomer($customer);
        CustomerNotification::query()->delete();

        $customer->notify(new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
            title: 'Project status updated',
            message: "The status of your project {$project->name} has changed from Open to In Progress.",
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            data: ['previous_status_name' => 'Open', 'new_status_name' => 'In Progress'],
            dedupeKey: "project:{$project->id}:status-change:2001",
        ));

        $customer->notify(new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
            title: 'Project completed',
            message: "Your project {$project->name} has been marked as completed.",
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            data: ['previous_status_name' => 'In Progress', 'new_status_name' => 'Completed'],
            dedupeKey: "project:{$project->id}:status-change:2002",
        ));

        $this->assertSame(2, DB::table('jobs')->count());

        Artisan::call('queue:work', [
            '--stop-when-empty' => true,
        ]);

        $notifications = CustomerNotification::query()
            ->forCustomer($customer)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $notifications);
        $this->assertSame('Project status updated', $notifications[0]->title);
        $this->assertStringContainsString('Open to In Progress', $notifications[0]->message);
        $this->assertSame("project:{$project->id}:status-change:2001", $notifications[0]->dedupe_key);

        $this->assertSame('Project completed', $notifications[1]->title);
        $this->assertStringContainsString('marked as completed', $notifications[1]->message);
        $this->assertSame("project:{$project->id}:status-change:2002", $notifications[1]->dedupe_key);
    }

    public function test_automatic_retry_respects_attempt_count_and_backoff_schedule(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProjectForCustomer($customer);
        CustomerNotification::query()->delete();

        $attempts = 0;
        $mockService = $this->mock(CustomerNotificationService::class, function ($mock) use (&$attempts, $customer, $project) {
            $mock->shouldReceive('isCustomerEligible')->andReturn(true);
            $mock->shouldReceive('isReferenceAccessible')->andReturn(true);
            $mock->shouldReceive('createForCustomer')->twice()->andReturnUsing(function () use (&$attempts, $customer, $project) {
                $attempts++;
                if ($attempts === 1) {
                    throw new RuntimeException('Transient queue DB error');
                }

                return CustomerNotification::create([
                    'customer_id' => $customer->id,
                    'type' => CustomerNotification::TYPE_PROJECT_PUBLISHED,
                    'title' => 'Recovered after backoff',
                    'message' => 'Succeeded on second attempt.',
                    'reference_type' => Project::class,
                    'reference_id' => $project->id,
                    'dedupe_key' => "project:{$project->id}:published:backoff-test",
                ]);
            });
        });
        $this->app->instance(CustomerNotificationService::class, $mockService);

        $customer->notify(new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Recovered after backoff',
            message: 'Succeeded on second attempt.',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            dedupeKey: "project:{$project->id}:published:backoff-test",
        ));

        $initialJob = DB::table('jobs')->first();
        $this->assertNotNull($initialJob);
        $this->assertSame(0, (int) $initialJob->attempts);

        try {
            Artisan::call('queue:work', ['--once' => true]);
        } catch (RuntimeException) {
            // Expected transient failure
        }

        $releasedJob = DB::table('jobs')->first();
        $this->assertNotNull($releasedJob);
        $this->assertSame(1, (int) $releasedJob->attempts);
        $this->assertGreaterThan(now()->timestamp, (int) $releasedJob->available_at);

        // Before backoff expires, worker does not pick up the job
        Artisan::call('queue:work', ['--once' => true]);
        $this->assertSame(1, $attempts);

        // Travel past the 10-second first backoff interval
        $this->travel(11)->seconds();
        Artisan::call('queue:work', ['--once' => true]);

        $this->assertSame(2, $attempts);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());
    }

    public function test_permanent_failure_records_failed_job_and_manual_retry_succeeds_without_duplication(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProjectForCustomer($customer);
        CustomerNotification::query()->delete();

        $shouldFail = true;
        $realService = app(CustomerNotificationService::class);
        $mockService = $this->mock(CustomerNotificationService::class, function ($mock) use (&$shouldFail, $realService) {
            $mock->shouldReceive('isCustomerEligible')->andReturnUsing(fn ($c) => $realService->isCustomerEligible($c));
            $mock->shouldReceive('isReferenceAccessible')->andReturnUsing(fn ($c, $r) => $realService->isReferenceAccessible($c, $r));
            $mock->shouldReceive('createForCustomer')->andReturnUsing(function (...$args) use (&$shouldFail, $realService) {
                if ($shouldFail) {
                    throw new RuntimeException('Persistent storage outage');
                }

                return $realService->createForCustomer(...$args);
            });
        });
        $this->app->instance(CustomerNotificationService::class, $mockService);

        $customer->notify(new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Manual retry test',
            message: 'Should succeed after manual retry.',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            dedupeKey: "project:{$project->id}:published:manual-retry",
        ));

        // Exhaust all 3 configured attempts (initial + 2 retries with 10s and 30s backoffs)
        for ($i = 0; $i < 3; $i++) {
            try {
                Artisan::call('queue:work', ['--once' => true]);
            } catch (RuntimeException) {
                // Expected failure
            }

            if ($i === 0) {
                $this->travel(11)->seconds();
            } elseif ($i === 1) {
                $this->travel(31)->seconds();
            }
        }

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertSame(0, CustomerNotification::query()->forCustomer($customer)->count());

        $failedUuid = (string) DB::table('failed_jobs')->value('uuid');
        $this->assertNotSame('', $failedUuid);

        // Recover service and retry failed job via Artisan queue:retry
        $shouldFail = false;
        Artisan::call('queue:retry', ['id' => [$failedUuid]]);
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, DB::table('jobs')->count());

        Artisan::call('queue:work', ['--stop-when-empty' => true]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());
    }

    public function test_soft_deleted_customer_after_dispatch_skips_safely_without_retry(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProjectForCustomer($customer);
        CustomerNotification::query()->delete();

        $customer->notify(new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Soft deleted after dispatch',
            message: 'Should skip safely.',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            dedupeKey: "project:{$project->id}:published:soft-deleted",
        ));

        $this->assertSame(1, DB::table('jobs')->count());
        $customer->delete();

        Artisan::call('queue:work', ['--stop-when-empty' => true]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(0, CustomerNotification::query()->count());
    }
}
