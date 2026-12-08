<?php

namespace Tests\Feature;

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
use App\Services\CustomerPortal\TicketService as CustomerPortalTicketService;
use App\Services\TicketService;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TicketDetailConversationTest extends TestCase
{
    use DatabaseTransactions;

    protected TicketCategory $defaultCategory;
    protected TicketStatus $openStatus;
    protected TicketStatus $resolvedStatus;
    protected TicketStatus $closedStatus;
    protected TicketStatus $cancelledStatus;
    protected ProjectStatus $projectOpenStatus;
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
            'project.view_all_projects',
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketStatusSeeder::class);

        $this->defaultCategory = TicketCategory::query()->active()->default()->firstOrFail();
        $this->openStatus = TicketStatus::query()->active()->default()->ofType(TicketStatus::TYPE_OPEN)->firstOrFail();
        $this->resolvedStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_RESOLVED)->firstOrFail();
        $this->closedStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_CLOSED)->firstOrFail();
        $this->cancelledStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_CANCELLED)->firstOrFail();

        $this->projectOpenStatus = ProjectStatus::firstOrCreate(
            ['name' => 'J13 Test Open Status'],
            ['code' => '996001', 'color' => '#3B82F6', 'type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true, 'is_completed' => false]
        );

        $this->customerA = Customer::create([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'J13 Customer Alpha',
            'email' => 'j13alpha@example.com',
            'username' => 'j13_alpha',
            'password' => Hash::make('SecretPass123!'),
            'password_set_at' => now(),
            'is_active' => true,
            'login_enabled' => true,
        ]);

        $this->customerB = Customer::create([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'J13 Customer Beta',
            'email' => 'j13beta@example.com',
            'username' => 'j13_beta',
            'password' => Hash::make('SecretPass123!'),
            'password_set_at' => now(),
            'is_active' => true,
            'login_enabled' => true,
        ]);

        $this->projectA = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'J13 Project Alpha',
            'customer_id' => $this->customerA->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);

        $this->projectB = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'J13 Project Beta',
            'customer_id' => $this->customerB->id,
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

    public function test_ticket_detail_access_control_and_listing_links(): void
    {
        $staffA = $this->makeEmployee(['ticket.view', 'ticket.edit']);
        ProjectMember::create([
            'project_id' => $this->projectA->id,
            'user_id' => $staffA->id,
            'role' => 'member',
            'is_active' => true,
        ]);

        $noPermUser = $this->makeEmployee([]);
        $removedMember = $this->makeEmployee(['ticket.view']);
        ProjectMember::create([
            'project_id' => $this->projectA->id,
            'user_id' => $removedMember->id,
            'role' => 'member',
            'is_active' => false,
        ]);

        $ticketA = app(TicketService::class)->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Alpha Detail Ticket',
            'description' => '<p>Detailed HTML content</p>',
        ]);
        $ticketB = app(TicketService::class)->create($this->customerB, [
            'project_id' => $this->projectB->id,
            'subject' => 'Beta Detail Ticket',
            'description' => '<p>Beta content</p>',
        ]);

        // Listing has clickable subject and View button pointing to tickets.show
        $showUrl = route('tickets.show', $ticketA->id);
        $this->actingAs($staffA)
            ->get(route('tickets.index'))
            ->assertOk()
            ->assertSee($showUrl, false)
            ->assertSee('Alpha Detail Ticket');

        // Authorised view succeeds; Edit button visible because staffA has ticket.edit
        $this->actingAs($staffA)
            ->get($showUrl)
            ->assertOk()
            ->assertSee('Alpha Detail Ticket')
            ->assertSee('Detailed HTML content')
            ->assertSee('data-ticket-edit-trigger', false);

        // Unauthorised / removed / cross-project rejected
        $this->actingAs($noPermUser)->getJson($showUrl)->assertForbidden();
        $this->actingAs($removedMember)->getJson($showUrl)->assertNotFound();
        $this->actingAs($staffA)->getJson(route('tickets.show', $ticketB->id))->assertNotFound();
    }

    public function test_public_staff_reply_and_internal_note_workflows(): void
    {
        $staff = $this->makeEmployee(['ticket.view_all', 'ticket.reply', 'project.view_all_projects']);
        $viewOnly = $this->makeEmployee(['ticket.view_all', 'project.view_all_projects']);

        $ticket = app(TicketService::class)->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Conversation Ticket',
            'description' => '<p>Customer question</p>',
        ]);

        // View-only cannot reply
        $this->actingAs($viewOnly)
            ->postJson(route('tickets.reply', $ticket->id), [
                'message_type' => TicketMessage::TYPE_STAFF_REPLY,
                'body' => '<p>Nope</p>',
            ])
            ->assertForbidden();

        // Unsupported message_type (customer_reply) rejected
        $this->actingAs($staff)
            ->postJson(route('tickets.reply', $ticket->id), [
                'message_type' => TicketMessage::TYPE_CUSTOMER_REPLY,
                'body' => '<p>Spoofed</p>',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message_type']);

        // Empty sanitized body rejected
        $this->actingAs($staff)
            ->postJson(route('tickets.reply', $ticket->id), [
                'message_type' => TicketMessage::TYPE_STAFF_REPLY,
                'body' => '<p><br></p>',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);

        // 1. First public staff reply
        $this->actingAs($staff)
            ->postJson(route('tickets.reply', $ticket->id), [
                'message_type' => TicketMessage::TYPE_STAFF_REPLY,
                'body' => '<p>Public staff answer</p><script>alert(1)</script>',
            ])
            ->assertCreated();

        $ticket->refresh();
        $firstResponseAt = $ticket->first_staff_response_at;
        $this->assertNotNull($firstResponseAt);
        $this->assertNotNull($ticket->last_staff_reply_at);
        $this->assertSame($this->openStatus->id, $ticket->status_id);

        $publicMsg = TicketMessage::query()->where('ticket_id', $ticket->id)->latest('id')->firstOrFail();
        $this->assertSame(TicketMessage::TYPE_STAFF_REPLY, $publicMsg->message_type);
        $this->assertFalse($publicMsg->is_internal);
        $this->assertFalse($publicMsg->is_read);
        $this->assertStringContainsString('Public staff answer', $publicMsg->body);
        $this->assertStringNotContainsString('<script', $publicMsg->body);

        // Customer unread count includes this public staff reply
        $cpService = app(CustomerPortalTicketService::class);
        $this->assertSame(1, $cpService->getUnreadTicketCount($this->customerA));

        // 2. Private internal note does NOT update public/staff-response timestamps or customer unread count
        $prevPublicActivityAt = $ticket->last_public_activity_at;
        $prevStaffReplyAt = $ticket->last_staff_reply_at;
        $this->travel(2)->minutes();

        $this->actingAs($staff)
            ->postJson(route('tickets.reply', $ticket->id), [
                'message_type' => TicketMessage::TYPE_INTERNAL_NOTE,
                'body' => '<p>Secret internal note</p>',
            ])
            ->assertCreated();

        $ticket->refresh();
        $this->assertEquals($firstResponseAt->timestamp, $ticket->first_staff_response_at->timestamp);
        $this->assertEquals($prevPublicActivityAt->timestamp, $ticket->last_public_activity_at->timestamp);
        $this->assertEquals($prevStaffReplyAt->timestamp, $ticket->last_staff_reply_at->timestamp);
        $this->assertTrue($ticket->last_internal_activity_at->greaterThan($prevPublicActivityAt));

        $noteMsg = TicketMessage::query()->where('ticket_id', $ticket->id)->latest('id')->firstOrFail();
        $this->assertSame(TicketMessage::TYPE_INTERNAL_NOTE, $noteMsg->message_type);
        $this->assertTrue($noteMsg->is_internal);
        $this->assertTrue($noteMsg->is_read);

        // Customer Portal details must NOT expose internal note or internal activity
        $cpDetails = $cpService->getTicketDetails($this->customerA, $ticket->id);
        $cpBodies = collect($cpDetails['messages']->items())->pluck('body')->implode(' ');
        $this->assertStringContainsString('Public staff answer', $cpBodies);
        $this->assertStringNotContainsString('Secret internal note', $cpBodies);

        $cpActions = collect($cpDetails['activities'])->pluck('action')->all();
        $this->assertNotContains(TicketActivity::ACTION_INTERNAL_NOTE_ADDED, $cpActions);

        // Resolved ticket: internal note allowed, public reply forbidden
        $ticket->status_id = $this->resolvedStatus->id;
        $ticket->save();

        $this->actingAs($staff)
            ->postJson(route('tickets.reply', $ticket->id), [
                'message_type' => TicketMessage::TYPE_STAFF_REPLY,
                'body' => '<p>Blocked public reply on resolved</p>',
            ])
            ->assertForbidden();

        $this->actingAs($staff)
            ->postJson(route('tickets.reply', $ticket->id), [
                'message_type' => TicketMessage::TYPE_INTERNAL_NOTE,
                'body' => '<p>Allowed internal note on resolved</p>',
            ])
            ->assertCreated();

        // Closed / Cancelled tickets reject both
        foreach ([$this->closedStatus, $this->cancelledStatus] as $terminalStatus) {
            $ticket->status_id = $terminalStatus->id;
            $ticket->save();
            $this->actingAs($staff)
                ->postJson(route('tickets.reply', $ticket->id), [
                    'message_type' => TicketMessage::TYPE_INTERNAL_NOTE,
                    'body' => '<p>Blocked on terminal</p>',
                ])
                ->assertForbidden();
        }
    }

    public function test_conversation_attachments_preview_isolation_and_rollback(): void
    {
        $staff = $this->makeEmployee(['ticket.view_all', 'ticket.reply', 'project.view_all_projects']);
        $otherStaff = $this->makeEmployee(['ticket.view']);

        $ticket = app(TicketService::class)->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Attachment Conversation Ticket',
            'description' => '<p>Body</p>',
        ]);

        // Public staff reply with attachment
        $publicFile = UploadedFile::fake()->create('public-guide.pdf', 100, 'application/pdf');
        $this->actingAs($staff)
            ->post(route('tickets.reply', $ticket->id), [
                'message_type' => TicketMessage::TYPE_STAFF_REPLY,
                'body' => '<p>See attached guide</p>',
                'attachments' => [$publicFile],
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $publicMsg = TicketMessage::query()->where('ticket_id', $ticket->id)->where('is_internal', false)->firstOrFail();
        $publicAtt = $publicMsg->attachments()->firstOrFail();
        $this->assertSame($staff->id, $publicAtt->added_by);
        Storage::disk('local')->assertExists($publicAtt->file_path);

        // Internal note with attachment
        $internalFile = UploadedFile::fake()->create('internal-debug.txt', 50, 'text/plain');
        $this->actingAs($staff)
            ->post(route('tickets.reply', $ticket->id), [
                'message_type' => TicketMessage::TYPE_INTERNAL_NOTE,
                'body' => '<p>Internal debug log</p>',
                'attachments' => [$internalFile],
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $internalMsg = TicketMessage::query()->where('ticket_id', $ticket->id)->where('is_internal', true)->firstOrFail();
        $internalAtt = $internalMsg->attachments()->firstOrFail();

        // Authorised staff can preview both; unauthorised staff cannot
        $this->actingAs($staff)
            ->get(route('tickets.attachments.preview', ['ticket' => $ticket->id, 'attachment' => $publicAtt->id]))
            ->assertOk();
        $this->actingAs($staff)
            ->get(route('tickets.attachments.preview', ['ticket' => $ticket->id, 'attachment' => $internalAtt->id]))
            ->assertOk();
        $this->actingAs($otherStaff)
            ->getJson(route('tickets.attachments.preview', ['ticket' => $ticket->id, 'attachment' => $internalAtt->id]))
            ->assertNotFound();

        // Customer Portal can access public staff reply attachment, MUST NOT access internal note attachment
        $cpService = app(CustomerPortalTicketService::class);
        $this->assertNotNull($cpService->downloadCustomerAttachment($this->customerA, $ticket->id, $publicAtt->id));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $cpService->downloadCustomerAttachment($this->customerA, $ticket->id, $internalAtt->id);
    }

    public function test_failed_attachment_rolls_back_staff_reply_atomically(): void
    {
        $staff = $this->makeEmployee(['ticket.view_all', 'ticket.reply', 'project.view_all_projects']);
        $ticket = app(TicketService::class)->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Rollback Reply Ticket',
            'description' => '<p>Body</p>',
        ]);

        $mockAttachmentService = Mockery::mock(AttachmentService::class);
        $mockAttachmentService->shouldReceive('upload')->once()->andReturn(null);
        $this->app->instance(AttachmentService::class, $mockAttachmentService);

        $this->actingAs($staff)
            ->post(route('tickets.reply', $ticket->id), [
                'message_type' => TicketMessage::TYPE_STAFF_REPLY,
                'body' => '<p>Should roll back</p>',
                'attachments' => [UploadedFile::fake()->create('fail.pdf', 50, 'application/pdf')],
            ], ['Accept' => 'application/json'])
            ->assertStatus(500);

        $this->assertSame(0, TicketMessage::query()->where('ticket_id', $ticket->id)->count());
        $this->assertNull($ticket->fresh()->first_staff_response_at);
    }

    public function test_internal_read_acknowledgement_idempotency_and_customer_portal_impact(): void
    {
        $staff = $this->makeEmployee(['ticket.view_all', 'project.view_all_projects']);
        $ticket = app(TicketService::class)->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Read Tracking Ticket',
            'description' => '<p>Customer initial</p>',
        ]);

        $custReply1 = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'author_type' => Customer::class,
            'author_id' => $this->customerA->id,
            'message_type' => TicketMessage::TYPE_CUSTOMER_REPLY,
            'body' => '<p>Displayed customer reply</p>',
            'is_internal' => false,
            'is_read' => false,
        ]);

        $custReply2Undisplayed = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'author_type' => Customer::class,
            'author_id' => $this->customerA->id,
            'message_type' => TicketMessage::TYPE_CUSTOMER_REPLY,
            'body' => '<p>Undisplayed customer reply</p>',
            'is_internal' => false,
            'is_read' => false,
        ]);

        $originalUpdatedAt = $ticket->updated_at;
        $originalLastInternalAt = $ticket->last_internal_activity_at;

        // Before acknowledgement: customer can edit and cancel
        $cpService = app(CustomerPortalTicketService::class);
        $this->assertTrue($cpService->canEditTicket($ticket->fresh(), $this->customerA));
        $this->assertTrue($cpService->canCancelTicket($ticket->fresh(), $this->customerA));

        $this->travel(3)->minutes();

        // Acknowledge initial + displayed reply 1 (not reply 2)
        $this->actingAs($staff)
            ->patchJson(route('tickets.mark_as_read', $ticket->id), [
                'acknowledge_initial' => true,
                'message_ids' => [$custReply1->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1); // Still 1 because custReply2Undisplayed is unread

        $ticket->refresh();
        $custReply1->refresh();
        $custReply2Undisplayed->refresh();

        $this->assertTrue($ticket->is_read);
        $this->assertNotNull($ticket->read_at);
        $this->assertTrue($custReply1->is_read);
        $this->assertNotNull($custReply1->read_at);
        $this->assertFalse($custReply2Undisplayed->is_read);
        $this->assertNull($custReply2Undisplayed->read_at);

        // Must NOT mutate updated_at or activity timestamps
        $this->assertEquals($originalUpdatedAt->timestamp, $ticket->updated_at->timestamp);
        $this->assertEquals($originalLastInternalAt->timestamp, $ticket->last_internal_activity_at->timestamp);

        // Customer editing and cancellation eligibility are now removed!
        $this->assertFalse($cpService->canEditTicket($ticket, $this->customerA));
        $this->assertFalse($cpService->canCancelTicket($ticket, $this->customerA));

        // Repeated acknowledgement preserves first read_at (idempotent)
        $firstReadAt = $ticket->read_at;
        $this->travel(2)->minutes();
        $this->actingAs($staff)
            ->patchJson(route('tickets.mark_as_read', $ticket->id), [
                'acknowledge_initial' => true,
                'message_ids' => [$custReply1->id, $custReply2Undisplayed->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);

        $this->assertEquals($firstReadAt->timestamp, $ticket->fresh()->read_at->timestamp);
    }
}
