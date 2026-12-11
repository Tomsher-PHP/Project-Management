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
use App\Models\TicketCategory;
use App\Models\TicketStatus;
use App\Models\TicketTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TicketTaskStoreEndpointTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $unauthorisedUser;
    private Project $project;
    private TicketCategory $category;
    private TicketStatus $openStatus;
    private TicketStatus $closedStatus;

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

        $this->closedStatus = TicketStatus::create([
            'name' => 'Closed',
            'code' => '200006',
            'type' => TicketStatus::TYPE_CLOSED,
            'sort_order' => 6,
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

        $this->unauthorisedUser = User::factory()->create(['is_active' => true]);
        $this->unauthorisedUser->givePermissionTo(['ticket.view_all']);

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
    }

    private function makeTicket(TicketStatus $status, string $ticketNumber): Ticket
    {
        $ticket = new Ticket([
            'category_id' => $this->category->id,
            'status_id' => $status->id,
            'subject' => 'Endpoint test issue',
            'description' => '<p>Ticket details</p>',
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

    public function test_successful_ticket_task_creation_through_endpoint(): void
    {
        $ticket = $this->makeTicket($this->openStatus, 'TKT-000025');

        $response = $this->actingAs($this->admin)->postJson(route('tickets.tasks.store', $ticket->id), [
            'name' => 'Investigate endpoint issue',
            'code' => 'HACKED-999',
            'current_assignee_ids' => [$this->admin->id],
            'due_date_time' => now()->addDay()->format('Y-m-d H:i:s'),
        ]);

        $response->assertCreated()
            ->assertJson([
                'status' => true,
                'message' => 'Task created successfully.',
                'ticket_id' => $ticket->id,
                'created_count' => 1,
                'tasks' => [
                    [
                        'code' => 'TKT-000025-01',
                        'name' => 'Investigate endpoint issue',
                    ],
                ],
            ]);

        $task = Task::findOrFail($response->json('task_id'));
        $this->assertSame($this->project->id, $task->project_id);
        $this->assertSame('TKT-000025-01', $task->code);
        $this->assertTrue(TicketTask::where('ticket_id', $ticket->id)->where('task_id', $task->id)->exists());
    }

    public function test_unauthorised_or_invalid_ticket_task_creation_is_rejected(): void
    {
        $openTicket = $this->makeTicket($this->openStatus, 'TKT-000026');
        $closedTicket = $this->makeTicket($this->closedStatus, 'TKT-000027');

        // Unauthorised user without task.create receives 403
        $this->actingAs($this->unauthorisedUser)
            ->postJson(route('tickets.tasks.store', $openTicket->id), [
                'name' => 'Should fail',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i:s'),
            ])
            ->assertForbidden();

        // Restricted closed ticket receives 422
        $this->actingAs($this->admin)
            ->postJson(route('tickets.tasks.store', $closedTicket->id), [
                'name' => 'Should fail on closed ticket',
                'due_date_time' => now()->addDay()->format('Y-m-d H:i:s'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        // Missing required due_date_time & invalid assignee receive 422
        $this->actingAs($this->admin)
            ->postJson(route('tickets.tasks.store', $openTicket->id), [
                'name' => 'Missing due date',
                'current_assignee_ids' => [$this->unauthorisedUser->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['due_date_time', 'current_assignee_ids.0']);
    }
}
