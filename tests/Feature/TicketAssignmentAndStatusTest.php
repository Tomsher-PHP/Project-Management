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
use App\Services\CustomerPortal\TicketService as CustomerPortalTicketService;
use App\Services\TicketService;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TicketAssignmentAndStatusTest extends TestCase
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
    protected Project $projectA;
    protected Project $projectB;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'ticket.view_all',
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
        $this->openStatus = TicketStatus::query()->active()->default()->ofType(TicketStatus::TYPE_OPEN)->firstOrFail();
        $this->inProgressStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_IN_PROGRESS)->firstOrFail();
        $this->awaitingCustomerStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_AWAITING_CUSTOMER)->firstOrFail();
        $this->onHoldStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_ON_HOLD)->firstOrFail();
        $this->resolvedStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_RESOLVED)->firstOrFail();
        $this->closedStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_CLOSED)->firstOrFail();
        $this->cancelledStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_CANCELLED)->firstOrFail();

        $this->projectOpenStatus = ProjectStatus::firstOrCreate(
            ['name' => 'J14 Test Open Status'],
            ['code' => '997001', 'color' => '#3B82F6', 'type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true, 'is_completed' => false]
        );
        $this->projectArchivedStatus = ProjectStatus::firstOrCreate(
            ['name' => 'J14 Test Archived Status'],
            ['code' => '997002', 'color' => '#64748B', 'type' => ProjectStatus::TYPE_ARCHIVED, 'sort_order' => 2, 'is_active' => true, 'is_completed' => false]
        );

        $this->customerA = Customer::create([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'J14 Customer Alpha',
            'email' => 'j14alpha@example.com',
            'username' => 'j14_alpha',
            'password' => Hash::make('SecretPass123!'),
            'password_set_at' => now(),
            'is_active' => true,
            'login_enabled' => true,
        ]);

        $this->projectA = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'J14 Project Alpha',
            'customer_id' => $this->customerA->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);

        $this->projectB = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'J14 Project Beta',
            'customer_id' => $this->customerA->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);
    }

    protected function makeEmployee(array $permissions = [], bool $active = true): User
    {
        $user = User::factory()->create([
            'is_super_admin' => false,
            'is_active' => $active,
            'delete_status' => 0,
        ]);

        if (! empty($permissions)) {
            $user->givePermissionTo($permissions);
        }

        return $user;
    }

    public function test_manual_assignment_reassignment_unassignment_and_eligibility(): void
    {
        $editor = $this->makeEmployee(['ticket.view_all', 'ticket.edit', 'project.view_all_projects']);
        $viewOnly = $this->makeEmployee(['ticket.view_all', 'project.view_all_projects']);

        $memberA = $this->makeEmployee(['ticket.view']);
        $memberB = $this->makeEmployee(['ticket.view']);
        $memberNoTicketView = $this->makeEmployee([]);
        $inactiveMember = $this->makeEmployee(['ticket.view'], false);
        $removedMember = $this->makeEmployee(['ticket.view']);
        $outsideProjectMember = $this->makeEmployee(['ticket.view', 'project.view_all_projects']);

        ProjectMember::create(['project_id' => $this->projectA->id, 'user_id' => $memberA->id, 'project_role' => 'member', 'is_active' => true]);
        ProjectMember::create(['project_id' => $this->projectA->id, 'user_id' => $memberB->id, 'project_role' => 'qa', 'is_active' => true]);
        ProjectMember::create(['project_id' => $this->projectA->id, 'user_id' => $memberNoTicketView->id, 'project_role' => 'member', 'is_active' => true]);
        ProjectMember::create(['project_id' => $this->projectA->id, 'user_id' => $inactiveMember->id, 'project_role' => 'member', 'is_active' => true]);
        ProjectMember::create(['project_id' => $this->projectA->id, 'user_id' => $removedMember->id, 'project_role' => 'member', 'is_active' => false]);
        ProjectMember::create(['project_id' => $this->projectB->id, 'user_id' => $outsideProjectMember->id, 'project_role' => 'member', 'is_active' => true]);

        $ticket = app(TicketService::class)->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Assignment Test Ticket',
            'description' => '<p>Body</p>',
        ]);
        $this->assertNull($ticket->assigned_to);

        // View-only cannot fetch options or assign
        $this->actingAs($viewOnly)->getJson(route('tickets.assignment.options', $ticket->id))->assertForbidden();
        $this->actingAs($viewOnly)->patchJson(route('tickets.assignment.update', $ticket->id), ['assigned_to' => $memberA->id])->assertForbidden();

        // Eligible options include only memberA and memberB
        $opts = $this->actingAs($editor)->getJson(route('tickets.assignment.options', $ticket->id))->assertOk();
        $eligibleIds = collect($opts->json('data.eligible_assignees'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$memberA->id, $memberB->id], $eligibleIds);

        // Ineligible employees rejected
        foreach ([$memberNoTicketView->id, $inactiveMember->id, $removedMember->id, $outsideProjectMember->id] as $badId) {
            $this->actingAs($editor)
                ->patchJson(route('tickets.assignment.update', $ticket->id), ['assigned_to' => $badId])
                ->assertUnprocessable();
        }

        $origPublicAt = $ticket->last_public_activity_at;

        // 1. Assign to memberA
        $this->actingAs($editor)
            ->patchJson(route('tickets.assignment.update', $ticket->id), ['assigned_to' => $memberA->id])
            ->assertOk()
            ->assertJsonPath('data.changed', true);

        $ticket->refresh();
        $this->assertSame($memberA->id, $ticket->assigned_to);
        $this->assertEquals($origPublicAt->timestamp, $ticket->last_public_activity_at->timestamp);
        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivity::ACTION_ASSIGNED,
            'is_internal' => true,
        ]);

        // Unchanged assignment is a no-op
        $countBeforeNoOp = TicketActivity::query()->where('ticket_id', $ticket->id)->count();
        $this->actingAs($editor)
            ->patchJson(route('tickets.assignment.update', $ticket->id), ['assigned_to' => $memberA->id])
            ->assertOk()
            ->assertJsonPath('data.changed', false);
        $this->assertSame($countBeforeNoOp, TicketActivity::query()->where('ticket_id', $ticket->id)->count());

        // 2. Reassign to memberB
        $this->actingAs($editor)
            ->patchJson(route('tickets.assignment.update', $ticket->id), ['assigned_to' => $memberB->id])
            ->assertOk()
            ->assertJsonPath('data.changed', true);
        $this->assertSame($memberB->id, $ticket->fresh()->assigned_to);
        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivity::ACTION_REASSIGNED,
            'is_internal' => true,
        ]);

        // 3. Unassign
        $this->actingAs($editor)
            ->patchJson(route('tickets.assignment.update', $ticket->id), ['assigned_to' => null])
            ->assertOk()
            ->assertJsonPath('data.changed', true);
        $this->assertNull($ticket->fresh()->assigned_to);
        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivity::ACTION_UNASSIGNED,
            'is_internal' => true,
        ]);

        // Assignment activities never exposed in Customer Portal
        $cpActions = collect(app(CustomerPortalTicketService::class)->getTicketDetails($this->customerA, $ticket->id)['activities'])
            ->pluck('action')->all();
        $this->assertNotContains(TicketActivity::ACTION_ASSIGNED, $cpActions);
        $this->assertNotContains(TicketActivity::ACTION_REASSIGNED, $cpActions);
        $this->assertNotContains(TicketActivity::ACTION_UNASSIGNED, $cpActions);

        // Resolved ticket assignment allowed; Closed & Cancelled rejected
        $ticket->status_id = $this->resolvedStatus->id;
        $ticket->save();
        $this->actingAs($editor)
            ->patchJson(route('tickets.assignment.update', $ticket->id), ['assigned_to' => $memberA->id])
            ->assertOk();

        foreach ([$this->closedStatus, $this->cancelledStatus] as $terminal) {
            $ticket->status_id = $terminal->id;
            $ticket->save();
            $this->actingAs($editor)
                ->patchJson(route('tickets.assignment.update', $ticket->id), ['assigned_to' => $memberB->id])
                ->assertForbidden();
        }
    }

    public function test_administrator_status_transition_matrix_and_custom_statuses(): void
    {
        $editor = $this->makeEmployee(['ticket.view_all', 'ticket.edit', 'project.view_all_projects']);
        $viewOnly = $this->makeEmployee(['ticket.view_all', 'project.view_all_projects']);

        $customOpen = TicketStatus::create([
            'name' => 'J14 Triage Open',
            'type' => TicketStatus::TYPE_OPEN,
            'color' => '#22C55E',
            'sort_order' => 2,
            'is_default' => false,
            'is_system' => false,
            'is_active' => true,
        ]);

        $inactiveInProgress = TicketStatus::create([
            'name' => 'J14 Inactive In Progress',
            'type' => TicketStatus::TYPE_IN_PROGRESS,
            'color' => '#3B82F6',
            'sort_order' => 99,
            'is_default' => false,
            'is_system' => false,
            'is_active' => false,
        ]);

        $ticket = app(TicketService::class)->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Status Matrix Ticket',
            'description' => '<p>Body</p>',
        ]);

        // View-only forbidden
        $this->actingAs($viewOnly)->getJson(route('tickets.status.options', $ticket->id))->assertForbidden();
        $this->actingAs($viewOnly)->patchJson(route('tickets.status.update', $ticket->id), ['status_id' => $this->inProgressStatus->id])->assertForbidden();

        // Direct closure from Open is rejected
        $this->actingAs($editor)
            ->patchJson(route('tickets.status.update', $ticket->id), ['status_id' => $this->closedStatus->id])
            ->assertUnprocessable();

        // Inactive target status rejected
        $this->actingAs($editor)
            ->patchJson(route('tickets.status.update', $ticket->id), ['status_id' => $inactiveInProgress->id])
            ->assertUnprocessable();

        // Same-type custom status switch (open -> customOpen) preserves lifecycle timestamps
        $this->actingAs($editor)
            ->patchJson(route('tickets.status.update', $ticket->id), ['status_id' => $customOpen->id])
            ->assertOk()
            ->assertJsonPath('data.changed', true);
        $this->assertSame($customOpen->id, $ticket->fresh()->status_id);

        // Same status ID is a no-op
        $actCount = TicketActivity::query()->where('ticket_id', $ticket->id)->count();
        $this->actingAs($editor)
            ->patchJson(route('tickets.status.update', $ticket->id), ['status_id' => $customOpen->id])
            ->assertOk()
            ->assertJsonPath('data.changed', false);
        $this->assertSame($actCount, TicketActivity::query()->where('ticket_id', $ticket->id)->count());

        // Open -> In Progress -> Awaiting Customer -> On Hold -> Resolved
        foreach ([$this->inProgressStatus, $this->awaitingCustomerStatus, $this->onHoldStatus] as $next) {
            $this->actingAs($editor)
                ->patchJson(route('tickets.status.update', $ticket->id), ['status_id' => $next->id])
                ->assertOk();
            $this->assertSame($next->id, $ticket->fresh()->status_id);
        }

        // Resolve ticket
        $this->actingAs($editor)
            ->patchJson(route('tickets.status.update', $ticket->id), ['status_id' => $this->resolvedStatus->id])
            ->assertOk();

        $ticket->refresh();
        $this->assertSame($this->resolvedStatus->id, $ticket->status_id);
        $this->assertNotNull($ticket->resolved_at);
        $this->assertNull($ticket->first_staff_response_at);
        $resolvedAt = $ticket->resolved_at;

        // Close resolved ticket by staff
        $this->actingAs($editor)
            ->patchJson(route('tickets.status.update', $ticket->id), ['status_id' => $this->closedStatus->id])
            ->assertOk();

        $ticket->refresh();
        $this->assertSame($this->closedStatus->id, $ticket->status_id);
        $this->assertNotNull($ticket->closed_at);
        $this->assertEquals($resolvedAt->timestamp, $ticket->resolved_at->timestamp);

        // Closed cannot reopen directly to In Progress
        $this->actingAs($editor)
            ->patchJson(route('tickets.status.update', $ticket->id), [
                'status_id' => $this->inProgressStatus->id,
                'reason' => 'Trying invalid reopen',
            ])
            ->assertUnprocessable();

        // Closed -> Open requires reason and clears resolved_at / closed_at
        $this->actingAs($editor)
            ->patchJson(route('tickets.status.update', $ticket->id), ['status_id' => $this->openStatus->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->actingAs($editor)
            ->patchJson(route('tickets.status.update', $ticket->id), [
                'status_id' => $this->openStatus->id,
                'reason' => 'Internal QA found edge case',
            ])
            ->assertOk();

        $ticket->refresh();
        $this->assertSame($this->openStatus->id, $ticket->status_id);
        $this->assertNull($ticket->resolved_at);
        $this->assertNull($ticket->closed_at);

        // Customer Portal activity must NOT expose private internal_reason
        $cpDetails = app(CustomerPortalTicketService::class)->getTicketDetails($this->customerA, $ticket->id);
        $cpJson = json_encode($cpDetails['activities']);
        $this->assertStringNotContainsString('Internal QA found edge case', (string) $cpJson);
    }

    public function test_administrator_cancellation_workflow_and_terminal_protection(): void
    {
        $editor = $this->makeEmployee(['ticket.view_all', 'ticket.edit', 'project.view_all_projects']);
        $ticket = app(TicketService::class)->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Admin Cancel Ticket',
            'description' => '<p>Body</p>',
        ]);

        // Even after being read by internal team, staff can cancel (unlike customer)
        $ticket->is_read = true;
        $ticket->read_at = now()->utc();
        $ticket->save();

        // Cancellation requires reason
        $this->actingAs($editor)
            ->patchJson(route('tickets.status.update', $ticket->id), ['status_id' => $this->cancelledStatus->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->actingAs($editor)
            ->patchJson(route('tickets.status.update', $ticket->id), [
                'status_id' => $this->cancelledStatus->id,
                'reason' => 'Duplicate request confirmed with client',
            ])
            ->assertOk();

        $ticket->refresh();
        $this->assertNull($ticket->deleted_at);
        $this->assertSame($this->cancelledStatus->id, $ticket->status_id);
        $this->assertNotNull($ticket->cancelled_at);

        // Cancelled is terminal: status options forbidden & reopening rejected
        $this->actingAs($editor)->getJson(route('tickets.status.options', $ticket->id))->assertForbidden();
        $this->actingAs($editor)
            ->patchJson(route('tickets.status.update', $ticket->id), [
                'status_id' => $this->openStatus->id,
                'reason' => 'Cannot reopen',
            ])
            ->assertUnprocessable();
    }
}
