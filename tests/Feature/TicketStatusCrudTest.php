<?php

namespace Tests\Feature;

use App\Models\TicketStatus;
use App\Models\User;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TicketStatusCrudTest extends TestCase
{
    use DatabaseTransactions;

    protected User $authorizedUser;
    protected User $unauthorizedUser;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'ticket_settings.view',
            'ticket_settings.create',
            'ticket_settings.edit',
            'ticket_settings.status_change',
            'ticket_settings.delete',
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $this->authorizedUser = User::factory()->create();
        $this->authorizedUser->givePermissionTo([
            'ticket_settings.view',
            'ticket_settings.create',
            'ticket_settings.edit',
            'ticket_settings.status_change',
            'ticket_settings.delete',
        ]);

        $this->unauthorizedUser = User::factory()->create();
    }

    public function test_unauthorized_user_is_rejected_for_all_ticket_status_endpoints(): void
    {
        $status = TicketStatus::create([
            'name' => 'New Request',
            'type' => TicketStatus::TYPE_OPEN,
            'color' => '#3B82F6',
            'sort_order' => 1,
            'is_default' => false,
            'is_system' => false,
            'is_active' => true,
        ]);

        $this->actingAs($this->unauthorizedUser)
            ->getJson(route('settings.ticket-statuses.index'))
            ->assertForbidden();

        $this->actingAs($this->unauthorizedUser)
            ->postJson(route('settings.ticket-statuses.store'), [
                'name' => 'Unauthorized',
                'type' => TicketStatus::TYPE_OPEN,
                'sort_order' => 1,
            ])
            ->assertForbidden();

        $this->actingAs($this->unauthorizedUser)
            ->putJson(route('settings.ticket-statuses.update', $status), [
                'name' => 'Updated',
                'type' => TicketStatus::TYPE_OPEN,
                'sort_order' => 1,
            ])
            ->assertForbidden();

        $this->actingAs($this->unauthorizedUser)
            ->deleteJson(route('settings.ticket-statuses.destroy', $status))
            ->assertForbidden();

        $this->actingAs($this->unauthorizedUser)
            ->patchJson(route('settings.ticket-statuses.toggleStatus'), [
                'id' => $status->id,
            ])
            ->assertForbidden();
    }

    public function test_can_create_update_filter_sort_toggle_and_soft_delete_custom_status(): void
    {
        // Create custom status with TYPE_IN_PROGRESS
        $createResponse = $this->actingAs($this->authorizedUser)
            ->postJson(route('settings.ticket-statuses.store'), [
                'name' => '  Under Review  ',
                'type' => TicketStatus::TYPE_IN_PROGRESS,
                'code' => '999999',
                'color' => '#F59E0B',
                'sort_order' => 3,
                'is_default' => false,
                'is_system' => true,
                'is_active' => true,
            ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.name', 'Under Review')
            ->assertJsonPath('data.type', TicketStatus::TYPE_IN_PROGRESS)
            ->assertJsonPath('data.is_system', false);

        $statusId = $createResponse->json('data.id');
        $generatedCode = $createResponse->json('data.code');

        $this->assertMatchesRegularExpression('/^\d{6}$/', $generatedCode);
        $this->assertNotSame('999999', $generatedCode);
        $this->assertNotContains($generatedCode, TicketStatus::RESERVED_CODES);

        // Reject invalid status type
        $this->actingAs($this->authorizedUser)
            ->postJson(route('settings.ticket-statuses.store'), [
                'name' => 'Invalid Type Status',
                'type' => 'invalid_type',
                'sort_order' => 4,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);

        // Reject duplicate non-deleted name
        $this->actingAs($this->authorizedUser)
            ->postJson(route('settings.ticket-statuses.store'), [
                'name' => 'Under Review',
                'type' => TicketStatus::TYPE_OPEN,
                'sort_order' => 4,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        // Update custom status (type change allowed for custom status, code remains immutable)
        $status = TicketStatus::findOrFail($statusId);
        $this->actingAs($this->authorizedUser)
            ->putJson(route('settings.ticket-statuses.update', $status), [
                'name' => 'Development in Progress',
                'type' => TicketStatus::TYPE_AWAITING_CUSTOMER,
                'code' => '777777',
                'color' => '#8B5CF6',
                'sort_order' => 4,
                'is_default' => false,
                'is_system' => true,
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Development in Progress')
            ->assertJsonPath('data.type', TicketStatus::TYPE_AWAITING_CUSTOMER)
            ->assertJsonPath('data.code', $generatedCode)
            ->assertJsonPath('data.is_system', false);

        // Filter by type and search
        $this->actingAs($this->authorizedUser)
            ->getJson(route('settings.ticket-statuses.index', [
                'search' => 'Development',
                'type' => TicketStatus::TYPE_AWAITING_CUSTOMER,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $status->id);

        // Toggle inactive & active
        $this->actingAs($this->authorizedUser)
            ->patchJson(route('settings.ticket-statuses.toggleStatus'), ['id' => $status->id])
            ->assertOk()
            ->assertJsonPath('is_active', false);

        $this->actingAs($this->authorizedUser)
            ->patchJson(route('settings.ticket-statuses.toggleStatus'), ['id' => $status->id])
            ->assertOk()
            ->assertJsonPath('is_active', true);

        // Soft-delete custom status
        $this->actingAs($this->authorizedUser)
            ->deleteJson(route('settings.ticket-statuses.destroy', $status))
            ->assertOk();

        $this->assertSoftDeleted('ticket_statuses', ['id' => $status->id]);

        // Allow reuse of soft-deleted name
        $this->actingAs($this->authorizedUser)
            ->postJson(route('settings.ticket-statuses.store'), [
                'name' => 'Development in Progress',
                'type' => TicketStatus::TYPE_IN_PROGRESS,
                'sort_order' => 5,
            ])
            ->assertOk();
    }

    public function test_default_and_system_protections_for_ticket_statuses(): void
    {
        $this->seed(TicketStatusSeeder::class);

        $defaultOpen = TicketStatus::where('is_default', true)->firstOrFail();
        $systemInProgress = TicketStatus::where('type', TicketStatus::TYPE_IN_PROGRESS)->where('is_system', true)->firstOrFail();

        $customOpen = TicketStatus::create([
            'name' => 'New Request',
            'type' => TicketStatus::TYPE_OPEN,
            'color' => '#3B82F6',
            'sort_order' => 10,
            'is_default' => false,
            'is_system' => false,
            'is_active' => true,
        ]);

        $customClosed = TicketStatus::create([
            'name' => 'Done',
            'type' => TicketStatus::TYPE_CLOSED,
            'color' => '#22C55E',
            'sort_order' => 11,
            'is_default' => false,
            'is_system' => false,
            'is_active' => true,
        ]);

        // Reject system status deletion and deactivation
        $this->actingAs($this->authorizedUser)
            ->deleteJson(route('settings.ticket-statuses.destroy', $systemInProgress))
            ->assertUnprocessable();

        $this->actingAs($this->authorizedUser)
            ->patchJson(route('settings.ticket-statuses.toggleStatus'), ['id' => $systemInProgress->id])
            ->assertUnprocessable();

        // Reject changing system status type
        $this->actingAs($this->authorizedUser)
            ->putJson(route('settings.ticket-statuses.update', $systemInProgress), [
                'name' => $systemInProgress->name,
                'type' => TicketStatus::TYPE_OPEN,
                'color' => $systemInProgress->color,
                'sort_order' => $systemInProgress->sort_order,
                'is_default' => false,
                'is_active' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);

        // Reject selecting non-open status as default
        $this->actingAs($this->authorizedUser)
            ->putJson(route('settings.ticket-statuses.update', $customClosed), [
                'name' => $customClosed->name,
                'type' => TicketStatus::TYPE_CLOSED,
                'color' => $customClosed->color,
                'sort_order' => $customClosed->sort_order,
                'is_default' => true,
                'is_active' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_default']);

        // Reject directly unsetting default
        $this->actingAs($this->authorizedUser)
            ->putJson(route('settings.ticket-statuses.update', $defaultOpen), [
                'name' => $defaultOpen->name,
                'type' => TicketStatus::TYPE_OPEN,
                'color' => $defaultOpen->color,
                'sort_order' => $defaultOpen->sort_order,
                'is_default' => false,
                'is_active' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_default']);

        // Switch default to customOpen
        $this->actingAs($this->authorizedUser)
            ->putJson(route('settings.ticket-statuses.update', $customOpen), [
                'name' => $customOpen->name,
                'type' => TicketStatus::TYPE_OPEN,
                'color' => $customOpen->color,
                'sort_order' => $customOpen->sort_order,
                'is_default' => true,
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->assertFalse($defaultOpen->fresh()->is_default);
        $this->assertSame(1, TicketStatus::where('is_default', true)->count());

        // Reject changing current default status to non-open type
        $this->actingAs($this->authorizedUser)
            ->putJson(route('settings.ticket-statuses.update', $customOpen), [
                'name' => $customOpen->name,
                'type' => TicketStatus::TYPE_IN_PROGRESS,
                'color' => $customOpen->color,
                'sort_order' => $customOpen->sort_order,
                'is_default' => true,
                'is_active' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);

        // Reject deleting or deactivating current default custom status
        $this->actingAs($this->authorizedUser)
            ->deleteJson(route('settings.ticket-statuses.destroy', $customOpen))
            ->assertUnprocessable();

        $this->actingAs($this->authorizedUser)
            ->patchJson(route('settings.ticket-statuses.toggleStatus'), ['id' => $customOpen->id])
            ->assertUnprocessable();
    }

    public function test_seeder_handles_custom_name_collisions_reserved_codes_and_preserves_customisations(): void
    {
        // Custom status with matching name "Open" and reserved code collision on 200002
        $customNamedOpen = TicketStatus::create([
            'name' => 'Open',
            'type' => TicketStatus::TYPE_OPEN,
            'color' => '#000000',
            'sort_order' => 50,
            'is_default' => false,
            'is_system' => false,
            'is_active' => true,
        ]);

        $reservedCollision = TicketStatus::create([
            'name' => 'Unrelated Status',
            'code' => '200002',
            'type' => TicketStatus::TYPE_ON_HOLD,
            'color' => '#111111',
            'sort_order' => 51,
            'is_default' => false,
            'is_system' => false,
            'is_active' => true,
        ]);

        $this->seed(TicketStatusSeeder::class);

        // Required system statuses were still created despite custom "Open" name and 200002 collision
        $this->assertSame(7, TicketStatus::where('is_system', true)->count());
        $this->assertSame('Unrelated Status', $reservedCollision->fresh()->name);
        $this->assertFalse($reservedCollision->fresh()->is_system);
        $this->assertSame(1, TicketStatus::where('is_default', true)->count());
        $this->assertTrue($customNamedOpen->fresh()->exists);

        // Customise a seeded system status and re-run seeder
        $systemOpen = TicketStatus::where('is_system', true)->where('code', '200001')->firstOrFail();
        $systemOpen->update(['name' => 'New Ticket', 'color' => '#2563EB']);

        $totalBefore = TicketStatus::withTrashed()->count();
        $this->seed(TicketStatusSeeder::class);

        $this->assertSame($totalBefore, TicketStatus::withTrashed()->count());
        $this->assertSame('New Ticket', $systemOpen->fresh()->name);
        $this->assertSame('#2563EB', $systemOpen->fresh()->color);
    }

    public function test_edit_only_user_cannot_change_is_active_via_update_endpoint(): void
    {
        $editOnlyUser = User::factory()->create();
        $editOnlyUser->givePermissionTo(['ticket_settings.edit']);

        $status = TicketStatus::create([
            'name' => 'Edit Only Status',
            'type' => TicketStatus::TYPE_OPEN,
            'color' => '#3B82F6',
            'sort_order' => 1,
            'is_default' => false,
            'is_system' => false,
            'is_active' => true,
        ]);

        $this->actingAs($editOnlyUser)
            ->putJson(route('settings.ticket-statuses.update', $status), [
                'name' => 'Edit Only Status',
                'type' => TicketStatus::TYPE_OPEN,
                'sort_order' => 1,
                'is_active' => false,
            ])
            ->assertForbidden();

        $this->assertTrue($status->fresh()->is_active);
    }

    public function test_ticket_status_views_render_labels_options_and_protections(): void
    {
        $this->withoutVite();
        $this->seed(TicketStatusSeeder::class);

        $status = TicketStatus::where('code', '200003')->firstOrFail();

        $this->actingAs($this->authorizedUser)
            ->get(route('settings.ticket-statuses.index'))
            ->assertOk()
            ->assertSee('Ticket Statuses')
            ->assertSee('Awaiting Customer')
            ->assertSee('System')
            ->assertSee('Default');

        $this->actingAs($this->authorizedUser)
            ->get(route('settings.ticket-statuses.create'))
            ->assertOk()
            ->assertSee('Add Ticket Status')
            ->assertSee('In Progress')
            ->assertSee('Awaiting Customer');

        $this->actingAs($this->authorizedUser)
            ->get(route('settings.ticket-statuses.edit', $status))
            ->assertOk()
            ->assertSee('Edit Ticket Status')
            ->assertSee($status->name);
    }
}
