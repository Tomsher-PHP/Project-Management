<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ProjectStatusHistory;
use App\Models\ProjectTimeline;
use App\Models\User;
use App\Services\ProjectServices;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ProjectTimelineProgressTest extends TestCase
{
    use DatabaseTransactions;

    private ProjectServices $projectServices;
    private User $admin;
    private ProjectStatus $designStatus;
    private ProjectStatus $devStatus;
    private ProjectStatus $completedStatus;
    private ProjectStatus $completedAltStatus;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'constants.date_format' => 'd/m/Y',
            'constants.timezone' => 'Asia/Dubai',
        ]);

        $this->projectServices = app(ProjectServices::class);

        $this->admin = User::factory()->create([
            'is_super_admin' => true,
            'is_active' => true,
            'delete_status' => false,
        ]);

        $this->designStatus = ProjectStatus::create([
            'name' => 'Design Started',
            'type' => ProjectStatus::TYPE_IN_PROGRESS,
            'sort_order' => 1,
            'is_completed' => false,
            'is_active' => true,
        ]);

        $this->devStatus = ProjectStatus::create([
            'name' => 'Development Started',
            'type' => ProjectStatus::TYPE_IN_PROGRESS,
            'sort_order' => 2,
            'is_completed' => false,
            'is_active' => true,
        ]);

        $this->completedStatus = ProjectStatus::create([
            'name' => 'Completed',
            'type' => ProjectStatus::TYPE_COMPLETED,
            'sort_order' => 3,
            'is_completed' => true,
            'is_active' => true,
        ]);

        $this->completedAltStatus = ProjectStatus::create([
            'name' => 'Delivered',
            'type' => ProjectStatus::TYPE_COMPLETED,
            'sort_order' => 4,
            'is_completed' => true,
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createProjectWithTimeline(
        ProjectStatus $status,
        ?string $startDate = '2026-10-01',
        ?string $endDate = '2026-12-01',
        ?string $customerEndDate = '2026-12-15'
    ): Project {
        $project = Project::factory()->create([
            'status_id' => $status->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'customer_end_date' => $customerEndDate,
        ]);

        // Clear dummy status history created by ProjectFactory::configure()
        $project->statusHistories()->delete();

        ProjectTimeline::create([
            'project_id' => $project->id,
            'name' => 'Original Timeline',
            'type' => 'original',
            'status' => ProjectTimeline::STATUS_ACTIVE,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'customer_end_date' => $customerEndDate,
            'sort_order' => 1,
        ]);

        return $project->fresh(['projectStatus', 'projectTimelines']);
    }

    private function addStatusHistory(
        Project $project,
        ?ProjectStatus $fromStatus,
        ProjectStatus $toStatus,
        string $addedAtUtc
    ): ProjectStatusHistory {
        return ProjectStatusHistory::create([
            'project_id' => $project->id,
            'from_status_id' => $fromStatus?->id,
            'status_id' => $toStatus->id,
            'added_by' => $this->admin->id,
            'added_at' => $addedAtUtc,
        ]);
    }

    public function test_completion_date_retrieval_handles_reopen_recomplete_repeated_and_multiple_completed_statuses(): void
    {
        // Non-completed project returns null
        $project = $this->createProjectWithTimeline($this->designStatus);
        $this->addStatusHistory($project, null, $this->designStatus, '2026-10-01 06:00:00');
        $this->assertNull($this->projectServices->getActualCompletionDate($project));

        // Completed project returns latest transition into completed period
        $this->addStatusHistory($project, $this->designStatus, $this->devStatus, '2026-10-20 06:00:00');
        $this->addStatusHistory($project, $this->devStatus, $this->completedStatus, '2026-11-28 06:00:00');
        $project->update(['status_id' => $this->completedStatus->id]);
        $project->refresh();

        $this->assertSame('2026-11-28', $this->projectServices->getActualCompletionDate($project)?->toDateString());
        $multiCompletedTimelines = $this->projectServices->getTimelines($project);
        $this->assertSame('Completed', $multiCompletedTimelines['projectTimeline']['completion_status_name']);
        $this->assertSame('28/11/2026', $multiCompletedTimelines['projectTimeline']['completion_label']);

        // Repeated same completed status or another completed-category status retains original completion date
        $this->addStatusHistory($project, $this->completedStatus, $this->completedStatus, '2026-11-29 06:00:00');
        $this->addStatusHistory($project, $this->completedStatus, $this->completedAltStatus, '2026-11-30 06:00:00');
        $project->update(['status_id' => $this->completedAltStatus->id]);
        $project->refresh();

        $this->assertSame('2026-11-28', $this->projectServices->getActualCompletionDate($project)?->toDateString());
        $multiCompletedTimelines = $this->projectServices->getTimelines($project);
        $this->assertSame('Completed', $multiCompletedTimelines['projectTimeline']['completion_status_name']);
        $this->assertSame('28/11/2026', $multiCompletedTimelines['projectTimeline']['completion_label']);

        // Reopened project ignores previous completion date
        $this->addStatusHistory($project, $this->completedAltStatus, $this->devStatus, '2026-12-03 06:00:00');
        $project->update(['status_id' => $this->devStatus->id]);
        $project->refresh();

        $this->assertNull($this->projectServices->getActualCompletionDate($project));

        // Recompleted project uses latest valid completion transition
        $this->addStatusHistory($project, $this->devStatus, $this->completedStatus, '2026-12-10 06:00:00');
        $project->update(['status_id' => $this->completedStatus->id]);
        $project->refresh();

        $this->assertSame('2026-12-10', $this->projectServices->getActualCompletionDate($project)?->toDateString());
    }

    public function test_completion_date_retrieval_returns_null_for_missing_or_inconsistent_history(): void
    {
        // Completed without history
        $noHistoryProject = $this->createProjectWithTimeline($this->completedStatus);
        $this->assertNull($this->projectServices->getActualCompletionDate($noHistoryProject));

        // Contradictory history (current status != latest history status)
        $mismatchProject = $this->createProjectWithTimeline($this->completedStatus);
        $this->addStatusHistory($mismatchProject, $this->designStatus, $this->devStatus, '2026-11-10 06:00:00');
        $this->assertNull($this->projectServices->getActualCompletionDate($mismatchProject));

        // Incomplete history (only completed->completed after non-completed without entry transition)
        $incompleteProject = $this->createProjectWithTimeline($this->completedStatus);
        $this->addStatusHistory($incompleteProject, null, $this->devStatus, '2026-10-01 06:00:00');
        $this->addStatusHistory($incompleteProject, $this->completedStatus, $this->completedAltStatus, '2026-11-20 06:00:00');
        $incompleteProject->update(['status_id' => $this->completedAltStatus->id]);
        $incompleteProject->refresh();
        $this->assertNull($this->projectServices->getActualCompletionDate($incompleteProject));
    }

    public function test_in_progress_timeline_scenarios_match_expected_colors_percentages_and_labels(): void
    {
        $project = $this->createProjectWithTimeline($this->designStatus);

        // Scenario 1: Within both deadlines (2026-11-15)
        Carbon::setTestNow(Carbon::create(2026, 11, 15, 10, 0, 0, 'Asia/Dubai'));
        $timelines = $this->projectServices->getTimelines($project);

        $this->assertSame('blue', $timelines['projectTimeline']['color']);
        $this->assertSame(74, $timelines['projectTimeline']['percentage']);
        $this->assertSame('74% · 16 days left', $timelines['projectTimeline']['display_text']);

        $this->assertSame('blue', $timelines['customerTimeline']['color']);
        $this->assertSame(60, $timelines['customerTimeline']['percentage']);
        $this->assertSame('60% · 30 days left', $timelines['customerTimeline']['display_text']);

        // Scenario 2: Internal deadline exceeded, customer deadline 1 day left (2026-12-14)
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 10, 0, 0, 'Asia/Dubai'));
        $timelines = $this->projectServices->getTimelines($project);

        $this->assertSame('red', $timelines['projectTimeline']['color']);
        $this->assertSame(100, $timelines['projectTimeline']['percentage']);
        $this->assertSame('100% · 13 days overdue', $timelines['projectTimeline']['display_text']);

        $this->assertSame('orange', $timelines['customerTimeline']['color']);
        $this->assertSame(99, $timelines['customerTimeline']['percentage']);
        $this->assertSame('99% · 1 day left', $timelines['customerTimeline']['display_text']);

        // Scenario 6: Both deadlines exceeded (2026-12-20)
        Carbon::setTestNow(Carbon::create(2026, 12, 20, 10, 0, 0, 'Asia/Dubai'));
        $timelines = $this->projectServices->getTimelines($project);

        $this->assertSame('red', $timelines['projectTimeline']['color']);
        $this->assertSame('100% · 19 days overdue', $timelines['projectTimeline']['display_text']);
        $this->assertSame('red', $timelines['customerTimeline']['color']);
        $this->assertSame('100% · 5 days overdue', $timelines['customerTimeline']['display_text']);
    }

    public function test_completed_timeline_scenarios_and_edge_cases(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 30, 10, 0, 0, 'Asia/Dubai'));

        // Completed before both deadlines (2026-11-28)
        $earlyProject = $this->createProjectWithTimeline($this->completedStatus);
        $this->addStatusHistory($earlyProject, $this->devStatus, $this->completedStatus, '2026-11-28 06:00:00');
        $timelines = $this->projectServices->getTimelines($earlyProject);

        $this->assertSame('green', $timelines['projectTimeline']['color']);
        $this->assertSame('100% · 3 days early', $timelines['projectTimeline']['display_text']);
        $this->assertSame('green', $timelines['customerTimeline']['color']);
        $this->assertSame('100% · 17 days early', $timelines['customerTimeline']['display_text']);

        // Completed after internal deadline but before customer deadline (2026-12-10)
        $splitProject = $this->createProjectWithTimeline($this->completedStatus);
        $this->addStatusHistory($splitProject, $this->devStatus, $this->completedStatus, '2026-12-10 06:00:00');
        $timelines = $this->projectServices->getTimelines($splitProject);

        $this->assertSame('red', $timelines['projectTimeline']['color']);
        $this->assertSame('100% · 9 days late', $timelines['projectTimeline']['display_text']);
        $this->assertSame('green', $timelines['customerTimeline']['color']);
        $this->assertSame('100% · 5 days early', $timelines['customerTimeline']['display_text']);

        // Completed exactly on deadline (2026-12-01)
        $onTimeProject = $this->createProjectWithTimeline($this->completedStatus);
        $this->addStatusHistory($onTimeProject, $this->devStatus, $this->completedStatus, '2026-12-01 06:00:00');
        $timelines = $this->projectServices->getTimelines($onTimeProject);

        $this->assertSame('green', $timelines['projectTimeline']['color']);
        $this->assertSame('100% · On time', $timelines['projectTimeline']['display_text']);

        // Missing customer deadline & missing completion history
        $noCustomerDeadline = $this->createProjectWithTimeline($this->completedStatus, '2026-10-01', '2026-12-01', null);
        $this->addStatusHistory($noCustomerDeadline, $this->devStatus, $this->completedStatus, '2026-11-28 06:00:00');
        $timelines = $this->projectServices->getTimelines($noCustomerDeadline);

        $this->assertSame('green', $timelines['projectTimeline']['color']);
        $this->assertSame('grey', $timelines['customerTimeline']['color']);
        $this->assertSame('No deadline', $timelines['customerTimeline']['display_text']);

        // Invalid dates (deadline earlier than start date) & Same-day timeline
        $invalidProject = $this->createProjectWithTimeline($this->designStatus, '2026-12-10', '2026-12-01', '2026-12-10');
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Dubai'));
        $timelines = $this->projectServices->getTimelines($invalidProject);

        $this->assertSame('grey', $timelines['projectTimeline']['color']);
        $this->assertSame('Invalid dates', $timelines['projectTimeline']['display_text']);
        $this->assertSame('blue', $timelines['customerTimeline']['color']);
        $this->assertSame('100% · Due today', $timelines['customerTimeline']['display_text']);
    }

    public function test_project_details_and_ajax_status_update_refresh_both_timelines(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 10, 0, 0, 'Asia/Dubai'));

        $project = $this->createProjectWithTimeline($this->devStatus);
        $this->addStatusHistory($project, null, $this->devStatus, '2026-10-01 06:00:00');

        // Initial page load shows in-progress timelines (4 days overdue internal, 10 days left customer)
        $this->actingAs($this->admin)
            ->get(route('projects.edit', $project))
            ->assertOk()
            ->assertSee('100% · 4 days overdue')
            ->assertSee('87% · 10 days left');

        // Complete project via AJAX status update on 2026-12-10 -> refreshes header HTML
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Dubai'));
        $completeResponse = $this->actingAs($this->admin)
            ->patchJson(route('projects.updateProjectStatus', $project), [
                'status_id' => $this->completedStatus->id,
                'change_date' => '10/12/2026',
                'remarks' => 'Completed',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $completeHeader = $completeResponse->json('project_header');
        $this->assertStringContainsString('100% · 9 days late', $completeHeader);
        $this->assertStringContainsString('100% · 5 days early', $completeHeader);
        $this->assertStringContainsString('Completed · 10/12/2026', $completeHeader);

        // Reopen project via AJAX status update on 2026-12-12 -> resumes current-date calculation
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 10, 0, 0, 'Asia/Dubai'));
        $reopenResponse = $this->actingAs($this->admin)
            ->patchJson(route('projects.updateProjectStatus', $project), [
                'status_id' => $this->devStatus->id,
                'change_date' => '12/12/2026',
                'remarks' => 'Reopened',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $reopenHeader = $reopenResponse->json('project_header');
        $this->assertStringContainsString('100% · 11 days overdue', $reopenHeader);
        $this->assertStringContainsString('96% · 3 days left', $reopenHeader);
        $this->assertStringNotContainsString('Completed · 10/12/2026', $reopenHeader);
    }
}
