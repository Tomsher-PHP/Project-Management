<?php

namespace Tests\Feature;

use App\Models\BreakWorkRequest;
use App\Models\Team;
use App\Models\User;
use App\Models\UserDetail;
use App\Services\Reports\BreakWorkReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class BreakWorkReportServiceTest extends TestCase
{
    use RefreshDatabase;

    protected BreakWorkReportService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(BreakWorkReportService::class);
    }

    public function test_accessible_user_restrictions_and_manual_filter_protection(): void
    {
        $manager = User::factory()->create(['name' => 'Manager']);
        $subordinate = User::factory()->create(['name' => 'Subordinate']);
        $outsider = User::factory()->create(['name' => 'Outsider']);

        UserDetail::create([
            'user_id' => $subordinate->id,
            'reporter_id' => $manager->id,
        ]);

        $managerRequest = $this->createBreakRequest($manager, '2026-12-01', 600);
        $subordinateRequest = $this->createBreakRequest($subordinate, '2026-12-02', 900);
        $this->createBreakRequest($outsider, '2026-12-03', 1200);

        $request = Request::create('/reports/break-work-report', 'GET');
        $request->setUserResolver(fn() => $manager);

        $reports = $this->service->getReports($request);
        $this->assertEquals([$subordinateRequest->id, $managerRequest->id], $reports->pluck('id')->all());

        // Attempting to manually filter by an unauthorized user should return no records
        $unauthorizedFilterRequest = Request::create('/reports/break-work-report', 'GET', [
            'user_id' => [$outsider->id],
        ]);
        $unauthorizedFilterRequest->setUserResolver(fn() => $manager);

        $unauthorizedReports = $this->service->getReports($unauthorizedFilterRequest);
        $this->assertCount(0, $unauthorizedReports->items());
    }

    public function test_date_team_user_and_status_filtering(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true, 'name' => 'Admin']);
        $userA = User::factory()->create(['name' => 'Alice']);
        $userB = User::factory()->create(['name' => 'Bob']);

        $team = Team::create(['name' => 'Engineering']);
        $team->users()->attach([$userA->id => ['joined_at' => now()]]);

        $match = $this->createBreakRequest($userA, '2026-12-10', 900, [
            'status' => BreakWorkRequest::STATUS_APPROVED,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_COMPLETED,
        ]);

        // Outside date range
        $this->createBreakRequest($userA, '2026-12-01', 600, [
            'status' => BreakWorkRequest::STATUS_APPROVED,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_COMPLETED,
        ]);

        // Wrong team / user
        $this->createBreakRequest($userB, '2026-12-10', 600, [
            'status' => BreakWorkRequest::STATUS_APPROVED,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_COMPLETED,
        ]);

        // Wrong status
        $this->createBreakRequest($userA, '2026-12-10', 600, [
            'status' => BreakWorkRequest::STATUS_PENDING,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_PENDING,
        ]);

        $request = Request::create('/reports/break-work-report', 'GET', [
            'start_date' => '2026-12-09',
            'end_date' => '2026-12-11',
            'teams' => [$team->id],
            'status' => BreakWorkRequest::STATUS_APPROVED,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_COMPLETED,
        ]);
        $request->setUserResolver(fn() => $admin);

        $reports = $this->service->getReports($request);
        $this->assertEquals([$match->id], $reports->pluck('id')->all());
    }

    public function test_summary_statistics_and_converted_duration_across_full_filtered_dataset(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $userA = User::factory()->create(['name' => 'Alice']);
        $userB = User::factory()->create(['name' => 'Bob']);

        // Included in Total Break Work Time (approved + completed): 900 + 1800 = 2700s (00:45:00)
        $this->createBreakRequest($userA, '2026-12-10', 900, [
            'status' => BreakWorkRequest::STATUS_APPROVED,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_COMPLETED,
        ]);
        $this->createBreakRequest($userB, '2026-12-11', 1800, [
            'status' => BreakWorkRequest::STATUS_APPROVED,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_COMPLETED,
        ]);

        // Excluded from Total Break Work Time: approved + pending
        $this->createBreakRequest($userA, '2026-12-11', 600, [
            'status' => BreakWorkRequest::STATUS_APPROVED,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_PENDING,
        ]);

        // Excluded from Total Break Work Time: approved + failed
        $this->createBreakRequest($userA, '2026-12-11', 600, [
            'status' => BreakWorkRequest::STATUS_APPROVED,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_FAILED,
        ]);

        // Excluded: pending, rejected, cancelled
        $this->createBreakRequest($userB, '2026-12-12', 300, [
            'status' => BreakWorkRequest::STATUS_PENDING,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_PENDING,
        ]);
        $this->createBreakRequest($userB, '2026-12-12', 300, [
            'status' => BreakWorkRequest::STATUS_REJECTED,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_PENDING,
        ]);
        $this->createBreakRequest($userB, '2026-12-12', 300, [
            'status' => BreakWorkRequest::STATUS_CANCELLED,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_PENDING,
        ]);

        // Request with per_page=5 to verify stats still aggregate across all 7 records
        $request = Request::create('/reports/break-work-report', 'GET', ['per_page' => 5]);
        $request->setUserResolver(fn() => $admin);

        $reports = $this->service->getReports($request);
        $this->assertCount(5, $reports->items());
        $this->assertEquals(7, $reports->total());

        $stats = $this->service->getSummaryStats($request);
        $this->assertSame(2700, $stats['total_break_work_seconds']);
        $this->assertSame(formatSecondsToHMS(2700), $stats['total_break_work_time']);
        $this->assertSame(2, $stats['active_users']);
        $this->assertSame(7, $stats['total_requests']);
        $this->assertSame(4, $stats['approved_requests']);
    }

    public function test_default_sorting_and_pagination_validation(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);

        $oldest = $this->createBreakRequest($admin, '2026-12-01', 300, [
            'started_at' => '2026-12-01 12:00:00',
            'ended_at' => '2026-12-01 12:05:00',
        ]);
        $sameDayEarlier = $this->createBreakRequest($admin, '2026-12-02', 300, [
            'started_at' => '2026-12-02 12:00:00',
            'ended_at' => '2026-12-02 12:05:00',
        ]);
        $sameDayLater = $this->createBreakRequest($admin, '2026-12-02', 300, [
            'started_at' => '2026-12-02 13:00:00',
            'ended_at' => '2026-12-02 13:05:00',
        ]);

        $request = Request::create('/reports/break-work-report', 'GET', [
            'per_page' => 999, // invalid, should fall back to default
        ]);
        $request->setUserResolver(fn() => $admin);

        $reports = $this->service->getReports($request);

        $this->assertEquals(config('constants.per_page_count', 20), $reports->perPage());
        $this->assertEquals(
            [$sameDayLater->id, $sameDayEarlier->id, $oldest->id],
            $reports->pluck('id')->all()
        );
    }

    protected function createBreakRequest(User $user, string $workDate, int $durationSeconds, array $overrides = []): BreakWorkRequest
    {
        return BreakWorkRequest::create(array_merge([
            'user_id' => $user->id,
            'work_date' => $workDate,
            'started_at' => "{$workDate} 12:00:00",
            'ended_at' => "{$workDate} 12:15:00",
            'duration_seconds' => $durationSeconds,
            'description' => 'Worked during break',
            'status' => BreakWorkRequest::STATUS_APPROVED,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_COMPLETED,
            'added_by' => $user->id,
        ], $overrides));
    }
}
