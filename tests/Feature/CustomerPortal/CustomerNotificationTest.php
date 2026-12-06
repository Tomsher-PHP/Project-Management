<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketStatus;
use App\Models\User;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CustomerNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function createCustomer(array $overrides = []): Customer
    {
        return Customer::create(array_merge([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'Portal Customer',
            'email' => 'portal-' . uniqid() . '@example.com',
            'username' => 'portal_' . uniqid(),
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'login_enabled' => true,
        ], $overrides));
    }

    public function test_notification_creation_casts_and_relationships(): void
    {
        $customer = $this->createCustomer();
        $project = Project::factory()->create([
            'customer_id' => $customer->id,
            'is_public' => true,
            'is_active' => true,
            'is_system' => false,
        ]);

        $readAt = Carbon::parse('2026-12-04 12:00:00', 'UTC');

        $notification = CustomerNotification::create([
            'customer_id' => $customer->id,
            'type' => CustomerNotification::TYPE_PROJECT_PUBLISHED,
            'title' => 'Project Published',
            'message' => 'Your project is now visible.',
            'data' => ['project_code' => $project->project_code],
            'reference_type' => Project::class,
            'reference_id' => $project->id,
            'action_url' => route('customer.projects.show', $project, false),
            'dedupe_key' => "project:{$project->id}:published",
            'read_at' => $readAt,
        ]);

        $fresh = $notification->fresh();

        $this->assertInstanceOf(CustomerNotification::class, $fresh);
        $this->assertSame(['project_code' => $project->project_code], $fresh->data);
        $this->assertInstanceOf(Carbon::class, $fresh->read_at);
        $this->assertTrue($fresh->customer->is($customer));
        $this->assertInstanceOf(Project::class, $fresh->reference);
        $this->assertTrue($fresh->reference->is($project));
    }

    public function test_customer_model_relationships_and_query_scopes(): void
    {
        $customerA = $this->createCustomer();
        $customerB = $this->createCustomer();

        $unreadA = CustomerNotification::create([
            'customer_id' => $customerA->id,
            'type' => CustomerNotification::TYPE_TICKET_CREATED,
            'title' => 'Unread A',
            'message' => 'Unread message A',
        ]);

        $readA = CustomerNotification::create([
            'customer_id' => $customerA->id,
            'type' => CustomerNotification::TYPE_TICKET_REPLY,
            'title' => 'Read A',
            'message' => 'Read message A',
            'read_at' => now(),
        ]);

        $unreadB = CustomerNotification::create([
            'customer_id' => $customerB->id,
            'type' => CustomerNotification::TYPE_TICKET_CREATED,
            'title' => 'Unread B',
            'message' => 'Unread message B',
        ]);

        $this->assertCount(2, $customerA->notifications);
        $this->assertCount(1, $customerA->unreadNotifications);
        $this->assertTrue($customerA->unreadNotifications->first()->is($unreadA));

        $this->assertCount(2, CustomerNotification::query()->forCustomer($customerA)->get());
        $this->assertCount(1, CustomerNotification::query()->forCustomer($customerA)->unread()->get());
        $this->assertCount(1, CustomerNotification::query()->forCustomer($customerA)->read()->get());
        $this->assertTrue(CustomerNotification::query()->forCustomer($customerB)->unread()->first()->is($unreadB));
        $this->assertTrue(CustomerNotification::query()->forCustomer($customerA)->read()->first()->is($readA));
    }

    public function test_foreign_key_constraint_and_hard_delete_cascade(): void
    {
        $customer = $this->createCustomer();

        $notification = CustomerNotification::create([
            'customer_id' => $customer->id,
            'type' => CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
            'title' => 'Status Updated',
            'message' => 'Project status changed.',
        ]);

        $customer->forceDelete();

        $this->assertDatabaseMissing('customer_notifications', ['id' => $notification->id]);

        $this->expectException(QueryException::class);

        CustomerNotification::create([
            'customer_id' => 99999999,
            'type' => CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
            'title' => 'Orphan',
            'message' => 'Should fail FK.',
        ]);
    }

    public function test_unique_dedupe_key_constraint_and_multiple_null_dedupe_keys(): void
    {
        $customer = $this->createCustomer();
        $otherCustomer = $this->createCustomer();

        // Multiple null dedupe_key rows for the same customer must be allowed.
        CustomerNotification::create([
            'customer_id' => $customer->id,
            'type' => CustomerNotification::TYPE_TICKET_REPLY,
            'title' => 'Reply 1',
            'message' => 'First reply',
            'dedupe_key' => null,
        ]);

        CustomerNotification::create([
            'customer_id' => $customer->id,
            'type' => CustomerNotification::TYPE_TICKET_REPLY,
            'title' => 'Reply 2',
            'message' => 'Second reply',
            'dedupe_key' => null,
        ]);

        // Same dedupe_key for a different customer must be allowed.
        CustomerNotification::create([
            'customer_id' => $customer->id,
            'type' => CustomerNotification::TYPE_TICKET_CREATED,
            'title' => 'Ticket Created',
            'message' => 'Created',
            'dedupe_key' => 'ticket:10:created',
        ]);

        CustomerNotification::create([
            'customer_id' => $otherCustomer->id,
            'type' => CustomerNotification::TYPE_TICKET_CREATED,
            'title' => 'Ticket Created',
            'message' => 'Created',
            'dedupe_key' => 'ticket:10:created',
        ]);

        $this->assertSame(3, $customer->notifications()->count());

        // Duplicate dedupe_key for the same customer must violate the unique constraint.
        $this->expectException(QueryException::class);

        CustomerNotification::create([
            'customer_id' => $customer->id,
            'type' => CustomerNotification::TYPE_TICKET_CREATED,
            'title' => 'Ticket Created Duplicate',
            'message' => 'Duplicate',
            'dedupe_key' => 'ticket:10:created',
        ]);
    }

    public function test_ticket_reference_morph_relationship(): void
    {
        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketStatusSeeder::class);

        $customer = $this->createCustomer();
        $staff = User::factory()->create();
        $project = Project::factory()->create([
            'customer_id' => $customer->id,
            'is_public' => true,
            'is_active' => true,
            'is_system' => false,
        ]);

        $ticket = Ticket::forceCreate([
            'ticket_number' => 'TKT-90001',
            'project_id' => $project->id,
            'customer_id' => $customer->id,
            'category_id' => TicketCategory::query()->firstOrFail()->id,
            'status_id' => TicketStatus::query()->firstOrFail()->id,
            'priority' => Ticket::PRIORITY_MEDIUM,
            'subject' => 'Support Request',
            'description' => 'Need assistance',
            'created_by_type' => User::class,
            'created_by_id' => $staff->id,
        ]);

        $notification = CustomerNotification::create([
            'customer_id' => $customer->id,
            'type' => CustomerNotification::TYPE_TICKET_CREATED,
            'title' => 'Ticket Created',
            'message' => 'A ticket was created.',
            'reference_type' => Ticket::class,
            'reference_id' => $ticket->id,
        ]);

        $this->assertInstanceOf(Ticket::class, $notification->fresh()->reference);
        $this->assertTrue($notification->fresh()->reference->is($ticket));
    }
}
