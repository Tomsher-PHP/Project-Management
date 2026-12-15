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

class TicketRelatedTasksTest extends TestCase
{
    use RefreshDatabase;

    public function test_related_tasks_visibility_respects_permissions_soft_deletes_and_restricted_ticket_statuses(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['task.create', 'task.view', 'task.view_all_tasks', 'ticket.view', 'ticket.view_all'] as $perm) {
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

        $taskStatus = TaskStatus::create([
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

        $closedStatus = TicketStatus::create([
            'name' => 'Closed',
            'code' => '200006',
            'type' => TicketStatus::TYPE_CLOSED,
            'sort_order' => 6,
            'is_system' => true,
            'is_active' => true,
        ]);

        $category = TicketCategory::create([
            'name' => 'Support',
            'code' => 'support',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'customer_code' => 'CUS00001',
            'name' => 'Test Customer',
            'is_active' => true,
        ]);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->givePermissionTo(['task.create', 'task.view', 'task.view_all_tasks', 'ticket.view', 'ticket.view_all']);

        $ticketOnlyUser = User::factory()->create(['is_active' => true]);
        $ticketOnlyUser->givePermissionTo(['ticket.view_all']);

        $project = Project::create([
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
            'project_id' => $project->id,
            'user_id' => $admin->id,
            'is_active' => true,
        ]);

        $ticket = new Ticket([
            'category_id' => $category->id,
            'status_id' => $closedStatus->id,
            'subject' => 'Closed ticket with tasks',
            'description' => '<p>Safe description</p><script>alert(1)</script>',
            'priority' => Ticket::PRIORITY_MEDIUM,
        ]);
        $ticket->ticket_number = 'TKT-000025';
        $ticket->customer_id = $customer->id;
        $ticket->project_id = $project->id;
        $ticket->created_by_type = User::class;
        $ticket->created_by_id = $admin->id;
        $ticket->save();

        $activeTask = Task::create([
            'project_id' => $project->id,
            'name' => 'Visible Linked Task',
            'code' => 'TKT-000025-01',
            'status_id' => $taskStatus->id,
            'current_assignee_id' => $admin->id,
        ]);

        $deletedTask = Task::create([
            'project_id' => $project->id,
            'name' => 'Deleted Linked Task',
            'code' => 'TKT-000025-02',
            'status_id' => $taskStatus->id,
        ]);
        $deletedTask->delete();

        TicketTask::create(['ticket_id' => $ticket->id, 'task_id' => $activeTask->id, 'linked_by' => $admin->id]);
        TicketTask::create(['ticket_id' => $ticket->id, 'task_id' => $deletedTask->id, 'linked_by' => $admin->id]);

        // Authorised internal user sees active task on closed ticket, but no Create Task button, and script tag is stripped
        $ajaxResponse = $this->actingAs($admin)
            ->getJson(route('tickets.show', $ticket->id));

        $ajaxResponse->assertOk()
            ->assertJsonPath('data.actions.can_create_task', false);

        $relatedTasksHtml = $ajaxResponse->json('data.related_tasks_html');
        $this->assertStringContainsString('TKT-000025-01', $relatedTasksHtml);
        $this->assertStringContainsString('Visible Linked Task', $relatedTasksHtml);
        $this->assertStringNotContainsString('TKT-000025-02', $relatedTasksHtml);
        $this->assertStringNotContainsString('data-ticket-create-task-trigger', $relatedTasksHtml);
        $this->assertStringNotContainsString('<script>', $ajaxResponse->json('data.ticket.description'));

        // User without task.view receives empty related tasks
        $noTaskViewResponse = $this->actingAs($ticketOnlyUser)
            ->getJson(route('tickets.show', $ticket->id));

        $noTaskViewResponse->assertOk();
        $this->assertStringNotContainsString('TKT-000025-01', $noTaskViewResponse->json('data.related_tasks_html'));
        $this->assertStringContainsString('No related tasks found.', $noTaskViewResponse->json('data.related_tasks_html'));
    }
}
