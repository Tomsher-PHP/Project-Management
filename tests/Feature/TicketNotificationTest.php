<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ProjectStatus;
use App\Models\TicketMessage;
use App\Models\TicketStatus;
use App\Models\User;
use App\Models\UserNotificationSetting;
use App\Notifications\TaskAssignedNotification;
use App\Services\CustomerPortal\TicketService as CustomerPortalTicketService;
use App\Services\TicketService;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TicketNotificationTest extends TestCase
{
    use DatabaseTransactions;

    protected TicketStatus $openStatus;
    protected TicketStatus $inProgressStatus;
    protected TicketStatus $awaitingCustomerStatus;
    protected TicketStatus $resolvedStatus;
    protected ProjectStatus $projectOpenStatus;
    protected Customer $customer;
    protected Project $project;
    protected Project $otherProject;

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

        $this->openStatus = TicketStatus::query()->active()->default()->ofType(TicketStatus::TYPE_OPEN)->firstOrFail();
        $this->inProgressStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_IN_PROGRESS)->firstOrFail();
        $this->awaitingCustomerStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_AWAITING_CUSTOMER)->firstOrFail();
        $this->resolvedStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_RESOLVED)->firstOrFail();

        $this->projectOpenStatus = ProjectStatus::firstOrCreate(
            ['name' => 'Ticket Notify Test Open'],
            ['code' => '997001', 'color' => '#3B82F6', 'type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true, 'is_completed' => false]
        );

        $this->customer = Customer::create([
            'customer_code' => 'CUST-' . substr(uniqid(), -6),
            'name' => 'Notify Customer',
            'email' => 'notify-customer-' . uniqid() . '@example.com',
            'is_active' => true,
            'login_enabled' => true,
        ]);

        $this->project = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Notify Project A',
            'customer_id' => $this->customer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
        ]);

        $this->otherProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Notify Project B',
            'customer_id' => $this->customer->id,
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
            'delete_status' => false,
            'is_super_admin' => $isSuperAdmin,
        ]);

        if (! empty($permissions)) {
            $user->givePermissionTo($permissions);
        }

        return $user;
    }

    protected function addMember(Project $project, User $user, bool $isActive = true): void
    {
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'role' => 'member',
            'is_active' => $isActive,
        ]);
    }

    public function test_ticket_created_notifies_only_accessible_users_with_enabled_settings(): void
    {
        $superAdmin = $this->makeEmployee([], true, true);
        $viewAllUser = $this->makeEmployee(['ticket.view_all']);
        $projectMember = $this->makeEmployee(['ticket.view']);
        $otherProjectMember = $this->makeEmployee(['ticket.view']);
        $noPermUser = $this->makeEmployee([]);
        $inactiveMember = $this->makeEmployee(['ticket.view_all'], false);

        $this->addMember($this->project, $projectMember);
        $this->addMember($this->otherProject, $otherProjectMember);

        // Disable ticket_created for viewAllUser in user_notification_settings
        UserNotificationSetting::create([
            'user_id' => $viewAllUser->id,
            'action' => UserNotificationSetting::TICKET_CREATED,
            'in_app' => false,
            'mail' => false,
        ]);

        // Enable only in_app for projectMember
        UserNotificationSetting::create([
            'user_id' => $projectMember->id,
            'action' => UserNotificationSetting::TICKET_CREATED,
            'in_app' => true,
            'mail' => false,
        ]);

        Notification::fake();

        // 1. Customer creates ticket -> superAdmin & projectMember notified; viewAllUser disabled; others inaccessible
        $ticket = app(TicketService::class)->create($this->customer, [
            'project_id' => $this->project->id,
            'subject' => 'Customer Created Ticket',
            'description' => '<p>Need help</p>',
        ]);

        Notification::assertSentTo($superAdmin, TaskAssignedNotification::class, function ($notification) use ($superAdmin, $ticket) {
            $mail = $notification->toMail($superAdmin);

            return str_contains($mail->subject, $ticket->ticket_number)
                && str_contains($mail->subject, 'Customer Created Ticket');
        });
        Notification::assertSentTo($projectMember, TaskAssignedNotification::class, function ($notification, $channels) {
            return $channels === ['database', 'broadcast'];
        });
        Notification::assertNotSentTo($viewAllUser, TaskAssignedNotification::class);
        Notification::assertNotSentTo($otherProjectMember, TaskAssignedNotification::class);
        Notification::assertNotSentTo($noPermUser, TaskAssignedNotification::class);
        Notification::assertNotSentTo($inactiveMember, TaskAssignedNotification::class);

        // 2. User creates ticket -> actor is excluded, viewAllUser (now enabled) & superAdmin notified
        UserNotificationSetting::where('user_id', $viewAllUser->id)
            ->where('action', UserNotificationSetting::TICKET_CREATED)
            ->update(['in_app' => true, 'mail' => true]);

        Notification::fake();

        $creator = $this->makeEmployee(['ticket.view', 'ticket.create']);
        $this->addMember($this->project, $creator);

        app(TicketService::class)->create($creator, [
            'project_id' => $this->project->id,
            'subject' => 'Staff Created Ticket',
            'description' => '<p>Staff created</p>',
        ]);

        Notification::assertNotSentTo($creator, TaskAssignedNotification::class);
        Notification::assertSentTo($superAdmin, TaskAssignedNotification::class);
        Notification::assertSentTo($viewAllUser, TaskAssignedNotification::class);
        Notification::assertSentTo($projectMember, TaskAssignedNotification::class);
        Notification::assertNotSentTo($otherProjectMember, TaskAssignedNotification::class);
        $this->assertNotNull($ticket->id);
    }

    public function test_ticket_status_change_notifies_accessible_users_for_user_and_customer_actions(): void
    {
        $superAdmin = $this->makeEmployee([], true, true);
        $member = $this->makeEmployee(['ticket.view', 'ticket.edit']);
        $nonMember = $this->makeEmployee(['ticket.view']);

        $this->addMember($this->project, $member);

        Notification::fake();

        $ticket = app(TicketService::class)->create($this->customer, [
            'project_id' => $this->project->id,
            'subject' => 'Status Notify Ticket',
            'description' => '<p>Initial</p>',
        ]);

        // 1. User changes status -> superAdmin notified, actor ($member) excluded, nonMember excluded
        Notification::fake();
        app(TicketService::class)->updateTicketStatus($member, $ticket->id, $this->inProgressStatus->id);

        Notification::assertSentTo($superAdmin, TaskAssignedNotification::class, function ($notification) use ($superAdmin, $ticket) {
            $mail = $notification->toMail($superAdmin);

            return str_contains($mail->subject, $ticket->ticket_number)
                && str_contains($mail->subject, 'Status Notify Ticket');
        });
        Notification::assertNotSentTo($member, TaskAssignedNotification::class);
        Notification::assertNotSentTo($nonMember, TaskAssignedNotification::class);

        // 2. Customer cancels/closes/reopens -> both superAdmin and member notified
        app(TicketService::class)->updateTicketStatus($member, $ticket->id, $this->resolvedStatus->id);

        Notification::fake();
        app(CustomerPortalTicketService::class)->confirmResolution($this->customer, $ticket->id);

        Notification::assertSentTo($superAdmin, TaskAssignedNotification::class);
        Notification::assertSentTo($member, TaskAssignedNotification::class);
        Notification::assertNotSentTo($nonMember, TaskAssignedNotification::class);
    }

    public function test_ticket_reply_notifies_accessible_users_for_user_and_customer_replies(): void
    {
        $superAdmin = $this->makeEmployee([], true, true);
        $member = $this->makeEmployee(['ticket.view', 'ticket.reply']);
        $nonMember = $this->makeEmployee(['ticket.view']);
        $mutedMember = $this->makeEmployee(['ticket.view']);

        $this->addMember($this->project, $member);
        $this->addMember($this->project, $mutedMember);

        UserNotificationSetting::create([
            'user_id' => $mutedMember->id,
            'action' => UserNotificationSetting::TICKET_REPLY,
            'in_app' => false,
            'mail' => false,
        ]);

        Notification::fake();

        $ticket = app(TicketService::class)->create($this->customer, [
            'project_id' => $this->project->id,
            'subject' => 'Reply Notify Ticket',
            'description' => '<p>Initial</p>',
        ]);

        // 1. User replies -> superAdmin notified, actor ($member) excluded, mutedMember & nonMember excluded
        Notification::fake();
        app(TicketService::class)->replyToTicket($member, $ticket->id, [
            'message_type' => TicketMessage::TYPE_STAFF_REPLY,
            'body' => '<p>Staff reply</p>',
        ]);

        Notification::assertSentTo($superAdmin, TaskAssignedNotification::class, function ($notification) use ($superAdmin, $ticket) {
            $mail = $notification->toMail($superAdmin);

            return str_contains($mail->subject, $ticket->ticket_number)
                && str_contains($mail->subject, 'Reply Notify Ticket');
        });
        Notification::assertNotSentTo($member, TaskAssignedNotification::class);
        Notification::assertNotSentTo($mutedMember, TaskAssignedNotification::class);
        Notification::assertNotSentTo($nonMember, TaskAssignedNotification::class);

        // 2. Customer replies -> superAdmin & member notified, mutedMember & nonMember excluded
        Notification::fake();
        app(CustomerPortalTicketService::class)->replyToTicket($this->customer, $ticket->id, [
            'body' => '<p>Customer reply</p>',
        ]);

        Notification::assertSentTo($superAdmin, TaskAssignedNotification::class);
        Notification::assertSentTo($member, TaskAssignedNotification::class);
        Notification::assertNotSentTo($mutedMember, TaskAssignedNotification::class);
        Notification::assertNotSentTo($nonMember, TaskAssignedNotification::class);
    }
}
