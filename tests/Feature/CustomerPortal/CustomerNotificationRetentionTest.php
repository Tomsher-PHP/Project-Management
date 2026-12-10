<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\CustomerPortal\CustomerNotificationService;
use Carbon\CarbonImmutable;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class CustomerNotificationRetentionTest extends TestCase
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
            'name' => 'Retention Customer',
            'email' => 'ret-' . uniqid() . '@example.com',
            'username' => 'ret_' . uniqid(),
            'password' => Hash::make('SecretPass123!'),
            'password_set_at' => now(),
            'is_active' => true,
            'login_enabled' => true,
        ], $overrides));
    }

    private function createNotification(Customer $customer, array $attributes = []): CustomerNotification
    {
        $createdAt = $attributes['created_at'] ?? now();
        $readAt = $attributes['read_at'] ?? null;
        unset($attributes['created_at'], $attributes['read_at']);

        $notification = CustomerNotification::create(array_merge([
            'customer_id' => $customer->id,
            'type' => CustomerNotification::TYPE_TICKET_CREATED,
            'title' => 'Retention Notification',
            'message' => 'Retention test message.',
            'read_at' => $readAt,
        ], $attributes));

        CustomerNotification::query()->whereKey($notification->id)->update([
            'created_at' => $createdAt,
            'read_at' => $readAt,
        ]);

        return $notification->fresh();
    }

    public function test_retention_boundary_rules_for_read_unread_and_old_creation_dates(): void
    {
        $now = CarbonImmutable::parse('2026-12-06 12:00:00', 'UTC');
        $this->travelTo($now);
        config(['customer_portal.notifications.retention_days' => 90]);
        $cutoff = $now->subDays(90);

        $customerA = $this->createCustomer();
        $customerB = $this->createCustomer(['is_active' => false, 'login_enabled' => false]);

        // 1. Read older than 90 days -> DELETED
        $expiredA = $this->createNotification($customerA, [
            'created_at' => $now->subDays(120),
            'read_at' => $cutoff->subSecond(),
        ]);
        $expiredDisabledB = $this->createNotification($customerB, [
            'created_at' => $now->subDays(100),
            'read_at' => $cutoff->subDays(5),
        ]);

        // 2. Read exactly at cutoff -> RETAINED (strictly < cutoff is deleted)
        $exactCutoff = $this->createNotification($customerA, [
            'created_at' => $now->subDays(100),
            'read_at' => $cutoff,
        ]);

        // 3. Recently read even though created > 90 days ago -> RETAINED
        $recentlyReadOldCreated = $this->createNotification($customerA, [
            'created_at' => $now->subDays(150),
            'read_at' => $now->subDays(10),
        ]);

        // 4. Unread even though created > 90 days ago -> RETAINED
        $oldUnread = $this->createNotification($customerA, [
            'created_at' => $now->subDays(200),
            'read_at' => null,
        ]);

        // 5. Internal PMS notification -> NEVER deleted
        $staff = User::factory()->create();
        $internalNotificationId = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $internalNotificationId,
            'type' => 'App\\Notifications\\TaskAssignedNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $staff->id,
            'data' => json_encode(['title' => 'Internal', 'message' => 'Keep me']),
            'read_at' => $now->subDays(200),
            'created_at' => $now->subDays(200),
            'updated_at' => $now->subDays(200),
        ]);

        // Dry run must count 2 and delete 0
        $this->artisan('customer-notifications:prune', ['--dry-run' => true])
            ->expectsOutputToContain('Retention period: 90 days')
            ->expectsOutputToContain('Expired read notifications eligible for deletion: 2')
            ->assertSuccessful();

        $this->assertDatabaseHas('customer_notifications', ['id' => $expiredA->id]);
        $this->assertDatabaseHas('customer_notifications', ['id' => $expiredDisabledB->id]);

        // Normal execution deletes 2 and preserves the rest
        $this->artisan('customer-notifications:prune')
            ->expectsOutputToContain('Retention period: 90 days')
            ->expectsOutputToContain('Expired read notifications deleted: 2')
            ->assertSuccessful();

        $this->assertDatabaseMissing('customer_notifications', ['id' => $expiredA->id]);
        $this->assertDatabaseMissing('customer_notifications', ['id' => $expiredDisabledB->id]);
        $this->assertDatabaseHas('customer_notifications', ['id' => $exactCutoff->id]);
        $this->assertDatabaseHas('customer_notifications', ['id' => $recentlyReadOldCreated->id]);
        $this->assertDatabaseHas('customer_notifications', ['id' => $oldUnread->id]);
        $this->assertDatabaseHas('notifications', ['id' => $internalNotificationId]);

        // Repeated execution is safe and deletes 0
        $this->artisan('customer-notifications:prune')
            ->expectsOutputToContain('Expired read notifications deleted: 0')
            ->assertSuccessful();
    }

    public function test_configurable_retention_multiple_batches_and_related_records_preserved(): void
    {
        $now = CarbonImmutable::parse('2026-12-06 12:00:00', 'UTC');
        $this->travelTo($now);
        config(['customer_portal.notifications.retention_days' => 30]);

        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketStatusSeeder::class);

        $customer = $this->createCustomer();
        $staff = User::factory()->create();
        $projectStatus = ProjectStatus::firstOrCreate(
            ['name' => 'Ret Open'],
            ['code' => '994001', 'color' => '#3B82F6', 'type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true]
        );
        $project = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Retention Project',
            'customer_id' => $customer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $projectStatus->id,
            'is_active' => true,
            'is_public' => true,
        ]);
        $ticket = Ticket::forceCreate([
            'ticket_number' => 'TKT-' . random_int(10000, 99999),
            'project_id' => $project->id,
            'customer_id' => $customer->id,
            'category_id' => TicketCategory::query()->firstOrFail()->id,
            'status_id' => TicketStatus::query()->firstOrFail()->id,
            'priority' => Ticket::PRIORITY_MEDIUM,
            'subject' => 'Retention Ticket',
            'description' => 'Desc',
            'created_by_type' => User::class,
            'created_by_id' => $staff->id,
        ]);

        // 5 expired read notifications across multiple chunks (--chunk=2)
        for ($i = 1; $i <= 5; $i++) {
            $this->createNotification($customer, [
                'reference_type' => Ticket::class,
                'reference_id' => $ticket->id,
                'created_at' => $now->subDays(45),
                'read_at' => $now->subDays(31),
            ]);
        }

        // 1 read notification within 30 days
        $retained = $this->createNotification($customer, [
            'reference_type' => Project::class,
            'reference_id' => $project->id,
            'created_at' => $now->subDays(45),
            'read_at' => $now->subDays(29),
        ]);

        $this->artisan('customer-notifications:prune', ['--chunk' => 2])
            ->expectsOutputToContain('Retention period: 30 days')
            ->expectsOutputToContain('Expired read notifications deleted: 5')
            ->assertSuccessful();

        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());
        $this->assertDatabaseHas('customer_notifications', ['id' => $retained->id]);

        // Related customer, project, and ticket must remain intact
        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'deleted_at' => null]);
    }

    public function test_empty_table_and_invalid_retention_or_chunk_configurations_are_handled(): void
    {
        $this->artisan('customer-notifications:prune')
            ->expectsOutputToContain('Expired read notifications deleted: 0')
            ->assertSuccessful();

        foreach ([0, -5, 'invalid', true] as $invalidRetention) {
            config(['customer_portal.notifications.retention_days' => $invalidRetention]);

            $this->artisan('customer-notifications:prune')
                ->assertFailed();

            try {
                $this->service->pruneExpiredReadNotifications();
                $this->fail('Expected InvalidArgumentException for invalid retention_days.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }

        config(['customer_portal.notifications.retention_days' => 90]);

        foreach ([0, -1, 10001, 'abc'] as $invalidChunk) {
            $this->artisan('customer-notifications:prune', ['--chunk' => $invalidChunk])
                ->assertFailed();
        }
    }

    public function test_scheduler_registers_customer_notifications_prune_daily(): void
    {
        $events = collect(app(Schedule::class)->events());
        $pruneEvent = $events->first(
            fn ($event) => str_contains((string) $event->command, 'customer-notifications:prune')
        );

        $this->assertNotNull($pruneEvent);
        $this->assertSame('15 3 * * *', $pruneEvent->expression);
        $this->assertTrue($pruneEvent->withoutOverlapping);
    }
}
