<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerNotification;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketStatus;
use App\Models\User;
use App\Notifications\Channels\CustomerDatabaseChannel;
use App\Notifications\CustomerPortal\CustomerPortalNotification;
use App\Services\CustomerPortal\CustomerNotificationService;
use App\Services\ProjectServices;
use App\Services\TicketService;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Mime\Address;
use Tests\TestCase;

class CustomerEmailNotificationTest extends TestCase
{
    use DatabaseTruncation;

    private ProjectStatus $openStatus;
    private ProjectStatus $completedStatus;
    private ProjectStage $defaultStage;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.name' => 'PMS Portal',
            'app.url' => 'https://pms.example.test',
            'mail.default' => 'array',
            'queue.default' => 'database',
            'customer_portal.notifications.queue_connection' => null,
            'customer_portal.notifications.queue' => 'default',
            'customer_portal.notifications.tries' => 3,
            'customer_portal.notifications.backoff' => [10, 30, 60],
            'customer_portal.notifications.timeout' => 30,
            'customer_portal.notifications.email.enabled' => true,
            'customer_portal.notifications.email.types' => [
                'ticket.created' => true,
                'ticket.reply' => true,
                'ticket.status_changed' => true,
                'ticket.reopened' => true,
                'project.published' => true,
                'project.status_changed' => true,
            ],
        ]);

        $this->openStatus = ProjectStatus::firstOrCreate(
            ['name' => 'Open'],
            ['type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true]
        );
        $this->completedStatus = ProjectStatus::firstOrCreate(
            ['name' => 'Completed'],
            ['type' => ProjectStatus::TYPE_COMPLETED, 'sort_order' => 2, 'is_active' => true, 'is_completed' => true]
        );
        $this->defaultStage = ProjectStage::firstOrCreate(
            ['name' => 'Planning'],
            ['sort_order' => 1, 'is_active' => true]
        );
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
            'name' => 'Acme Customer',
            'email' => 'customer-' . uniqid() . '@example.test',
            'username' => 'cust_' . uniqid(),
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'login_enabled' => true,
        ], $overrides));
    }

    private function createProject(Customer $customer, array $overrides = []): Project
    {
        return Project::create(array_merge([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Portal Project ' . uniqid(),
            'customer_id' => $customer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->openStatus->id,
            'project_stage_id' => $this->defaultStage->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ], $overrides));
    }

    private function createTicket(Customer $customer, Project $project): Ticket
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
            'subject' => 'Email Test Ticket',
            'description' => 'Email test description',
            'created_by_type' => User::class,
            'created_by_id' => $staff->id,
        ]);
    }

    public function test_customer_email_routing_uses_only_validated_email_and_never_username(): void
    {
        $valid = $this->createCustomer(['email' => '  billing@acme.test  ', 'username' => 'user@acme.test']);
        $nullEmail = $this->createCustomer(['email' => null, 'username' => 'valid-email@acme.test']);
        $emptyEmail = $this->createCustomer(['email' => '', 'username' => 'valid-email2@acme.test']);
        $whitespaceEmail = $this->createCustomer(['email' => "   \t ", 'username' => 'valid-email3@acme.test']);
        $invalidEmail = $this->createCustomer(['email' => 'not-an-email', 'username' => 'valid-email4@acme.test']);
        $sameEmailAndUsername = $this->createCustomer(['email' => 'same@acme.test', 'username' => 'same@acme.test']);

        $this->assertSame('billing@acme.test', $valid->routeNotificationForMail());
        $this->assertNull($nullEmail->routeNotificationForMail());
        $this->assertNull($emptyEmail->routeNotificationForMail());
        $this->assertNull($whitespaceEmail->routeNotificationForMail());
        $this->assertNull($invalidEmail->routeNotificationForMail());
        $this->assertSame('same@acme.test', $sameEmailAndUsername->routeNotificationForMail());

        $notification = new CustomerPortalNotification(
            customerId: (int) $valid->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Project Published',
            message: 'Your project is live.',
        );

        $this->assertSame([CustomerDatabaseChannel::class, 'mail'], $notification->via($valid));
        $this->assertSame([CustomerDatabaseChannel::class, 'mail'], $notification->via($sameEmailAndUsername));

        foreach ([$nullEmail, $emptyEmail, $whitespaceEmail, $invalidEmail] as $withoutEmail) {
            $n = new CustomerPortalNotification(
                customerId: (int) $withoutEmail->id,
                type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
                title: 'Project Published',
                message: 'Your project is live.',
            );
            $this->assertSame([CustomerDatabaseChannel::class], $n->via($withoutEmail));
        }
    }

    public function test_email_configuration_switches_control_mail_channel_without_disabling_database_channel(): void
    {
        $customer = $this->createCustomer();
        $notification = new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_TICKET_CREATED,
            title: 'New ticket created',
            message: 'Ticket created.',
        );

        $this->assertSame([CustomerDatabaseChannel::class, 'mail'], $notification->via($customer));

        config(['customer_portal.notifications.email.enabled' => false]);
        $this->assertSame([CustomerDatabaseChannel::class], $notification->via($customer));

        config([
            'customer_portal.notifications.email.enabled' => true,
            'customer_portal.notifications.email.types' => array_merge(
                (array) config('customer_portal.notifications.email.types', []),
                ['ticket.created' => false]
            ),
        ]);
        $this->assertSame([CustomerDatabaseChannel::class], $notification->via($customer));
    }

    public function test_email_rendering_uses_shared_layout_escapes_html_and_validates_action_url(): void
    {
        $customer = $this->createCustomer(['name' => 'Jane <script>alert(1)</script>']);
        $project = $this->createProject($customer, ['name' => 'Apollo']);

        $notification = new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
            title: "Project Status <img src=x onerror=alert(1)>\r\nInjected",
            message: "Line one <b>bold</b>\nLine two",
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            data: [
                'project_id' => (int) $project->id,
                'project_name' => 'Apollo',
                'previous_status_name' => 'Open',
                'new_status_name' => 'Completed',
                'internal_secret' => 'MUST_NOT_APPEAR',
            ],
            dedupeKey: 'project:1:status-change:99',
        );

        $mailMessage = $notification->toMail($customer);
        $this->assertStringNotContainsString("\r", $mailMessage->subject);
        $this->assertStringNotContainsString("\n", $mailMessage->subject);
        $this->assertStringStartsWith('[PMS Portal] ', $mailMessage->subject);

        $html = view($mailMessage->view, array_merge($mailMessage->viewData, ['notifiable' => $customer]))->render();

        $this->assertStringContainsString('CUSTOMER PORTAL', $html);
        $this->assertStringContainsString('Dear Jane &lt;script&gt;alert(1)&lt;/script&gt;,', $html);
        $this->assertStringContainsString("Line one &lt;b&gt;bold&lt;/b&gt;<br />\nLine two", $html);
        $this->assertStringContainsString('Notification Details', $html);
        $this->assertStringContainsString('Apollo', $html);
        $this->assertStringContainsString('Open', $html);
        $this->assertStringContainsString('Completed', $html);
        $this->assertStringContainsString("https://pms.example.test/c-portal/projects/{$project->id}", $html);
        $this->assertStringContainsString('View Project &rarr;', $html);
        $this->assertStringNotContainsString('MUST_NOT_APPEAR', $html);
        $this->assertStringNotContainsString('project:1:status-change:99', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);

        // Invalid external action URL must be omitted
        $tampered = new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Tampered URL',
            message: 'Test',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: 'https://evil.example.test/phish',
            data: [],
        );

        $tamperedMail = $tampered->toMail($customer);
        $tamperedHtml = view($tamperedMail->view, array_merge($tamperedMail->viewData, ['notifiable' => $customer]))->render();
        $this->assertStringNotContainsString('evil.example.test', $tamperedHtml);
        $this->assertStringNotContainsString('View Project', $tamperedHtml);
        $this->assertStringNotContainsString('Notification Details', $tamperedHtml);
    }

    private function sentEmails(): \Illuminate\Support\Collection
    {
        return app('mailer')->getSymfonyTransport()->messages();
    }

    private function flushSentEmails(): void
    {
        app('mailer')->getSymfonyTransport()->flush();
    }

    public function test_valid_customer_dispatches_separate_database_and_mail_jobs_while_missing_email_dispatches_only_database(): void
    {
        $this->flushSentEmails();

        $withEmail = $this->createCustomer(['email' => 'valid@acme.test']);
        $withoutEmail = $this->createCustomer(['email' => null, 'username' => 'user@acme.test']);
        $projectA = $this->createProject($withEmail);
        $projectB = $this->createProject($withoutEmail);
        CustomerNotification::query()->delete();

        $withEmail->notify(new CustomerPortalNotification(
            customerId: (int) $withEmail->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'New project available',
            message: 'Project A is ready.',
            referenceType: Project::class,
            referenceId: (int) $projectA->id,
            actionUrl: route('customer.projects.show', $projectA, false),
            dedupeKey: "project:{$projectA->id}:published:created",
        ));

        $this->assertSame(2, DB::table('jobs')->count());

        $withoutEmail->notify(new CustomerPortalNotification(
            customerId: (int) $withoutEmail->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'New project available',
            message: 'Project B is ready.',
            referenceType: Project::class,
            referenceId: (int) $projectB->id,
            actionUrl: route('customer.projects.show', $projectB, false),
            dedupeKey: "project:{$projectB->id}:published:created",
        ));

        $this->assertSame(3, DB::table('jobs')->count());

        Artisan::call('queue:work', ['--stop-when-empty' => true]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, CustomerNotification::query()->forCustomer($withEmail)->count());
        $this->assertSame(1, CustomerNotification::query()->forCustomer($withoutEmail)->count());

        $sent = $this->sentEmails();
        $this->assertCount(1, $sent);
        $toAddresses = array_map(fn (Address $addr) => $addr->getAddress(), $sent->first()->getOriginalMessage()->getTo());
        $this->assertSame(['valid@acme.test'], $toAddresses);
    }

    public function test_execution_time_should_send_skips_mail_when_email_removed_invalidated_disabled_or_reference_inaccessible(): void
    {
        $this->flushSentEmails();

        $customerA = $this->createCustomer(['email' => 'initial@acme.test']);
        $customerB = $this->createCustomer(['email' => 'other@acme.test']);
        $project = $this->createProject($customerA);
        $ticket = $this->createTicket($customerA, $project);
        CustomerNotification::query()->delete();

        // 1. Email changed after dispatch -> uses current valid DB email
        $customerA->notify(new CustomerPortalNotification(
            customerId: (int) $customerA->id,
            type: CustomerNotification::TYPE_TICKET_CREATED,
            title: 'New ticket created',
            message: 'Ticket created.',
            referenceType: Ticket::class,
            referenceId: (int) $ticket->id,
            actionUrl: route('customer.tickets.show', $ticket, false),
            dedupeKey: "ticket:{$ticket->id}:created",
        ));
        $customerA->update(['email' => 'updated@acme.test']);
        Artisan::call('queue:work', ['--stop-when-empty' => true]);

        $this->assertSame(1, CustomerNotification::query()->forCustomer($customerA)->count());
        $this->assertCount(1, $this->sentEmails());
        $toAddresses = array_map(
            fn (Address $addr) => $addr->getAddress(),
            $this->sentEmails()->first()->getOriginalMessage()->getTo()
        );
        $this->assertSame(['updated@acme.test'], $toAddresses);

        // 2. Email removed after dispatch -> skips mail, keeps in-app
        $customerA->update(['email' => 'restored@acme.test']);
        $customerA->notify(new CustomerPortalNotification(
            customerId: (int) $customerA->id,
            type: CustomerNotification::TYPE_TICKET_REPLY,
            title: 'New ticket reply',
            message: 'Reply added.',
            referenceType: Ticket::class,
            referenceId: (int) $ticket->id,
            actionUrl: route('customer.tickets.show', $ticket, false),
            dedupeKey: "ticket:{$ticket->id}:reply:1",
        ));
        $customerA->update(['email' => null]);
        Artisan::call('queue:work', ['--stop-when-empty' => true]);
        $this->assertCount(1, $this->sentEmails());
        $this->assertSame(2, CustomerNotification::query()->forCustomer($customerA)->count());

        // 3. Project made private after dispatch -> skips both
        $customerA->update(['email' => 'restored@acme.test']);
        $customerA->notify(new CustomerPortalNotification(
            customerId: (int) $customerA->id,
            type: CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
            title: 'Project updated',
            message: 'Status changed.',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            dedupeKey: "project:{$project->id}:status-change:1",
        ));
        $project->update(['is_public' => false]);
        Artisan::call('queue:work', ['--stop-when-empty' => true]);
        $this->assertCount(1, $this->sentEmails());
        $this->assertSame(2, CustomerNotification::query()->forCustomer($customerA)->count());

        // 4. Ownership changed after dispatch -> skips both
        $project->update(['is_public' => true]);
        $customerA->notify(new CustomerPortalNotification(
            customerId: (int) $customerA->id,
            type: CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
            title: 'Project updated 2',
            message: 'Status changed 2.',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            dedupeKey: "project:{$project->id}:status-change:2",
        ));
        $project->update(['customer_id' => $customerB->id]);
        Artisan::call('queue:work', ['--stop-when-empty' => true]);
        $this->assertCount(1, $this->sentEmails());
        $this->assertSame(0, CustomerNotification::query()->forCustomer($customerB)->count());

        // 5. Email disabled after dispatch -> skips mail
        $customerB->notify(new CustomerPortalNotification(
            customerId: (int) $customerB->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Project published',
            message: 'Published.',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            dedupeKey: "project:{$project->id}:published:2",
        ));
        config(['customer_portal.notifications.email.enabled' => false]);
        Artisan::call('queue:work', ['--stop-when-empty' => true]);
        $this->assertCount(1, $this->sentEmails());
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customerB)->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_all_six_supported_notification_types_deliver_via_queue_integration(): void
    {
        $this->flushSentEmails();

        $staff = User::factory()->create([
            'is_super_admin' => true,
            'is_active' => true,
            'delete_status' => false,
        ]);
        $customer = $this->createCustomer(['email' => 'portal-user@acme.test']);
        $project = $this->createProject($customer, ['is_public' => false]);
        CustomerNotification::query()->delete();

        $projectServices = app(ProjectServices::class);
        $ticketService = app(TicketService::class);

        // 1. project.published
        $this->actingAs($staff)
            ->putJson(route('projects.settings.notifications.update', $project), ['is_public' => true])
            ->assertOk();
        $this->assertSame(2, DB::table('jobs')->count(), 'After project.published');

        // 2. project.status_changed
        $projectServices->updateStatus($project->fresh(), $this->completedStatus->id, null, null, $staff);
        $this->assertSame(4, DB::table('jobs')->count(), 'After project.status_changed');

        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketStatusSeeder::class);
        $category = TicketCategory::query()->firstOrFail();
        $inProgressStatus = TicketStatus::where('type', TicketStatus::TYPE_IN_PROGRESS)->firstOrFail();
        $resolvedStatus = TicketStatus::where('type', TicketStatus::TYPE_RESOLVED)->firstOrFail();

        // 3. ticket.created
        $ticket = $ticketService->create($staff, [
            'project_id' => $project->id,
            'customer_id' => $customer->id,
            'category_id' => $category->id,
            'subject' => 'Integration Ticket',
            'description' => 'Integration description',
            'priority' => Ticket::PRIORITY_MEDIUM,
        ]);
        $this->assertSame(6, DB::table('jobs')->count(), 'After ticket.created');

        // 4. ticket.reply
        $ticketService->replyToTicket($staff, (int) $ticket->id, [
            'body' => 'Public staff response',
            'message_type' => \App\Models\TicketMessage::TYPE_STAFF_REPLY,
        ]);
        $this->assertSame(8, DB::table('jobs')->count(), 'After ticket.reply');

        // 5. ticket.status_changed
        $ticketService->updateTicketStatus($staff, (int) $ticket->id, (int) $resolvedStatus->id, 'Issue resolved');
        $this->assertSame(10, DB::table('jobs')->count(), 'After ticket.status_changed');

        // 6. ticket.reopened
        $ticketService->updateTicketStatus($staff, (int) $ticket->id, (int) $inProgressStatus->id, 'Reopening for follow-up');
        $this->assertSame(12, DB::table('jobs')->count(), 'After ticket.reopened');

        Artisan::call('queue:work', ['--stop-when-empty' => true]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(6, CustomerNotification::query()->forCustomer($customer)->count());
        $this->assertCount(6, $this->sentEmails());
    }

    public function test_customer_contact_email_is_never_used_as_fallback_when_customer_email_is_missing(): void
    {
        $this->flushSentEmails();

        $customer = $this->createCustomer(['email' => null, 'username' => 'contact-owner@acme.test']);
        CustomerContact::create([
            'customer_id' => $customer->id,
            'name' => 'Primary Contact',
            'email' => 'contact-only@acme.test',
            'is_primary' => true,
        ]);
        $project = $this->createProject($customer);
        CustomerNotification::query()->delete();

        $customer->notify(new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Project published',
            message: 'Project is live.',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            dedupeKey: "project:{$project->id}:published:contact-test",
        ));

        $this->assertSame(1, DB::table('jobs')->count());

        Artisan::call('queue:work', ['--stop-when-empty' => true]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());
        $this->assertCount(0, $this->sentEmails());
    }

    public function test_action_url_security_rejects_untrusted_urls_and_uses_trusted_app_url_origin(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProject($customer);
        $otherProject = $this->createProject($customer);
        $ticket = $this->createTicket($customer, $project);

        $validProjectUrl = (new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Valid Project',
            message: 'Msg',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: "/c-portal/projects/{$project->id}",
        ))->toMail($customer);
        $this->assertSame("https://pms.example.test/c-portal/projects/{$project->id}", $validProjectUrl->viewData['url']);

        $validTicketUrl = (new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_TICKET_CREATED,
            title: 'Valid Ticket',
            message: 'Msg',
            referenceType: Ticket::class,
            referenceId: (int) $ticket->id,
            actionUrl: "/c-portal/tickets/{$ticket->id}",
        ))->toMail($customer);
        $this->assertSame("https://pms.example.test/c-portal/tickets/{$ticket->id}", $validTicketUrl->viewData['url']);

        $rejectedUrls = [
            null,
            '',
            'https://evil.example.test/phish',
            '//evil.example.test/phish',
            '/tasks/123',
            "/c-portal/projects/{$otherProject->id}",
            '/c-portal/unknown-route',
            "/c-portal/projects/{$project->id}\nX-Test: 1",
            "/c-portal\\projects/{$project->id}",
        ];

        foreach ($rejectedUrls as $badUrl) {
            $mail = (new CustomerPortalNotification(
                customerId: (int) $customer->id,
                type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
                title: 'Rejected URL',
                message: 'Msg',
                referenceType: Project::class,
                referenceId: (int) $project->id,
                actionUrl: $badUrl,
            ))->toMail($customer);

            $this->assertNull($mail->viewData['url'], 'Expected rejected URL to resolve to null: ' . var_export($badUrl, true));
        }
    }

    public function test_mail_channel_automatic_retry_and_permanent_failure_with_manual_retry_and_channel_isolation(): void
    {
        $this->flushSentEmails();

        $customer = $this->createCustomer(['email' => 'retry-customer@acme.test']);
        $project = $this->createProject($customer);
        CustomerNotification::query()->delete();

        $shouldFailMail = true;
        $realMailChannel = app(MailChannel::class);
        $mockMailChannel = $this->mock(MailChannel::class, function ($mock) use (&$shouldFailMail, $realMailChannel) {
            $mock->shouldReceive('send')->andReturnUsing(function ($notifiable, $notification) use (&$shouldFailMail, $realMailChannel) {
                if ($shouldFailMail) {
                    throw new RuntimeException('Simulated SMTP connection timeout');
                }

                return $realMailChannel->send($notifiable, $notification);
            });
        });
        $this->app->instance(MailChannel::class, $mockMailChannel);

        $customer->notify(new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Retry Mail Test',
            message: 'Testing independent mail retry.',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            dedupeKey: "project:{$project->id}:published:mail-retry",
        ));

        // 2 independent jobs: 1 database + 1 mail
        $this->assertSame(2, DB::table('jobs')->count());

        // 1st job (CustomerDatabaseChannel) succeeds independently
        Artisan::call('queue:work', ['--once' => true]);
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());
        $this->assertSame(1, DB::table('jobs')->count());

        // 2nd job (MailChannel) fails 1st attempt -> released for retry with attempts=1
        try {
            Artisan::call('queue:work', ['--once' => true]);
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated SMTP connection timeout', $e->getMessage());
        }

        $releasedMailJob = DB::table('jobs')->first();
        $this->assertNotNull($releasedMailJob);
        $this->assertSame(1, (int) $releasedMailJob->attempts);

        // Travel past 10s backoff, restore mail transport, and process 2nd attempt
        $shouldFailMail = false;
        $this->travel(11)->seconds();
        Artisan::call('queue:work', ['--once' => true]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertCount(1, $this->sentEmails());
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());

        // Now test permanent failure (3 exhausted attempts -> failed_jobs -> manual queue:retry)
        $this->flushSentEmails();
        $shouldFailMail = true;

        $customer->notify(new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
            title: 'Permanent Mail Failure Test',
            message: 'Testing failed_jobs and manual retry.',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            dedupeKey: "project:{$project->id}:status-change:mail-perm-fail",
        ));

        // Process database job
        Artisan::call('queue:work', ['--once' => true]);
        $this->assertSame(2, CustomerNotification::query()->forCustomer($customer)->count());

        // Exhaust all 3 mail attempts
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
        $this->assertCount(0, $this->sentEmails());
        // In-app notification remains intact
        $this->assertSame(2, CustomerNotification::query()->forCustomer($customer)->count());

        // Restore transport and manually retry failed mail job
        $shouldFailMail = false;
        $failedUuid = (string) DB::table('failed_jobs')->value('uuid');
        Artisan::call('queue:retry', ['id' => [$failedUuid]]);
        Artisan::call('queue:work', ['--stop-when-empty' => true]);

        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertCount(1, $this->sentEmails());
    }

    public function test_database_channel_failure_does_not_prevent_independent_mail_delivery(): void
    {
        $this->flushSentEmails();

        $customer = $this->createCustomer(['email' => 'db-fail@acme.test']);
        $project = $this->createProject($customer);
        CustomerNotification::query()->delete();

        $realService = app(CustomerNotificationService::class);
        $mockService = $this->mock(CustomerNotificationService::class, function ($mock) use ($realService) {
            $mock->shouldReceive('isCustomerEligible')->andReturnUsing(fn ($c) => $realService->isCustomerEligible($c));
            $mock->shouldReceive('isReferenceAccessible')->andReturnUsing(fn ($c, $r) => $realService->isReferenceAccessible($c, $r));
            $mock->shouldReceive('resolveDeliverableContext')->andReturnUsing(fn (...$args) => $realService->resolveDeliverableContext(...$args));
            $mock->shouldReceive('validateActionUrl')->andReturnUsing(fn (...$args) => $realService->validateActionUrl(...$args));
            $mock->shouldReceive('createForCustomer')->andThrow(new RuntimeException('Simulated DB notification failure'));
        });
        $this->app->instance(CustomerNotificationService::class, $mockService);

        $customer->notify(new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
            title: 'Independent Mail Delivery',
            message: 'Mail should still deliver when DB channel fails.',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            dedupeKey: "project:{$project->id}:published:db-fail",
        ));

        // 1st job (database) fails
        try {
            Artisan::call('queue:work', ['--once' => true]);
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated DB notification failure', $e->getMessage());
        }

        // 2nd job (mail) succeeds independently
        Artisan::call('queue:work', ['--once' => true]);

        $this->assertSame(0, CustomerNotification::query()->forCustomer($customer)->count());
        $this->assertCount(1, $this->sentEmails());
    }

    public function test_multiple_queued_status_transitions_preserve_original_email_snapshots(): void
    {
        $this->flushSentEmails();

        $customer = $this->createCustomer(['email' => 'snapshots@acme.test']);
        $project = $this->createProject($customer, ['name' => 'Snapshot Project']);
        CustomerNotification::query()->delete();

        $customer->notify(new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
            title: 'Project status updated',
            message: 'Status changed from Open to In Progress.',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            data: ['project_name' => 'Snapshot Project', 'previous_status_name' => 'Open', 'new_status_name' => 'In Progress'],
            dedupeKey: "project:{$project->id}:status-change:301",
        ));

        $customer->notify(new CustomerPortalNotification(
            customerId: (int) $customer->id,
            type: CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
            title: 'Project completed',
            message: 'Your project Snapshot Project has been marked as completed.',
            referenceType: Project::class,
            referenceId: (int) $project->id,
            actionUrl: route('customer.projects.show', $project, false),
            data: ['project_name' => 'Snapshot Project', 'previous_status_name' => 'In Progress', 'new_status_name' => 'Completed'],
            dedupeKey: "project:{$project->id}:status-change:302",
        ));

        Artisan::call('queue:work', ['--stop-when-empty' => true]);

        $emails = $this->sentEmails();
        $this->assertCount(2, $emails);
        $this->assertSame('[PMS Portal] Project status updated', $emails[0]->getOriginalMessage()->getSubject());
        $this->assertStringContainsString('Open to In Progress', (string) $emails[0]->getOriginalMessage()->getHtmlBody());
        $this->assertSame('[PMS Portal] Project completed', $emails[1]->getOriginalMessage()->getSubject());
        $this->assertStringContainsString('marked as completed', (string) $emails[1]->getOriginalMessage()->getHtmlBody());
    }
}
