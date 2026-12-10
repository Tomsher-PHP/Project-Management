<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Attachment;
use App\Models\Broadcast;
use App\Models\BroadcastCategory;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketCategory;
use App\Models\TicketMessage;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\TicketService as CoreTicketService;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerTicketDetailReplyAttachmentTest extends TestCase
{
    use DatabaseTransactions;

    protected TicketCategory $defaultCategory;
    protected TicketStatus $openStatus;
    protected TicketStatus $inProgressStatus;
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

        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketStatusSeeder::class);

        $this->defaultCategory = TicketCategory::query()->active()->default()->firstOrFail();
        $this->openStatus = TicketStatus::query()->active()->default()->ofType(TicketStatus::TYPE_OPEN)->firstOrFail();
        $this->inProgressStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_IN_PROGRESS)->firstOrFail();
        $this->resolvedStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_RESOLVED)->firstOrFail();
        $this->closedStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_CLOSED)->firstOrFail();
        $this->cancelledStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_CANCELLED)->firstOrFail();

        $this->projectOpenStatus = ProjectStatus::firstOrCreate(
            ['name' => 'J10 Test Open Status'],
            ['code' => '993001', 'color' => '#3B82F6', 'type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true, 'is_completed' => false]
        );

        $this->customerA = $this->makeCustomer('J10 Alpha', 'j10alpha@example.com', 'j10_alpha');
        $this->customerB = $this->makeCustomer('J10 Beta', 'j10beta@example.com', 'j10_beta');

        $this->projectA = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'J10 Alpha Project',
            'customer_id' => $this->customerA->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);

        $this->projectB = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'J10 Beta Project',
            'customer_id' => $this->customerB->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);
    }

    protected function makeCustomer(string $name, string $email, string $username): Customer
    {
        return Customer::create([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => $name,
            'email' => $email,
            'username' => $username,
            'password' => Hash::make('SecretPass123!'),
            'password_set_at' => now(),
            'is_active' => true,
            'login_enabled' => true,
        ]);
    }

    private function signInCustomerWithJar(Customer $customer): array
    {
        config(['session.driver' => 'database']);

        $jar = [];
        $loginPage = $this->sendWithJar('GET', route('customer.login', [], false), $jar);
        preg_match('/name="_token"\s+value="([^"]+)"/', $loginPage->getContent(), $matches);

        $this->sendWithJar('POST', route('customer.login.store', [], false), $jar, [
            '_token' => $matches[1] ?? '',
            'username' => $customer->username,
            'password' => 'SecretPass123!',
        ])->assertRedirect(route('customer.dashboard'));

        $dash = $this->sendWithJar('GET', route('customer.dashboard', [], false), $jar);
        if (preg_match('/name="csrf-token"\s+content="([^"]+)"/', $dash->getContent(), $csrfMatches)) {
            $jar['_csrf'] = $csrfMatches[1];
        }

        return $jar;
    }

    private function sendWithJar(string $method, string $uri, array &$jar, array $data = [], array $files = [], array $server = [])
    {
        $cookiesToSend = [];
        foreach ($jar as $name => $cookie) {
            if ($name === '_csrf') {
                continue;
            }
            if (str_starts_with($uri, $cookie['path'])) {
                $cookiesToSend[$name] = $cookie['value'];
            }
        }

        if ($method !== 'GET' && ! isset($data['_token']) && isset($jar['_csrf'])) {
            $server['HTTP_X_CSRF_TOKEN'] = $jar['_csrf'];
        }

        $response = $this->call($method, $uri, $data, $cookiesToSend, $files, $server);

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() < time()) {
                unset($jar[$cookie->getName()]);
            } else {
                $jar[$cookie->getName()] = [
                    'value' => $cookie->getValue(),
                    'path' => $cookie->getPath() ?: '/',
                ];
            }
        }

        return $response;
    }

    private function sendJsonWithJar(string $method, string $uri, array &$jar, array $data = [], array $files = [])
    {
        return $this->sendWithJar($method, $uri, $jar, $data, $files, [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);
    }

    public function test_ticket_detail_isolation_public_conversation_and_activity_filtering(): void
    {
        $coreService = app(CoreTicketService::class);
        $staff = User::factory()->create(['is_active' => true, 'is_super_admin' => true, 'name' => 'Secret Staff Name']);

        $ticketA = $coreService->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Detail Page Subject',
            'description' => '<p>Initial <strong>description</strong></p>',
        ]);

        // Public staff reply (must show as Support Team, never Secret Staff Name)
        TicketMessage::create([
            'ticket_id' => $ticketA->id,
            'author_type' => User::class,
            'author_id' => $staff->id,
            'message_type' => TicketMessage::TYPE_STAFF_REPLY,
            'body' => '<p>Public staff reply body</p>',
            'is_internal' => false,
        ]);

        // Internal note (must NEVER be exposed)
        TicketMessage::create([
            'ticket_id' => $ticketA->id,
            'author_type' => User::class,
            'author_id' => $staff->id,
            'message_type' => TicketMessage::TYPE_INTERNAL_NOTE,
            'body' => '<p>Top secret internal note</p>',
            'is_internal' => true,
        ]);

        // Internal assignment activity (must NEVER be exposed)
        TicketActivity::create([
            'ticket_id' => $ticketA->id,
            'actor_type' => User::class,
            'actor_id' => $staff->id,
            'action' => TicketActivity::ACTION_ASSIGNED,
            'description' => 'Assigned to Secret Staff Name',
            'is_internal' => true,
            'created_at' => now(),
        ]);

        $jarA = $this->signInCustomerWithJar($this->customerA);
        $jarB = $this->signInCustomerWithJar($this->customerB);

        // Customer A can view detail page
        $showRes = $this->sendWithJar('GET', route('customer.tickets.show', ['ticket' => $ticketA->id], false), $jarA);
        $showRes->assertOk();
        $showRes->assertSeeText('Detail Page Subject');
        $showRes->assertSeeText('Support Team');
        $showRes->assertSeeText('Public staff reply body');
        $showRes->assertDontSeeText('Top secret internal note');
        $showRes->assertDontSeeText('Secret Staff Name');
        $showRes->assertDontSeeText('Assigned to Secret Staff Name');

        // Customer B cannot view Customer A's ticket
        $this->sendWithJar('GET', route('customer.tickets.show', ['ticket' => $ticketA->id], false), $jarB)->assertNotFound();

        // Soft-deleted ticket cannot be viewed
        $ticketA->delete();
        $this->sendWithJar('GET', route('customer.tickets.show', ['ticket' => $ticketA->id], false), $jarA)->assertNotFound();
    }

    public function test_customer_reply_workflow_eligibility_sanitization_and_timestamps(): void
    {
        $coreService = app(CoreTicketService::class);
        $ticket = $coreService->create($this->customerA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Reply Test Ticket',
            'description' => '<p>Initial</p>',
        ]);

        $jarA = $this->signInCustomerWithJar($this->customerA);
        $jarB = $this->signInCustomerWithJar($this->customerB);

        $file = UploadedFile::fake()->create('evidence.pdf', 200, 'application/pdf');

        // Customer B cannot reply
        $this->sendJsonWithJar('POST', route('customer.tickets.reply', ['ticket' => $ticket->id], false), $jarB, [
            'body' => '<p>Cross customer reply</p>',
        ])->assertNotFound();

        // Empty sanitized reply rejected
        $this->sendJsonWithJar('POST', route('customer.tickets.reply', ['ticket' => $ticket->id], false), $jarA, [
            'body' => '<script>alert(1)</script><p>   </p>',
        ])->assertUnprocessable();

        // Valid reply with attachment succeeds
        $replyRes = $this->sendJsonWithJar('POST', route('customer.tickets.reply', ['ticket' => $ticket->id], false), $jarA, [
            'body' => '<p>Customer follow-up</p><script>alert(1)</script>',
        ], ['attachments' => [$file]])->assertCreated();

        $messageId = $replyRes->json('data.message_id');
        $message = TicketMessage::findOrFail($messageId);

        $this->assertSame(Customer::class, $message->author_type);
        $this->assertSame($this->customerA->id, $message->author_id);
        $this->assertSame(TicketMessage::TYPE_CUSTOMER_REPLY, $message->message_type);
        $this->assertFalse($message->is_internal);
        $this->assertFalse($message->is_read);
        $this->assertStringNotContainsString('<script>', $message->body);

        $ticket->refresh();
        $this->assertNotNull($ticket->last_customer_reply_at);
        $this->assertSame($this->openStatus->id, $ticket->status_id); // Status not auto-changed in Job 10

        // Attachment stored privately on local disk with added_by = null
        $attachment = Attachment::where('link_type', TicketMessage::class)->where('link_id', $message->id)->firstOrFail();
        $this->assertSame('local', $attachment->disk);
        $this->assertSame('private', $attachment->visibility);
        $this->assertNull($attachment->added_by);
        Storage::disk('local')->assertExists($attachment->file_path);

        // Activity recorded
        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivity::ACTION_CUSTOMER_REPLIED,
            'actor_type' => Customer::class,
            'actor_id' => $this->customerA->id,
            'is_internal' => 0,
        ]);

        // Resolved / Closed / Cancelled tickets cannot receive replies
        foreach ([$this->resolvedStatus, $this->closedStatus, $this->cancelledStatus] as $blockedStatus) {
            $ticket->status_id = $blockedStatus->id;
            $ticket->save();
            $this->sendJsonWithJar('POST', route('customer.tickets.reply', ['ticket' => $ticket->id], false), $jarA, [
                'body' => '<p>Blocked reply</p>',
            ])->assertForbidden();
        }
    }

    public function test_attachment_upload_download_authorization_removal_and_validation(): void
    {
        $jarA = $this->signInCustomerWithJar($this->customerA);
        $jarB = $this->signInCustomerWithJar($this->customerB);

        // Invalid extension rejected
        $badFile = UploadedFile::fake()->create('exploit.php', 10, 'application/x-php');
        $this->sendJsonWithJar('POST', route('customer.tickets.store', [], false), $jarA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Bad File',
            'description' => '<p>Body</p>',
        ], ['attachments' => [$badFile]])->assertUnprocessable();

        // Create ticket with 2 initial attachments
        $f1 = UploadedFile::fake()->create('doc1.pdf', 100, 'application/pdf');
        $f2 = UploadedFile::fake()->create('doc2.txt', 50, 'text/plain');

        $createRes = $this->sendJsonWithJar('POST', route('customer.tickets.store', [], false), $jarA, [
            'project_id' => $this->projectA->id,
            'subject' => 'With Attachments',
            'description' => '<p>Initial with files</p>',
        ], ['attachments' => [$f1, $f2]])->assertCreated();

        $ticketId = $createRes->json('data.id');
        $attachments = Attachment::where('link_type', Ticket::class)->where('link_id', $ticketId)->get();
        $this->assertCount(2, $attachments);

        // Customer A can download; Customer B cannot
        $this->sendWithJar('GET', route('customer.tickets.attachments.download', ['ticket' => $ticketId, 'attachment' => $attachments[0]->id], false), $jarA)
            ->assertOk();
        $this->sendWithJar('GET', route('customer.tickets.attachments.download', ['ticket' => $ticketId, 'attachment' => $attachments[0]->id], false), $jarB)
            ->assertNotFound();

        // Internal note attachment cannot be downloaded by Customer A
        $staff = User::factory()->create(['is_active' => true]);
        $note = TicketMessage::create([
            'ticket_id' => $ticketId,
            'author_type' => User::class,
            'author_id' => $staff->id,
            'message_type' => TicketMessage::TYPE_INTERNAL_NOTE,
            'body' => '<p>Private</p>',
            'is_internal' => true,
        ]);
        $noteAtt = app(AttachmentService::class)->upload(
            UploadedFile::fake()->create('internal.pdf', 50, 'application/pdf'),
            'tickets/' . $ticketId,
            $note,
            'local',
            'private',
            false,
            'ticket_internal',
            true,
            $staff->id
        );
        $this->sendWithJar('GET', route('customer.tickets.attachments.download', ['ticket' => $ticketId, 'attachment' => $noteAtt->id], false), $jarA)
            ->assertNotFound();

        // Customer A can remove initial attachment while editable
        $this->sendJsonWithJar('DELETE', route('customer.tickets.attachments.destroy', ['ticket' => $ticketId, 'attachment' => $attachments[0]->id], false), $jarA)
            ->assertOk();

        // Once ticket is read by staff, Customer A cannot remove remaining initial attachment
        $ticket = Ticket::findOrFail($ticketId);
        $ticket->is_read = true;
        $ticket->read_at = now();
        $ticket->save();

        $this->sendJsonWithJar('DELETE', route('customer.tickets.attachments.destroy', ['ticket' => $ticketId, 'attachment' => $attachments[1]->id], false), $jarA)
            ->assertForbidden();
    }

    public function test_read_unread_acknowledgement_is_idempotent_and_preserves_timestamps(): void
    {
        $coreService = app(CoreTicketService::class);
        $staff = User::factory()->create(['is_active' => true, 'is_super_admin' => true]);

        // Staff-created ticket (initially unread by customer)
        $ticket = $coreService->create($staff, [
            'project_id' => $this->projectA->id,
            'subject' => 'Staff Initiated',
            'description' => '<p>Please review</p>',
        ]);

        // Public staff reply (unread) + customer reply + internal note
        $staffReply = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'author_type' => User::class,
            'author_id' => $staff->id,
            'message_type' => TicketMessage::TYPE_STAFF_REPLY,
            'body' => '<p>Staff reply</p>',
            'is_internal' => false,
        ]);
        $customerReply = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'author_type' => Customer::class,
            'author_id' => $this->customerA->id,
            'message_type' => TicketMessage::TYPE_CUSTOMER_REPLY,
            'body' => '<p>Customer reply</p>',
            'is_internal' => false,
        ]);
        $internalNote = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'author_type' => User::class,
            'author_id' => $staff->id,
            'message_type' => TicketMessage::TYPE_INTERNAL_NOTE,
            'body' => '<p>Internal note</p>',
            'is_internal' => true,
        ]);

        $originalUpdatedAt = $ticket->updated_at->toDateTimeString();
        $originalPublicActivityAt = $ticket->last_public_activity_at->toDateTimeString();

        $jarA = $this->signInCustomerWithJar($this->customerA);
        $jarB = $this->signInCustomerWithJar($this->customerB);

        // Customer B cannot mark Customer A's ticket read
        $this->sendJsonWithJar('PATCH', route('customer.tickets.mark_as_read', ['ticket' => $ticket->id], false), $jarB, [
            'acknowledge_initial' => true,
            'message_ids' => [$staffReply->id],
        ])->assertNotFound();

        // Customer A marks read
        $res1 = $this->sendJsonWithJar('PATCH', route('customer.tickets.mark_as_read', ['ticket' => $ticket->id], false), $jarA, [
            'acknowledge_initial' => true,
            'message_ids' => [$staffReply->id, $customerReply->id, $internalNote->id],
        ])->assertOk();

        $this->assertSame(0, $res1->json('data.unread_count'));
        $this->assertFalse($res1->json('data.ticket_has_unread'));

        $ticket->refresh();
        $staffReply->refresh();
        $customerReply->refresh();
        $internalNote->refresh();

        $this->assertTrue($ticket->is_read);
        $this->assertNotNull($ticket->read_at);
        $this->assertTrue($staffReply->is_read);
        $this->assertNotNull($staffReply->read_at);
        // Customer reply and internal note must NOT be marked read
        $this->assertFalse($customerReply->is_read);
        $this->assertFalse($internalNote->is_read);
        // Activity & updated_at timestamps must NOT change
        $this->assertSame($originalUpdatedAt, $ticket->updated_at->toDateTimeString());
        $this->assertSame($originalPublicActivityAt, $ticket->last_public_activity_at->toDateTimeString());

        // Second call is idempotent and preserves original read_at
        $firstReadAt = $staffReply->read_at->toDateTimeString();
        $this->travel(5)->minutes();
        $this->sendJsonWithJar('PATCH', route('customer.tickets.mark_as_read', ['ticket' => $ticket->id], false), $jarA, [
            'acknowledge_initial' => true,
            'message_ids' => [$staffReply->id],
        ])->assertOk();
        $this->assertSame($firstReadAt, $staffReply->fresh()->read_at->toDateTimeString());
    }

    public function test_rich_text_sanitization_scroll_containers_and_inline_attachment_preview(): void
    {
        $richHtml = '<h2>Heading</h2><ol><li data-list="bullet" class="ql-indent-1">Bullet</li><li data-list="ordered">Ordered</li></ol><p class="ql-align-center">Centered</p><table><tbody><tr><td>Cell 1</td><td>Cell 2</td></tr></tbody></table><blockquote>Quote</blockquote><a href="https://example.com" target="_blank">Link</a><script>alert(1)</script><img src="x" onerror="alert(1)">';

        $jarA = $this->signInCustomerWithJar($this->customerA);
        $pdf = UploadedFile::fake()->create('manual.pdf', 100, 'application/pdf');
        $docx = UploadedFile::fake()->create('spec.docx', 100, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $createRes = $this->sendJsonWithJar('POST', route('customer.tickets.store', [], false), $jarA, [
            'project_id' => $this->projectA->id,
            'subject' => 'Rich Text Ticket',
            'description' => $richHtml,
        ], ['attachments' => [$pdf, $docx]])->assertCreated();

        $ticketId = $createRes->json('data.id');
        $ticket = Ticket::findOrFail($ticketId);

        // Verify supported Quill HTML preserved & unsafe tags removed
        $this->assertStringContainsString('<h2>Heading</h2>', $ticket->description);
        $this->assertStringContainsString('data-list="bullet"', $ticket->description);
        $this->assertStringContainsString('ql-indent-1', $ticket->description);
        $this->assertStringContainsString('ql-align-center', $ticket->description);
        $this->assertStringContainsString('<table>', $ticket->description);
        $this->assertStringContainsString('<td>Cell 1</td>', $ticket->description);
        $this->assertStringNotContainsString('<script>', $ticket->description);
        $this->assertStringNotContainsString('<img', $ticket->description);

        // Verify detail page renders cp-rich-text, scroll containers, and target="_blank"
        $showRes = $this->sendWithJar('GET', route('customer.tickets.show', ['ticket' => $ticketId], false), $jarA);
        $showRes->assertOk();
        $showRes->assertSee('cp-rich-text ql-editor', false);
        $showRes->assertSee('max-h-[350px] overflow-y-auto', false);
        $showRes->assertSee('target="_blank" rel="noopener noreferrer"', false);

        // Verify inline preview for PDF and download disposition for DOCX
        $attachments = Attachment::where('link_type', Ticket::class)->where('link_id', $ticketId)->orderBy('id')->get();
        $pdfRes = $this->sendWithJar('GET', route('customer.tickets.attachments.download', ['ticket' => $ticketId, 'attachment' => $attachments[0]->id], false), $jarA);
        $pdfRes->assertOk();
        $this->assertStringContainsString('inline', (string) $pdfRes->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $pdfRes->headers->get('X-Content-Type-Options'));

        $docxRes = $this->sendWithJar('GET', route('customer.tickets.attachments.download', ['ticket' => $ticketId, 'attachment' => $attachments[1]->id], false), $jarA);
        $docxRes->assertOk();
        $this->assertStringContainsString('attachment', (string) $docxRes->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $docxRes->headers->get('X-Content-Type-Options'));
    }
}
