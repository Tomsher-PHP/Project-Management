<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ProjectStatus;
use App\Models\Task;
use App\Models\TaskMode;
use App\Models\TaskStatus;
use App\Models\TaskType;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketCategory;
use App\Models\TicketStatus;
use App\Models\TicketTask;
use App\Models\User;
use App\Services\TicketActivityService;
use App\Services\TicketService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TicketTaskCreationServiceTest extends TestCase
{
    use RefreshDatabase;

    private TicketService $ticketService;
    private User $admin;
    private User $memberTwo;
    private User $outsider;
    private Project $project;
    private TicketCategory $category;
    private TicketStatus $openStatus;
    private TicketStatus $resolvedStatus;
    private TicketStatus $closedStatus;
    private TicketStatus $cancelledStatus;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['task.create', 'ticket.view', 'ticket.view_all'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $projectStatus = ProjectStatus::create([
            'name' => 'Open',
            'code' => 'open',
            'color' => '#6c757d',
            'type' => ProjectStatus::TYPE_OPEN,
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
            'is_system' => true,
        ]);

        TaskType::create([
            'name' => 'Normal',
            'code' => 'normal',
            'color' => '#a9aaa9',
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
            'is_system' => true,
        ]);

        TaskMode::create([
            'name' => 'New',
            'code' => 'new',
            'color' => '#3B82F6',
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
            'is_system' => true,
        ]);

        TaskStatus::create([
            'flow_type' => 'linear',
            'name' => 'Open',
            'code' => 'open',
            'color' => '#6c757d',
            'type' => 'pending',
            'sort_order' => 1,
            'is_default' => true,
            'is_completed' => false,
            'is_active' => true,
            'is_system' => true,
        ]);

        $this->openStatus = TicketStatus::create([
            'name' => 'Open',
            'code' => '200001',
            'type' => TicketStatus::TYPE_OPEN,
            'sort_order' => 1,
            'is_default' => true,
            'is_system' => true,
            'is_active' => true,
        ]);

        $this->resolvedStatus = TicketStatus::create([
            'name' => 'Resolved',
            'code' => '200005',
            'type' => TicketStatus::TYPE_RESOLVED,
            'sort_order' => 5,
            'is_system' => true,
            'is_active' => true,
        ]);

        $this->closedStatus = TicketStatus::create([
            'name' => 'Closed',
            'code' => '200006',
            'type' => TicketStatus::TYPE_CLOSED,
            'sort_order' => 6,
            'is_system' => true,
            'is_active' => true,
        ]);

        $this->cancelledStatus = TicketStatus::create([
            'name' => 'Cancelled',
            'code' => '200007',
            'type' => TicketStatus::TYPE_CANCELLED,
            'sort_order' => 7,
            'is_system' => true,
            'is_active' => true,
        ]);

        $this->category = TicketCategory::create([
            'name' => 'Support',
            'code' => 'support',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'customer_code' => 'CUS00001',
            'name' => 'Test Customer',
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->givePermissionTo(['task.create', 'ticket.view', 'ticket.view_all']);

        $this->memberTwo = User::factory()->create(['is_active' => true]);
        $this->outsider = User::factory()->create(['is_active' => true]);

        $this->project = Project::create([
            'project_code' => '000010',
            'name' => 'Ticket Project',
            'customer_id' => $customer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $projectStatus->id,
            'estimated_time_seconds' => 3600,
            'default_task_estimate_seconds' => 1800,
            'default_billable' => true,
            'is_active' => true,
        ]);

        ProjectMember::create([
            'project_id' => $this->project->id,
            'user_id' => $this->admin->id,
            'is_active' => true,
        ]);

        ProjectMember::create([
            'project_id' => $this->project->id,
            'user_id' => $this->memberTwo->id,
            'is_active' => true,
        ]);

        $this->ticketService = app(TicketService::class);
    }

    private function makeTicket(TicketStatus $status, string $ticketNumber = 'TKT-000025'): Ticket
    {
        $ticket = new Ticket([
            'category_id' => $this->category->id,
            'status_id' => $status->id,
            'subject' => 'Login issue',
            'description' => '<p>Cannot sign in</p>',
            'priority' => Ticket::PRIORITY_MEDIUM,
        ]);
        $ticket->ticket_number = $ticketNumber;
        $ticket->customer_id = $this->project->customer_id;
        $ticket->project_id = $this->project->id;
        $ticket->created_by_type = User::class;
        $ticket->created_by_id = $this->admin->id;
        $ticket->save();

        return $ticket;
    }

    public function test_ticket_task_creation_generates_sequential_codes_mappings_and_updates_sequence(): void
    {
        $this->actingAs($this->admin);
        $ticket = $this->makeTicket($this->openStatus, 'TKT-000025');

        $tasks = $this->ticketService->createTaskForTicket($this->admin, $ticket->id, [
            'current_assignee_ids' => [$this->admin->id, $this->memberTwo->id],
            'due_date_time' => now()->addDay()->format('Y-m-d H:i:s'),
        ]);

        $this->assertCount(2, $tasks);
        $this->assertSame('TKT-000025-01', $tasks[0]->code);
        $this->assertSame('TKT-000025-02', $tasks[1]->code);
        $this->assertSame('TKT-000025 - Login issue', $tasks[0]->name);
        $this->assertSame('<p>Cannot sign in</p>', $tasks[0]->description);

        $ticket->refresh();
        $this->assertSame(2, $ticket->last_task_sequence);
        $this->assertSame(2, TicketTask::where('ticket_id', $ticket->id)->count());
        $this->assertSame(
            2,
            TicketActivity::where('ticket_id', $ticket->id)
                ->where('action', TicketActivity::ACTION_TASK_CREATED)
                ->where('is_internal', true)
                ->count()
        );
    }

    public function test_eligibility_validation_rejects_restricted_statuses_unauthorised_users_and_invalid_assignees(): void
    {
        $this->actingAs($this->admin);

        foreach ([$this->resolvedStatus, $this->closedStatus, $this->cancelledStatus] as $restrictedStatus) {
            $ticket = $this->makeTicket($restrictedStatus, 'TKT-0000' . $restrictedStatus->id);
            $this->assertFalse($this->ticketService->canCreateTaskForTicket($ticket->fresh(['status', 'project.projectStatus']), $this->admin));

            try {
                $this->ticketService->createTaskForTicket($this->admin, $ticket->id, [
                    'due_date_time' => now()->addDay()->format('Y-m-d H:i:s'),
                ]);
                $this->fail('Expected ValidationException for restricted status.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('status', $e->errors());
            }
        }

        // Unauthorised user without task.create
        $openTicket = $this->makeTicket($this->openStatus, 'TKT-000090');
        $this->assertFalse($this->ticketService->canCreateTaskForTicket($openTicket->fresh(['status', 'project.projectStatus']), $this->outsider));

        try {
            $this->ticketService->createTaskForTicket($this->outsider, $openTicket->id, [
                'due_date_time' => now()->addDay()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Expected 403 HttpException for unauthorised user.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Invalid project assignee
        try {
            $this->ticketService->createTaskForTicket($this->admin, $openTicket->id, [
                'current_assignee_ids' => [$this->outsider->id],
                'due_date_time' => now()->addDay()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Expected ValidationException for non-member assignee.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('current_assignee_ids', $e->errors());
        }
    }

    public function test_transaction_rollback_leaves_no_partial_tasks_mappings_or_sequence_updates(): void
    {
        $this->actingAs($this->admin);
        $ticket = $this->makeTicket($this->openStatus, 'TKT-000099');

        $mockActivity = $this->createMock(TicketActivityService::class);
        $mockActivity->method('record')->willThrowException(new RuntimeException('Simulated activity failure'));
        $this->app->instance(TicketActivityService::class, $mockActivity);

        $service = app(TicketService::class);

        try {
            $service->createTaskForTicket($this->admin, $ticket->id, [
                'due_date_time' => now()->addDay()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Expected RuntimeException to trigger rollback.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated activity failure', $e->getMessage());
        }

        $ticket->refresh();
        $this->assertSame(0, $ticket->last_task_sequence);
        $this->assertSame(0, Task::withTrashed()->count());
        $this->assertSame(0, TicketTask::count());
    }
}
