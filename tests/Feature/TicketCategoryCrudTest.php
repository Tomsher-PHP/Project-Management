<?php

namespace Tests\Feature;

use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\TicketCategorySeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TicketCategoryCrudTest extends TestCase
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

    public function test_unauthorized_user_is_rejected_for_all_ticket_category_endpoints(): void
    {
        $category = TicketCategory::create([
            'name' => 'Billing Enquiry',
            'color' => '#3B82F6',
            'sort_order' => 1,
            'is_default' => false,
            'is_system' => false,
            'is_active' => true,
        ]);

        $this->actingAs($this->unauthorizedUser)
            ->getJson(route('settings.ticket-categories.index'))
            ->assertForbidden();

        $this->actingAs($this->unauthorizedUser)
            ->postJson(route('settings.ticket-categories.store'), [
                'name' => 'Unauthorized',
                'sort_order' => 1,
            ])
            ->assertForbidden();

        $this->actingAs($this->unauthorizedUser)
            ->putJson(route('settings.ticket-categories.update', $category), [
                'name' => 'Updated',
                'sort_order' => 1,
            ])
            ->assertForbidden();

        $this->actingAs($this->unauthorizedUser)
            ->deleteJson(route('settings.ticket-categories.destroy', $category))
            ->assertForbidden();

        $this->actingAs($this->unauthorizedUser)
            ->patchJson(route('settings.ticket-categories.toggleStatus'), [
                'id' => $category->id,
            ])
            ->assertForbidden();
    }

    public function test_can_create_update_search_filter_sort_toggle_and_soft_delete_custom_category(): void
    {
        // Create with whitespace trimming and ignored code / is_system manipulation
        $createResponse = $this->actingAs($this->authorizedUser)
            ->postJson(route('settings.ticket-categories.store'), [
                'name' => '  Billing Support  ',
                'code' => '999999',
                'color' => '#10B981',
                'sort_order' => 2,
                'is_default' => false,
                'is_system' => true,
                'is_active' => true,
            ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.name', 'Billing Support')
            ->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.is_active', true);

        $createdId = $createResponse->json('data.id');
        $generatedCode = $createResponse->json('data.code');

        $this->assertMatchesRegularExpression('/^\d{6}$/', $generatedCode);
        $this->assertNotSame('999999', $generatedCode);
        $this->assertNotContains($generatedCode, TicketCategory::RESERVED_CODES);

        // Reject duplicate non-deleted name
        $this->actingAs($this->authorizedUser)
            ->postJson(route('settings.ticket-categories.store'), [
                'name' => 'Billing Support',
                'sort_order' => 3,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        // Update and ensure code remains immutable
        $category = TicketCategory::findOrFail($createdId);
        $updateResponse = $this->actingAs($this->authorizedUser)
            ->putJson(route('settings.ticket-categories.update', $category), [
                'name' => 'Account & Billing',
                'code' => '888888',
                'color' => '#6366F1',
                'sort_order' => 5,
                'is_default' => false,
                'is_system' => true,
                'is_active' => true,
            ]);

        $updateResponse->assertOk()
            ->assertJsonPath('data.name', 'Account & Billing')
            ->assertJsonPath('data.code', $generatedCode)
            ->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.sort_order', 5);

        // Toggle inactive & active
        $this->actingAs($this->authorizedUser)
            ->patchJson(route('settings.ticket-categories.toggleStatus'), ['id' => $category->id])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('is_active', false);

        // Filter by is_active=0 and search
        $this->actingAs($this->authorizedUser)
            ->getJson(route('settings.ticket-categories.index', [
                'search' => 'Account',
                'is_active' => '0',
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $category->id);

        // Toggle back to active
        $this->actingAs($this->authorizedUser)
            ->patchJson(route('settings.ticket-categories.toggleStatus'), ['id' => $category->id])
            ->assertOk()
            ->assertJsonPath('is_active', true);

        // Soft-delete custom category
        $this->actingAs($this->authorizedUser)
            ->deleteJson(route('settings.ticket-categories.destroy', $category))
            ->assertOk()
            ->assertJsonPath('status', true);

        $this->assertSoftDeleted('ticket_categories', ['id' => $category->id]);

        // Allow reuse of soft-deleted name (and generate a new unique code)
        $reuseResponse = $this->actingAs($this->authorizedUser)
            ->postJson(route('settings.ticket-categories.store'), [
                'name' => 'Account & Billing',
                'sort_order' => 6,
            ]);

        $reuseResponse->assertOk();
        $this->assertNotSame($generatedCode, $reuseResponse->json('data.code'));
    }

    public function test_default_and_system_record_protections_are_enforced(): void
    {
        $this->seed(TicketCategorySeeder::class);

        $defaultSystem = TicketCategory::where('is_default', true)->firstOrFail();
        $optionalActive = TicketCategory::where('is_system', false)->where('is_active', true)->firstOrFail();
        $optionalInactive = TicketCategory::create([
            'name' => 'Inactive Optional',
            'color' => '#94A3B8',
            'sort_order' => 10,
            'is_default' => false,
            'is_system' => false,
            'is_active' => false,
        ]);

        // Cannot delete or deactivate system/default category
        $this->actingAs($this->authorizedUser)
            ->deleteJson(route('settings.ticket-categories.destroy', $defaultSystem))
            ->assertUnprocessable();

        $this->actingAs($this->authorizedUser)
            ->patchJson(route('settings.ticket-categories.toggleStatus'), ['id' => $defaultSystem->id])
            ->assertUnprocessable();

        // Cannot directly unset default without replacement
        $this->actingAs($this->authorizedUser)
            ->putJson(route('settings.ticket-categories.update', $defaultSystem), [
                'name' => $defaultSystem->name,
                'color' => $defaultSystem->color,
                'sort_order' => $defaultSystem->sort_order,
                'is_default' => false,
                'is_active' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_default']);

        // Cannot select inactive category as default
        $this->actingAs($this->authorizedUser)
            ->putJson(route('settings.ticket-categories.update', $optionalInactive), [
                'name' => $optionalInactive->name,
                'color' => $optionalInactive->color,
                'sort_order' => $optionalInactive->sort_order,
                'is_default' => true,
                'is_active' => false,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_default']);

        // Permitted system record update (name, color, sort_order)
        $this->actingAs($this->authorizedUser)
            ->putJson(route('settings.ticket-categories.update', $defaultSystem), [
                'name' => 'General Support',
                'color' => '#1E293B',
                'sort_order' => 2,
                'is_default' => true,
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'General Support')
            ->assertJsonPath('data.code', $defaultSystem->code);

        // Switch default to optionalActive
        $this->actingAs($this->authorizedUser)
            ->putJson(route('settings.ticket-categories.update', $optionalActive), [
                'name' => $optionalActive->name,
                'color' => $optionalActive->color,
                'sort_order' => $optionalActive->sort_order,
                'is_default' => true,
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->assertFalse($defaultSystem->fresh()->is_default);
        $this->assertSame(1, TicketCategory::where('is_default', true)->count());

        // Cannot delete or deactivate current default even when non-system
        $this->actingAs($this->authorizedUser)
            ->deleteJson(route('settings.ticket-categories.destroy', $optionalActive))
            ->assertUnprocessable();

        $this->actingAs($this->authorizedUser)
            ->patchJson(route('settings.ticket-categories.toggleStatus'), ['id' => $optionalActive->id])
            ->assertUnprocessable();
    }

    public function test_seeder_is_idempotent_preserves_customisations_and_handles_collisions(): void
    {
        // Pre-existing custom record occupying reserved code 100001
        $unrelated = TicketCategory::create([
            'name' => 'Unrelated Custom',
            'code' => '100001',
            'color' => '#000000',
            'sort_order' => 99,
            'is_default' => false,
            'is_system' => false,
            'is_active' => true,
        ]);

        $this->seed(TicketCategorySeeder::class);

        // Unrelated record was not overwritten
        $this->assertSame('Unrelated Custom', $unrelated->fresh()->name);
        $this->assertFalse($unrelated->fresh()->is_system);

        // System category General Enquiry was still created with a safe non-reserved code
        $systemCat = TicketCategory::where('is_system', true)->where('name', 'General Enquiry')->first();
        $this->assertNotNull($systemCat);
        $this->assertTrue($systemCat->is_default);
        $this->assertSame(1, TicketCategory::where('is_default', true)->count());

        // Customise a seeded optional category and soft-delete another
        $bugReport = TicketCategory::where('name', 'Bug Report')->firstOrFail();
        $bugReport->update(['name' => 'Defect Report', 'color' => '#111111']);

        $changeRequest = TicketCategory::where('name', 'Change Request')->firstOrFail();
        $changeRequest->delete();

        $countBefore = TicketCategory::withTrashed()->count();

        // Re-run seeder
        $this->seed(TicketCategorySeeder::class);

        $this->assertSame($countBefore, TicketCategory::withTrashed()->count());
        $this->assertSame('Defect Report', $bugReport->fresh()->name);
        $this->assertSame('#111111', $bugReport->fresh()->color);
        $this->assertSoftDeleted('ticket_categories', ['id' => $changeRequest->id]);
    }

    public function test_edit_only_user_cannot_change_is_active_via_update_endpoint(): void
    {
        $editOnlyUser = User::factory()->create();
        $editOnlyUser->givePermissionTo(['ticket_settings.edit']);

        $category = TicketCategory::create([
            'name' => 'Edit Only Category',
            'color' => '#3B82F6',
            'sort_order' => 1,
            'is_default' => false,
            'is_system' => false,
            'is_active' => true,
        ]);

        // Changing is_active without ticket_settings.status_change is forbidden
        $this->actingAs($editOnlyUser)
            ->putJson(route('settings.ticket-categories.update', $category), [
                'name' => 'Edit Only Category',
                'sort_order' => 1,
                'is_active' => false,
            ])
            ->assertForbidden();

        $this->assertTrue($category->fresh()->is_active);

        // Updating name without changing is_active succeeds
        $this->actingAs($editOnlyUser)
            ->putJson(route('settings.ticket-categories.update', $category), [
                'name' => 'Updated Category Name',
                'sort_order' => 2,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Category Name');
    }

    public function test_ticket_category_views_and_settings_menu_render_with_permissions(): void
    {
        $this->withoutVite();
        $this->seed(TicketCategorySeeder::class);

        $category = TicketCategory::where('is_system', false)->firstOrFail();

        // Settings menu visibility
        $this->actingAs($this->authorizedUser)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Ticket Settings')
            ->assertSee(route('settings.ticket-categories.index'));

        $this->actingAs($this->unauthorizedUser)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertDontSee('Ticket Settings');

        // Index, create, edit HTML rendering
        $this->actingAs($this->authorizedUser)
            ->get(route('settings.ticket-categories.index'))
            ->assertOk()
            ->assertSee('Ticket Categories')
            ->assertSee('General Enquiry')
            ->assertSee('System')
            ->assertSee('Default');

        $this->actingAs($this->authorizedUser)
            ->get(route('settings.ticket-categories.create'))
            ->assertOk()
            ->assertSee('Add Ticket Category');

        $this->actingAs($this->authorizedUser)
            ->get(route('settings.ticket-categories.edit', $category))
            ->assertOk()
            ->assertSee('Edit Ticket Category')
            ->assertSee($category->name);
    }
}
