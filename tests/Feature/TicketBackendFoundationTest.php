<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketCategory;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\TicketCategoryService;
use App\Services\TicketService;
use App\Services\TicketStatusService;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TicketBackendFoundationTest extends TestCase
{
    use DatabaseTransactions;

    protected TicketCategory $defaultCategory;
    protected TicketCategory $otherCategory;
    protected TicketStatus $openStatus;
    protected TicketStatus $inProgressStatus;
    protected ProjectStatus $projectOpenStatus;
    protected ProjectStatus $projectCompletedStatus;
    protected ProjectStatus $projectArchivedStatus;
    protected Customer $activeCustomer;
    protected Customer $inactiveCustomer;
    protected Project $eligibleProject;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'ticket.view',
            'ticket.create',
            'ticket.edit',
            'ticket.reply',
            'project.view_all_projects',
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketStatusSeeder::class);

        $this->defaultCategory = TicketCategory::query()->active()->default()->firstOrFail();
        $this->otherCategory = TicketCategory::query()
            ->active()
            ->whereKeyNot($this->defaultCategory->getKey())
            ->firstOrFail();

        $this->openStatus = TicketStatus::query()
            ->active()
            ->default()
            ->ofType(TicketStatus::TYPE_OPEN)
            ->firstOrFail();

        $this->inProgressStatus = TicketStatus::query()
            ->active()
            ->ofType(TicketStatus::TYPE_IN_PROGRESS)
            ->firstOrFail();

        $this->projectOpenStatus = ProjectStatus::firstOrCreate(
            ['name' => 'Test Open Status'],
            ['code' => '990001', 'color' => '#3B82F6', 'type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true, 'is_completed' => false]
        );

        $this->projectCompletedStatus = ProjectStatus::firstOrCreate(
            ['name' => 'Test Completed Status'],
            ['code' => '990002', 'color' => '#22C55E', 'type' => ProjectStatus::TYPE_COMPLETED, 'sort_order' => 2, 'is_active' => true, 'is_completed' => true]
        );

        $this->projectArchivedStatus = ProjectStatus::firstOrCreate(
            ['name' => 'Test Archived Status'],
            ['code' => '990003', 'color' => '#EF4444', 'type' => ProjectStatus::TYPE_ARCHIVED, 'sort_order' => 3, 'is_active' => true, 'is_completed' => false]
        );

        $this->activeCustomer = Customer::create([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'Acme Customer',
            'email' => 'acme@example.com',
            'is_active' => true,
        ]);

        $this->inactiveCustomer = Customer::create([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'Inactive Customer',
            'email' => 'inactive-cust@example.com',
            'is_active' => false,
        ]);

        $this->eligibleProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Acme Portal Project',
            'customer_id' => $this->activeCustomer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);
    }

    protected function makeEmployee(array $permissions = [], bool $isActive = true, bool $isSuperAdmin = false): User
    {
        $user = User::factory()->create([
            'is_active' => $isActive,
            'is_super_admin' => $isSuperAdmin,
        ]);

        if (! empty($permissions)) {
            $user->givePermissionTo($permissions);
        }

        return $user;
    }

    protected function addMember(Project $project, User $user, string $role = 'member', bool $isActive = true, bool $removed = false): ProjectMember
    {
        return ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'project_role' => $role,
            'is_active' => $isActive,
            'removed_at' => $removed ? now() : null,
        ]);
    }

    public function test_unauthorized_users_are_rejected_for_ticket_endpoints(): void
    {
        $unauthorized = $this->makeEmployee();

        $this->actingAs($unauthorized)->getJson(route('tickets.index'))->assertForbidden();
        $this->actingAs($unauthorized)->postJson(route('tickets.store'), [
            'project_id' => $this->eligibleProject->id,
            'subject' => 'Test',
            'description' => '<p>Details</p>',
        ])->assertForbidden();

        $creator = $this->makeEmployee(['ticket.create', 'project.view_all_projects']);
        $ticket = app(TicketService::class)->create($creator, [
            'project_id' => $this->eligibleProject->id,
            'subject' => 'Auth Check Ticket',
            'description' => '<p>Details</p>',
        ]);

        $this->actingAs($unauthorized)->putJson(route('tickets.update', $ticket->id), [
            'subject' => 'Hacked',
        ])->assertForbidden();

        $onlyEdit = $this->makeEmployee(['ticket.edit']);
        $this->actingAs($onlyEdit)->putJson(route('tickets.update', $ticket->id), [
            'subject' => 'No Access',
        ])->assertNotFound();
    }

    public function test_access_control_rules_for_members_removed_members_inactive_users_and_view_all(): void
    {
        $admin = $this->makeEmployee([], true, true);
        $member = $this->makeEmployee(['ticket.view']);
        $removedMember = $this->makeEmployee(['ticket.view']);
        $inactiveMember = $this->makeEmployee(['ticket.view'], false);
        $unrelated = $this->makeEmployee(['ticket.view']);
        $viewAll = $this->makeEmployee(['ticket.view', 'project.view_all_projects']);

        $this->addMember($this->eligibleProject, $member, 'member', true, false);
        $this->addMember($this->eligibleProject, $removedMember, 'member', false, true);
        $this->addMember($this->eligibleProject, $inactiveMember, 'member', true, false);

        $ticket = app(TicketService::class)->create($admin, [
            'project_id' => $this->eligibleProject->id,
            'subject' => 'Visible Ticket',
            'description' => '<p>Visible description</p>',
        ]);

        // System project ticket should never appear in standard accessible listing
        $systemProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'System Misc',
            'customer_id' => $this->activeCustomer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);
        $systemProject->is_system = true;
        $systemProject->save();

        $sysTicket = new Ticket();
        $sysTicket->ticket_number = 'TKT-999999';
        $sysTicket->customer_id = $this->activeCustomer->id;
        $sysTicket->project_id = $systemProject->id;
        $sysTicket->category_id = $this->defaultCategory->id;
        $sysTicket->status_id = $this->openStatus->id;
        $sysTicket->subject = 'System Ticket';
        $sysTicket->description = '<p>System</p>';
        $sysTicket->priority = Ticket::PRIORITY_MEDIUM;
        $sysTicket->created_by_type = User::class;
        $sysTicket->created_by_id = $admin->id;
        $sysTicket->last_public_activity_at = now();
        $sysTicket->last_internal_activity_at = now();
        $sysTicket->save();

        $this->assertTrue(Ticket::accessibleBy($member)->whereKey($ticket->id)->exists());
        $this->assertFalse(Ticket::accessibleBy($removedMember)->whereKey($ticket->id)->exists());
        $this->assertFalse(Ticket::accessibleBy($inactiveMember)->whereKey($ticket->id)->exists());
        $this->assertFalse(Ticket::accessibleBy($unrelated)->whereKey($ticket->id)->exists());
        $this->assertTrue(Ticket::accessibleBy($viewAll)->whereKey($ticket->id)->exists());
        $this->assertFalse(Ticket::accessibleBy($viewAll)->whereKey($sysTicket->id)->exists());

        // Soft-deleted ticket excluded
        $ticket->delete();
        $this->assertFalse(Ticket::accessibleBy($viewAll)->whereKey($ticket->id)->exists());
    }

    public function test_ticket_creation_defaults_sanitization_number_format_and_protected_fields(): void
    {
        $creator = $this->makeEmployee(['ticket.view', 'ticket.create', 'project.view_all_projects']);

        $response = $this->actingAs($creator)->postJson(route('tickets.store'), [
            'project_id' => $this->eligibleProject->id,
            'subject' => '  Login issue on portal  ',
            'description' => '<p>Cannot sign in</p><script>alert(1)</script>',
            // Attempted protected field injection
            'ticket_number' => 'TKT-HACKED',
            'customer_id' => $this->inactiveCustomer->id,
            'status_id' => $this->inProgressStatus->id,
            'assigned_to' => $creator->id,
        ]);

        $response->assertCreated();
        $ticketId = $response->json('data.id');
        $ticket = Ticket::findOrFail($ticketId);

        $this->assertSame(sprintf('TKT-%06d', $ticketId), $ticket->ticket_number);
        $this->assertSame($this->activeCustomer->id, $ticket->customer_id);
        $this->assertSame($this->defaultCategory->id, $ticket->category_id);
        $this->assertSame($this->openStatus->id, $ticket->status_id);
        $this->assertSame(Ticket::PRIORITY_MEDIUM, $ticket->priority);
        $this->assertSame('Login issue on portal', $ticket->subject);
        $this->assertStringNotContainsString('<script>', $ticket->description);
        $this->assertNull($ticket->assigned_to);
        $this->assertSame(User::class, $ticket->created_by_type);
        $this->assertSame($creator->id, $ticket->created_by_id);
        $this->assertFalse($ticket->is_read);

        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivity::ACTION_CREATED,
            'is_internal' => 0,
        ]);
    }

    public function test_project_and_customer_eligibility_rules_for_ticket_creation(): void
    {
        $creator = $this->makeEmployee(['ticket.create', 'project.view_all_projects']);

        // Completed project is eligible
        $completedProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Completed Project',
            'customer_id' => $this->activeCustomer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectCompletedStatus->id,
            'is_active' => true,
        ]);

        $this->actingAs($creator)->postJson(route('tickets.store'), [
            'project_id' => $completedProject->id,
            'subject' => 'Post-launch support',
            'description' => '<p>Need help</p>',
            'priority' => Ticket::PRIORITY_HIGH,
        ])->assertCreated();

        // Archived/cancelled project rejected
        $archivedProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Archived Project',
            'customer_id' => $this->activeCustomer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectArchivedStatus->id,
            'is_active' => true,
        ]);

        $this->actingAs($creator)->postJson(route('tickets.store'), [
            'project_id' => $archivedProject->id,
            'subject' => 'Should fail',
            'description' => '<p>Should fail</p>',
        ])->assertUnprocessable();

        // Inactive customer rejected
        $inactiveCustProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Inactive Cust Project',
            'customer_id' => $this->inactiveCustomer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);

        $this->actingAs($creator)->postJson(route('tickets.store'), [
            'project_id' => $inactiveCustProject->id,
            'subject' => 'Should fail',
            'description' => '<p>Should fail</p>',
        ])->assertUnprocessable();

        // Invalid priority rejected
        $this->actingAs($creator)->postJson(route('tickets.store'), [
            'project_id' => $this->eligibleProject->id,
            'subject' => 'Invalid Priority',
            'description' => '<p>Details</p>',
            'priority' => 'critical_invalid',
        ])->assertUnprocessable();
    }

    public function test_automatic_initial_assignment_priority_order(): void
    {
        $creator = $this->makeEmployee(['ticket.create', 'project.view_all_projects']);

        $leader = $this->makeEmployee(['ticket.view']);
        $coordinator = $this->makeEmployee(['ticket.view']);
        $manager = $this->makeEmployee(['ticket.view']);

        // Only manager
        $this->addMember($this->eligibleProject, $manager, 'manager');
        $t1 = app(TicketService::class)->create($creator, [
            'project_id' => $this->eligibleProject->id,
            'subject' => 'Manager Fallback',
            'description' => '<p>Body</p>',
        ]);
        $this->assertSame($manager->id, $t1->assigned_to);

        // Coordinator takes precedence over manager
        $this->addMember($this->eligibleProject, $coordinator, 'coordinator');
        $t2 = app(TicketService::class)->create($creator, [
            'project_id' => $this->eligibleProject->id,
            'subject' => 'Coordinator Fallback',
            'description' => '<p>Body</p>',
        ]);
        $this->assertSame($coordinator->id, $t2->assigned_to);

        // Team leader takes precedence over coordinator and manager
        $this->addMember($this->eligibleProject, $leader, 'team_leader');
        $t3 = app(TicketService::class)->create($creator, [
            'project_id' => $this->eligibleProject->id,
            'subject' => 'Leader Priority',
            'description' => '<p>Body</p>',
        ]);
        $this->assertSame($leader->id, $t3->assigned_to);

        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $t3->id,
            'action' => TicketActivity::ACTION_ASSIGNED,
            'is_internal' => 1,
        ]);
    }

    public function test_metadata_update_and_activity_recording(): void
    {
        $editor = $this->makeEmployee(['ticket.view', 'ticket.edit', 'project.view_all_projects']);
        $ticket = app(TicketService::class)->create($editor, [
            'project_id' => $this->eligibleProject->id,
            'subject' => 'Initial Subject',
            'description' => '<p>Initial body</p>',
        ]);

        $initialActivityCount = $ticket->activities()->count();

        // Unchanged values must not record new activities
        $this->actingAs($editor)->putJson(route('tickets.update', $ticket->id), [
            'subject' => 'Initial Subject',
            'category_id' => $this->defaultCategory->id,
            'priority' => Ticket::PRIORITY_MEDIUM,
        ])->assertOk();
        $this->assertSame($initialActivityCount, $ticket->activities()->count());

        // Actual changes record individual activities and ignore protected fields
        $this->actingAs($editor)->putJson(route('tickets.update', $ticket->id), [
            'subject' => 'Updated Subject',
            'category_id' => $this->otherCategory->id,
            'priority' => Ticket::PRIORITY_URGENT,
            'ticket_number' => 'TKT-000000',
            'status_id' => $this->inProgressStatus->id,
        ])->assertOk();

        $ticket->refresh();
        $this->assertSame('Updated Subject', $ticket->subject);
        $this->assertSame($this->otherCategory->id, $ticket->category_id);
        $this->assertSame(Ticket::PRIORITY_URGENT, $ticket->priority);
        $this->assertSame($this->openStatus->id, $ticket->status_id);
        $this->assertSame(sprintf('TKT-%06d', $ticket->id), $ticket->ticket_number);

        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $ticket->id, 'action' => TicketActivity::ACTION_UPDATED]);
        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $ticket->id, 'action' => TicketActivity::ACTION_CATEGORY_CHANGED]);
        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $ticket->id, 'action' => TicketActivity::ACTION_PRIORITY_CHANGED]);
    }

    public function test_ticket_settings_dependency_protection(): void
    {
        $creator = $this->makeEmployee(['ticket.create', 'project.view_all_projects']);
        $customCategory = TicketCategory::create(['name' => 'Custom Used Cat', 'sort_order' => 99, 'is_active' => true]);
        $customStatus = TicketStatus::create(['name' => 'Custom Used Status', 'type' => TicketStatus::TYPE_IN_PROGRESS, 'sort_order' => 99, 'is_active' => true]);

        $ticket = app(TicketService::class)->create($creator, [
            'project_id' => $this->eligibleProject->id,
            'category_id' => $customCategory->id,
            'subject' => 'Settings Dependency',
            'description' => '<p>Body</p>',
        ]);

        // Attach custom status directly to test status protection
        $ticket->status_id = $customStatus->id;
        $ticket->save();
        $ticket->delete(); // Soft-delete ticket to verify withTrashed() dependency check

        $this->expectException(ValidationException::class);
        app(TicketCategoryService::class)->delete($customCategory);
    }

    public function test_ticket_status_dependency_protection(): void
    {
        $creator = $this->makeEmployee(['ticket.create', 'project.view_all_projects']);
        $customStatus = TicketStatus::create(['name' => 'Custom Used Status 2', 'type' => TicketStatus::TYPE_IN_PROGRESS, 'sort_order' => 100, 'is_active' => true]);

        $ticket = app(TicketService::class)->create($creator, [
            'project_id' => $this->eligibleProject->id,
            'subject' => 'Status Dependency',
            'description' => '<p>Body</p>',
        ]);
        $ticket->status_id = $customStatus->id;
        $ticket->save();
        $ticket->delete();

        $statusService = app(TicketStatusService::class);

        try {
            $statusService->delete($customStatus);
            $this->fail('Expected ValidationException when deleting a status used by a ticket.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('record', $e->errors());
        }

        try {
            $statusService->update($customStatus, [
                'name' => 'Custom Used Status 2',
                'type' => TicketStatus::TYPE_ON_HOLD,
                'sort_order' => 100,
            ]);
            $this->fail('Expected ValidationException when changing type of a status used by a ticket.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('type', $e->errors());
        }
    }
}
