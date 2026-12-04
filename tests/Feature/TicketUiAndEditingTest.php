<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketCategory;
use App\Models\TicketMessage;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\TicketService;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TicketUiAndEditingTest extends TestCase
{
    use DatabaseTransactions;

    protected TicketCategory $defaultCategory;
    protected TicketCategory $otherCategory;
    protected TicketStatus $openStatus;
    protected TicketStatus $inProgressStatus;
    protected ProjectStatus $projectOpenStatus;
    protected ProjectStatus $projectCompletedStatus;
    protected ProjectStatus $projectArchivedStatus;
    protected Customer $customerA;
    protected Customer $customerB;
    protected Project $projectA;
    protected Project $projectB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        foreach ([
            'ticket.view_all',
            'ticket.view',
            'ticket.create',
            'ticket.edit',
            'ticket.reply',
            'meeting.view',
            'project.view_all_projects',
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketStatusSeeder::class);

        $this->defaultCategory = TicketCategory::query()->active()->default()->firstOrFail();
        $this->otherCategory = TicketCategory::query()->active()->whereKeyNot($this->defaultCategory->id)->firstOrFail();
        $this->openStatus = TicketStatus::query()->active()->default()->ofType(TicketStatus::TYPE_OPEN)->firstOrFail();
        $this->inProgressStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_IN_PROGRESS)->firstOrFail();

        $this->projectOpenStatus = ProjectStatus::firstOrCreate(
            ['name' => 'J12 Test Open Status'],
            ['code' => '995001', 'color' => '#3B82F6', 'type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true, 'is_completed' => false]
        );
        $this->projectCompletedStatus = ProjectStatus::firstOrCreate(
            ['name' => 'J12 Test Completed Status'],
            ['code' => '995002', 'color' => '#22C55E', 'type' => ProjectStatus::TYPE_COMPLETED, 'sort_order' => 2, 'is_active' => true, 'is_completed' => true]
        );
        $this->projectArchivedStatus = ProjectStatus::firstOrCreate(
            ['name' => 'J12 Test Archived Status'],
            ['code' => '995003', 'color' => '#64748B', 'type' => ProjectStatus::TYPE_ARCHIVED, 'sort_order' => 3, 'is_active' => true, 'is_completed' => false]
        );

        $this->customerA = Customer::create([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'J12 Customer Alpha',
            'email' => 'j12alpha@example.com',
            'is_active' => true,
            'login_enabled' => true,
        ]);

        $this->customerB = Customer::create([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'J12 Customer Beta',
            'email' => 'j12beta@example.com',
            'is_active' => true,
            'login_enabled' => true,
        ]);

        $this->projectA = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'J12 Project Alpha',
            'customer_id' => $this->customerA->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);

        $this->projectB = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'J12 Project Beta',
            'customer_id' => $this->customerB->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);
    }

    protected function makeEmployee(array $permissions = [], bool $superAdmin = false, bool $active = true): User
    {
        $user = User::factory()->create([
            'is_super_admin' => $superAdmin,
            'is_active' => $active,
            'delete_status' => 0,
        ]);

        if (! empty($permissions)) {
            $user->givePermissionTo($permissions);
        }

        return $user;
    }

    public function test_permissions_and_project_access_enforcement(): void
    {
        $noPermUser = $this->makeEmployee([]);
        $viewOnlyUser = $this->makeEmployee(['ticket.view']);
        $inactiveUser = $this->makeEmployee(['ticket.view_all', 'ticket.view', 'project.view_all_projects'], false, false);
        $globalUser = $this->makeEmployee(['ticket.view_all', 'ticket.create', 'ticket.edit', 'project.view_all_projects']);

        ProjectMember::create([
            'project_id' => $this->projectA->id,
            'user_id' => $viewOnlyUser->id,
            'role' => 'member',
            'is_active' => true,
        ]);

        $removedMember = $this->makeEmployee(['ticket.view']);
        ProjectMember::create([
            'project_id' => $this->projectA->id,
            'user_id' => $removedMember->id,
            'role' => 'member',
            'is_active' => false,
        ]);

        $ticketA = app(TicketService::class)->create($globalUser, [
            'project_id' => $this->projectA->id,
            'subject' => 'Alpha ticket',
            'description' => '<p>Alpha body</p>',
        ]);
        $ticketB = app(TicketService::class)->create($globalUser, [
            'project_id' => $this->projectB->id,
            'subject' => 'Beta ticket',
            'description' => '<p>Beta body</p>',
        ]);

        $this->actingAs($noPermUser)->getJson(route('tickets.index'))->assertForbidden();
        $this->actingAs($inactiveUser)->get(route('tickets.index'))->assertOk()->assertDontSee('Alpha ticket');
        $this->actingAs($removedMember)->get(route('tickets.index'))->assertOk()->assertDontSee('Alpha ticket');

        $this->actingAs($viewOnlyUser)
            ->get(route('tickets.index'))
            ->assertOk()
            ->assertSee('Alpha ticket')
            ->assertDontSee('Beta ticket');

        $this->actingAs($viewOnlyUser)->getJson(route('tickets.create'))->assertForbidden();
        $this->actingAs($viewOnlyUser)->postJson(route('tickets.store'), [])->assertForbidden();
        $this->actingAs($viewOnlyUser)->getJson(route('tickets.edit', $ticketA->id))->assertForbidden();
        $this->actingAs($viewOnlyUser)->putJson(route('tickets.update', $ticketA->id), [])->assertForbidden();

        // Cross-project ticket edit rejected even with ticket.edit
        $scopedEditor = $this->makeEmployee(['ticket.view', 'ticket.edit']);
        ProjectMember::create([
            'project_id' => $this->projectA->id,
            'user_id' => $scopedEditor->id,
            'role' => 'member',
            'is_active' => true,
        ]);
        $this->actingAs($scopedEditor)->getJson(route('tickets.edit', $ticketB->id))->assertNotFound();
    }

    public function test_sidebar_menus_and_internal_unread_count_rules(): void
    {
        $user = $this->makeEmployee(['ticket.view_all', 'meeting.view', 'project.view_all_projects']);

        // 1. Customer-created unread ticket (counts as 1)
        $custTicketUnread = app(TicketService::class)->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Customer unread initial',
            'description' => '<p>Help</p>',
        ]);

        // Add an unread customer reply on the SAME ticket (ticket still counts only ONCE)
        TicketMessage::create([
            'ticket_id' => $custTicketUnread->id,
            'author_type' => Customer::class,
            'author_id' => $this->customerA->id,
            'message_type' => TicketMessage::TYPE_CUSTOMER_REPLY,
            'body' => '<p>Customer follow up</p>',
            'is_internal' => false,
            'is_read' => false,
        ]);

        // 2. Staff-created unread ticket (excluded from internal unread count)
        $staffTicket = app(TicketService::class)->create($user, [
            'project_id' => $this->projectA->id,
            'subject' => 'Staff created',
            'description' => '<p>Staff</p>',
        ]);

        // Staff reply & internal note on staffTicket (excluded)
        TicketMessage::create([
            'ticket_id' => $staffTicket->id,
            'author_type' => User::class,
            'author_id' => $user->id,
            'message_type' => TicketMessage::TYPE_STAFF_REPLY,
            'body' => '<p>Staff reply</p>',
            'is_internal' => false,
            'is_read' => false,
        ]);
        TicketMessage::create([
            'ticket_id' => $staffTicket->id,
            'author_type' => User::class,
            'author_id' => $user->id,
            'message_type' => TicketMessage::TYPE_INTERNAL_NOTE,
            'body' => '<p>Internal note</p>',
            'is_internal' => true,
            'is_read' => false,
        ]);

        // 3. Read customer ticket with 1 unread customer reply (counts as 1)
        $custReadWithReply = app(TicketService::class)->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Customer read with unread reply',
            'description' => '<p>Help 2</p>',
        ]);
        $custReadWithReply->is_read = true;
        $custReadWithReply->read_at = now()->utc();
        $custReadWithReply->save();
        TicketMessage::create([
            'ticket_id' => $custReadWithReply->id,
            'author_type' => Customer::class,
            'author_id' => $this->customerA->id,
            'message_type' => TicketMessage::TYPE_CUSTOMER_REPLY,
            'body' => '<p>Unread reply</p>',
            'is_internal' => false,
            'is_read' => false,
        ]);

        $this->assertSame(2, app(TicketService::class)->getInternalUnreadTicketCount($user));

        $response = $this->actingAs($user)->get(route('tickets.index'));
        $response->assertOk()
            ->assertSee('Tickets')
            ->assertSee('data-ticket-sidebar-unread-badge', false);

        // Listing must NOT mutate read flags
        $this->assertFalse($custTicketUnread->fresh()->is_read);

        // User with ticket.view_all only (without ticket.view) sees the side menu & unread badge
        $viewAllOnlyUser = $this->makeEmployee(['ticket.view_all']);
        $this->actingAs($viewAllOnlyUser)
            ->get(route('tickets.index'))
            ->assertOk()
            ->assertSee(route('tickets.index'), false)
            ->assertSee('data-ticket-sidebar-unread-badge', false);

        // Super admin sees the side menu & unread badge
        $superAdmin = $this->makeEmployee([], true, true);
        $this->actingAs($superAdmin)
            ->get(route('tickets.index'))
            ->assertOk()
            ->assertSee(route('tickets.index'), false)
            ->assertSee('data-ticket-sidebar-unread-badge', false);

        // User without ticket.view or ticket.view_all does NOT see the ticket side menu
        $noTicketAccessUser = $this->makeEmployee(['meeting.view']);
        $this->actingAs($noTicketAccessUser)
            ->get(route('meetings.index'))
            ->assertOk()
            ->assertDontSee(route('tickets.index'), false)
            ->assertDontSee('data-ticket-sidebar-unread-badge', false);
    }

    public function test_listing_summary_filters_sorting_and_pagination(): void
    {
        $user = $this->makeEmployee(['ticket.view_all', 'project.view_all_projects']);
        $service = app(TicketService::class);

        $t1 = $service->create($user, [
            'project_id' => $this->projectA->id,
            'subject' => 'Zebra urgent issue',
            'description' => '<p>One</p>',
            'priority' => Ticket::PRIORITY_URGENT,
        ]);
        $t2 = $service->create($this->customerB, [
            'project_id' => $this->projectB->id,
            'subject' => 'Apple low issue',
            'description' => '<p>Two</p>',
            'priority' => Ticket::PRIORITY_LOW,
        ]);
        $t2->status_id = $this->inProgressStatus->id;
        $t2->assigned_to = null;
        $t2->save();

        // Summary counts & summary_group filter
        $this->actingAs($user)
            ->getJson(route('tickets.index', ['summary_group' => TicketStatus::TYPE_IN_PROGRESS]))
            ->assertOk()
            ->assertJsonPath('data.summary.total', 2)
            ->assertJsonPath('data.summary.open', 1)
            ->assertJsonPath('data.summary.in_progress', 1)
            ->assertJsonCount(1, 'data.tickets.data');

        // Unassigned & read_status filters
        $this->actingAs($user)
            ->getJson(route('tickets.index', ['assignment' => 'unassigned', 'read_status' => 'unread']))
            ->assertOk()
            ->assertJsonCount(1, 'data.tickets.data')
            ->assertJsonPath('data.tickets.data.0.id', $t2->id);

        // Sorting by subject asc
        $this->actingAs($user)
            ->getJson(route('tickets.index', ['sort_by' => 'subject', 'sort_dir' => 'asc']))
            ->assertOk()
            ->assertJsonPath('data.tickets.data.0.id', $t2->id);

        // Sorting by priority desc (urgent before low)
        $this->actingAs($user)
            ->getJson(route('tickets.index', ['sort_by' => 'priority', 'sort_dir' => 'desc']))
            ->assertOk()
            ->assertJsonPath('data.tickets.data.0.id', $t1->id);
    }

    public function test_creation_with_attachments_and_preview_and_rollback(): void
    {
        $user = $this->makeEmployee(['ticket.view_all', 'ticket.create', 'project.view_all_projects']);

        $completedProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'J12 Completed Project',
            'customer_id' => $this->customerA->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectCompletedStatus->id,
            'is_active' => true,
        ]);

        $archivedProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'J12 Archived Project',
            'customer_id' => $this->customerA->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectArchivedStatus->id,
            'is_active' => true,
        ]);

        // Search eligible projects excludes archived
        $this->actingAs($user)
            ->getJson(route('tickets.projects.search', ['q' => 'J12']))
            ->assertOk()
            ->assertSee('J12 Completed Project')
            ->assertDontSee('J12 Archived Project');

        // Archived project creation rejected
        $this->actingAs($user)
            ->postJson(route('tickets.store'), [
                'project_id' => $archivedProject->id,
                'subject' => 'Should fail',
                'description' => '<p>Body</p>',
            ])
            ->assertUnprocessable();

        // Create on completed project with private attachment
        $file = UploadedFile::fake()->create('initial-spec.pdf', 150, 'application/pdf');
        $createResponse = $this->actingAs($user)
            ->post(route('tickets.store'), [
                'project_id' => $completedProject->id,
                'subject' => 'Completed project ticket',
                'description' => '<p>Detailed description</p>',
                'attachments' => [$file],
            ], ['Accept' => 'application/json']);

        $createResponse->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.customer_id', $this->customerA->id);

        $ticket = Ticket::query()->where('subject', 'Completed project ticket')->firstOrFail();
        $attachment = $ticket->attachments()->firstOrFail();
        $this->assertSame($user->id, $attachment->added_by);
        Storage::disk('local')->assertExists($attachment->file_path);

        // Authorised preview succeeds; unauthorised user gets 403
        $this->actingAs($user)
            ->get(route('tickets.attachments.preview', ['ticket' => $ticket->id, 'attachment' => $attachment->id]))
            ->assertOk();

        $unauthorized = $this->makeEmployee([]);
        $this->actingAs($unauthorized)
            ->getJson(route('tickets.attachments.preview', ['ticket' => $ticket->id, 'attachment' => $attachment->id]))
            ->assertForbidden();
    }

    public function test_failed_attachment_upload_rolls_back_ticket_creation(): void
    {
        $user = $this->makeEmployee(['ticket.view_all', 'ticket.create', 'project.view_all_projects']);

        $mockAttachmentService = Mockery::mock(AttachmentService::class);
        $mockAttachmentService->shouldReceive('upload')->once()->andReturn(null);
        $this->app->instance(AttachmentService::class, $mockAttachmentService);

        $this->actingAs($user)
            ->post(route('tickets.store'), [
                'project_id' => $this->projectA->id,
                'subject' => 'Rollback ticket',
                'description' => '<p>Should rollback</p>',
                'attachments' => [UploadedFile::fake()->create('fail.pdf', 50, 'application/pdf')],
            ], ['Accept' => 'application/json'])
            ->assertStatus(500);

        $this->assertDatabaseMissing('tickets', ['subject' => 'Rollback ticket']);
    }

    public function test_metadata_editing_and_protected_fields(): void
    {
        $user = $this->makeEmployee(['ticket.view_all', 'ticket.edit', 'project.view_all_projects']);
        $ticket = app(TicketService::class)->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'category_id' => $this->defaultCategory->id,
            'subject' => 'Original Subject',
            'description' => '<p>Original Customer Description</p>',
            'priority' => Ticket::PRIORITY_LOW,
        ], [
            UploadedFile::fake()->image('initial-photo.png'),
        ]);

        $this->actingAs($user)
            ->getJson(route('tickets.edit', $ticket->id))
            ->assertOk()
            ->assertJsonPath('data.ticket.subject', 'Original Subject')
            ->assertJsonPath('data.ticket.project_name', $this->projectA->name)
            ->assertJsonPath('data.ticket.customer_name', $this->customerA->name)
            ->assertJsonPath('data.ticket.attachments.0.is_previewable', true);

        // Attempt to tamper with protected fields (project_id, customer_id, description, status_id)
        $this->actingAs($user)
            ->putJson(route('tickets.update', $ticket->id), [
                'subject' => 'Updated Subject',
                'category_id' => $this->otherCategory->id,
                'priority' => Ticket::PRIORITY_HIGH,
                'project_id' => $this->projectB->id,
                'customer_id' => $this->customerB->id,
                'description' => '<p>Tampered</p>',
                'status_id' => $this->inProgressStatus->id,
            ])
            ->assertOk();

        $ticket->refresh();
        $this->assertSame('Updated Subject', $ticket->subject);
        $this->assertSame($this->otherCategory->id, $ticket->category_id);
        $this->assertSame(Ticket::PRIORITY_HIGH, $ticket->priority);
        $this->assertSame($this->projectA->id, $ticket->project_id);
        $this->assertSame($this->customerA->id, $ticket->customer_id);
        $this->assertSame('<p>Original Customer Description</p>', $ticket->description);
        $this->assertSame($this->openStatus->id, $ticket->status_id);

        // Re-submitting identical values creates no new activities
        $beforeCount = TicketActivity::query()->where('ticket_id', $ticket->id)->count();
        $this->actingAs($user)
            ->putJson(route('tickets.update', $ticket->id), [
                'subject' => 'Updated Subject',
                'category_id' => $this->otherCategory->id,
                'priority' => Ticket::PRIORITY_HIGH,
            ])
            ->assertOk();
        $this->assertSame($beforeCount, TicketActivity::query()->where('ticket_id', $ticket->id)->count());
    }
}
