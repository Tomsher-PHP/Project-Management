<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskCodeGenerationIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $projectStatus = ProjectStatus::create([
            'name' => 'Open',
            'code' => 'open',
            'color' => '#6c757d',
            'type' => 'open',
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
            'is_system' => true,
        ]);

        $this->project = Project::create([
            'project_code' => '000010',
            'name' => 'Test Project',
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $projectStatus->id,
            'estimated_time_seconds' => 3600,
            'default_task_estimate_seconds' => 1800,
            'default_billable' => true,
            'is_active' => true,
        ]);
    }

    public function test_regular_task_code_continues_sequence_when_latest_task_has_ticket_code(): void
    {
        Task::create([
            'project_id' => $this->project->id,
            'name' => 'Regular Task 1',
            'code' => 'TSK-000010-00125',
        ]);

        Task::create([
            'project_id' => $this->project->id,
            'name' => 'Regular Task 2',
            'code' => 'TSK-000010-00126',
        ]);

        Task::create([
            'project_id' => $this->project->id,
            'name' => 'Ticket Task 1',
            'code' => 'TKT-000025-01',
        ]);

        Task::create([
            'project_id' => $this->project->id,
            'name' => 'Ticket Task 2',
            'code' => 'TKT-000026-01',
        ]);

        $nextRegularTask = Task::create([
            'project_id' => $this->project->id,
            'name' => 'Next Regular Task',
        ]);

        $this->assertSame('TSK-000010-00127', $nextRegularTask->code);
    }

    public function test_soft_deleted_regular_tasks_are_included_in_sequence_calculation(): void
    {
        $deletedRegularTask = Task::create([
            'project_id' => $this->project->id,
            'name' => 'Deleted Regular Task',
            'code' => 'TSK-000010-00126',
        ]);
        $deletedRegularTask->delete();

        Task::create([
            'project_id' => $this->project->id,
            'name' => 'Ticket Task',
            'code' => 'TKT-000025-01',
        ]);

        $nextRegularTask = Task::create([
            'project_id' => $this->project->id,
            'name' => 'Next Regular Task',
        ]);

        $this->assertSame('TSK-000010-00127', $nextRegularTask->code);
    }

    public function test_regular_task_code_starts_at_one_when_no_regular_task_exists(): void
    {
        Task::create([
            'project_id' => $this->project->id,
            'name' => 'Ticket Task Only',
            'code' => 'TKT-000025-09',
        ]);

        $firstRegularTask = Task::create([
            'project_id' => $this->project->id,
            'name' => 'First Regular Task',
        ]);

        $this->assertSame('TSK-000010-00001', $firstRegularTask->code);
    }

    public function test_explicitly_provided_ticket_task_code_is_not_overwritten(): void
    {
        $ticketTask = Task::create([
            'project_id' => $this->project->id,
            'name' => 'Explicit Ticket Task',
            'code' => 'TKT-000025-01',
        ]);

        $this->assertSame('TKT-000025-01', $ticketTask->code);
    }
}
