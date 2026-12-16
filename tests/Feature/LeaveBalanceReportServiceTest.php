<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Team;
use App\Models\User;
use App\Models\UserDetail;
use App\Models\UserLeaveBalance;
use App\Services\Reports\LeaveBalanceReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LeaveBalanceReportServiceTest extends TestCase
{
    use RefreshDatabase;

    protected LeaveBalanceReportService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-08-15 10:00:00'));
        $this->service = app(LeaveBalanceReportService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_current_leave_period_handles_different_periods_usage_pending_and_no_balance_employees(): void
    {
        $dept = Department::create(['name' => 'Engineering', 'status' => true]);

        $annual = LeaveType::create([
            'name' => 'Annual Leave',
            'code' => 'AL',
            'color' => '#10B981',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
            'sort_order' => 1,
        ]);

        $sick = LeaveType::create([
            'name' => 'Sick Leave',
            'code' => 'SL',
            'color' => '#EF4444',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
            'sort_order' => 2,
        ]);

        $john = User::factory()->create(['name' => 'John', 'is_active' => true, 'delete_status' => false]);
        UserDetail::create(['user_id' => $john->id, 'employee_id' => 'EMP-001', 'department_id' => $dept->id]);

        $sarah = User::factory()->create(['name' => 'Sarah', 'is_active' => true, 'delete_status' => false]);
        UserDetail::create(['user_id' => $sarah->id, 'employee_id' => 'EMP-002', 'department_id' => $dept->id]);

        // Inactive user must be excluded.
        User::factory()->create(['name' => 'Inactive User', 'is_active' => false, 'delete_status' => false]);

        // John: Annual Leave 01 Jan 2026 - 31 Dec 2026
        UserLeaveBalance::create([
            'user_id' => $john->id,
            'leave_type_id' => $annual->id,
            'year' => 2026,
            'valid_from' => '2026-01-01',
            'valid_to' => '2026-12-31',
            'yearly_entitlement' => 20,
            'monthly_entitlement' => 5,
            'opening_balance' => 18,
            'carry_forward_balance' => 2,
            'is_carry_forward' => true,
            'current_balance' => 17,
            'used_balance' => 4,
            'paid_days_used' => 3,
            'unpaid_days_used' => 1,
            'status' => true,
        ]);

        // John: Sick Leave has a DIFFERENT period (01 Jul 2026 - 30 Jun 2027)
        UserLeaveBalance::create([
            'user_id' => $john->id,
            'leave_type_id' => $sick->id,
            'year' => 2026,
            'valid_from' => '2026-07-01',
            'valid_to' => '2027-06-30',
            'yearly_entitlement' => 10,
            'monthly_entitlement' => 2,
            'opening_balance' => 10,
            'carry_forward_balance' => 0,
            'current_balance' => 9,
            'used_balance' => 1,
            'paid_days_used' => 1,
            'unpaid_days_used' => 0,
            'status' => true,
        ]);

        // Sarah: Annual Leave has a DIFFERENT period (01 Apr 2026 - 31 Mar 2027), and NO Sick Leave balance record.
        UserLeaveBalance::create([
            'user_id' => $sarah->id,
            'leave_type_id' => $annual->id,
            'year' => 2026,
            'valid_from' => '2026-04-01',
            'valid_to' => '2027-03-31',
            'yearly_entitlement' => 15,
            'monthly_entitlement' => 3,
            'opening_balance' => 15,
            'carry_forward_balance' => 0,
            'current_balance' => 15,
            'used_balance' => 0,
            'paid_days_used' => 0,
            'unpaid_days_used' => 0,
            'status' => true,
        ]);

        // Approved leave for John (Annual): 3 paid + 1 unpaid
        LeaveRequest::create([
            'user_id' => $john->id,
            'leave_type_id' => $annual->id,
            'type' => 'full_day',
            'requested_from_date' => '2026-06-01',
            'requested_to_date' => '2026-06-04',
            'duration' => 4,
            'approved_from_date' => '2026-06-01',
            'approved_to_date' => '2026-06-04',
            'approved_duration' => 4,
            'paid_days' => 3,
            'unpaid_days' => 1,
            'status' => 'approved',
        ]);

        // Pending leave for John (Annual): 1.5 days
        LeaveRequest::create([
            'user_id' => $john->id,
            'leave_type_id' => $annual->id,
            'type' => 'half_day',
            'requested_from_date' => '2026-09-01',
            'requested_to_date' => '2026-09-03',
            'duration' => 1.5,
            'status' => 'pending',
        ]);

        // Rejected & Cancelled leaves must be ignored.
        LeaveRequest::create([
            'user_id' => $john->id,
            'leave_type_id' => $annual->id,
            'type' => 'full_day',
            'requested_from_date' => '2026-07-01',
            'requested_to_date' => '2026-07-02',
            'duration' => 2,
            'approved_from_date' => '2026-07-01',
            'approved_to_date' => '2026-07-02',
            'approved_duration' => 2,
            'paid_days' => 2,
            'unpaid_days' => 0,
            'status' => 'cancelled',
        ]);

        LeaveRequest::create([
            'user_id' => $john->id,
            'leave_type_id' => $annual->id,
            'type' => 'full_day',
            'requested_from_date' => '2026-07-10',
            'requested_to_date' => '2026-07-11',
            'duration' => 2,
            'status' => 'rejected',
        ]);

        $report = $this->service->getReportData(['period_type' => 'current']);
        $rows = $report->getCollection();

        $this->assertCount(4, $rows); // 2 active employees x 2 leave types

        $johnAnnual = $rows->first(fn ($r) => $r->user_id === $john->id && $r->leave_type_id === $annual->id);
        $this->assertSame(20.0, $johnAnnual->allocated_days);
        $this->assertSame(3.0, $johnAnnual->used_paid_days);
        $this->assertSame(1.0, $johnAnnual->used_unpaid_days);
        $this->assertSame(1.5, $johnAnnual->pending_days);
        $this->assertSame(17.0, $johnAnnual->available_balance);
        $this->assertSame('01 Jan 2026 - 31 Dec 2026', $johnAnnual->leave_period_label);

        $johnSick = $rows->first(fn ($r) => $r->user_id === $john->id && $r->leave_type_id === $sick->id);
        $this->assertSame('01 Jul 2026 - 30 Jun 2027', $johnSick->leave_period_label);

        $sarahAnnual = $rows->first(fn ($r) => $r->user_id === $sarah->id && $r->leave_type_id === $annual->id);
        $this->assertSame('01 Apr 2026 - 31 Mar 2027', $sarahAnnual->leave_period_label);

        // Sarah has no Sick Leave balance record -> appears with zeros and N/A.
        $sarahSick = $rows->first(fn ($r) => $r->user_id === $sarah->id && $r->leave_type_id === $sick->id);
        $this->assertFalse($sarahSick->has_balance_record);
        $this->assertSame(0.0, $sarahSick->allocated_days);
        $this->assertSame(0.0, $sarahSick->available_balance);
        $this->assertSame('N/A', $sarahSick->leave_period_label);
    }

    public function test_custom_date_range_does_not_duplicate_current_balance_across_periods(): void
    {
        $annual = LeaveType::create([
            'name' => 'Annual Leave',
            'code' => 'AL',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
        ]);

        $user = User::factory()->create(['name' => 'Alice', 'is_active' => true, 'delete_status' => false]);

        // Historical 2025 balance
        UserLeaveBalance::create([
            'user_id' => $user->id,
            'leave_type_id' => $annual->id,
            'year' => 2025,
            'valid_from' => '2025-01-01',
            'valid_to' => '2025-12-31',
            'yearly_entitlement' => 18,
            'monthly_entitlement' => 5,
            'opening_balance' => 18,
            'carry_forward_balance' => 0,
            'current_balance' => 4,
            'status' => true,
        ]);

        // Current 2026 balance
        UserLeaveBalance::create([
            'user_id' => $user->id,
            'leave_type_id' => $annual->id,
            'year' => 2026,
            'valid_from' => '2026-01-01',
            'valid_to' => '2026-12-31',
            'yearly_entitlement' => 18,
            'monthly_entitlement' => 5,
            'opening_balance' => 18,
            'carry_forward_balance' => 4,
            'current_balance' => 19,
            'status' => true,
        ]);

        // Approved in 2025
        LeaveRequest::create([
            'user_id' => $user->id,
            'leave_type_id' => $annual->id,
            'type' => 'full_day',
            'requested_from_date' => '2025-11-10',
            'requested_to_date' => '2025-11-11',
            'duration' => 2,
            'approved_from_date' => '2025-11-10',
            'approved_to_date' => '2025-11-11',
            'approved_duration' => 2,
            'paid_days' => 2,
            'unpaid_days' => 0,
            'status' => 'approved',
        ]);

        // Approved in 2026
        LeaveRequest::create([
            'user_id' => $user->id,
            'leave_type_id' => $annual->id,
            'type' => 'full_day',
            'requested_from_date' => '2026-03-01',
            'requested_to_date' => '2026-03-03',
            'duration' => 3,
            'approved_from_date' => '2026-03-01',
            'approved_to_date' => '2026-03-03',
            'approved_duration' => 3,
            'paid_days' => 3,
            'unpaid_days' => 0,
            'status' => 'approved',
        ]);

        $report = $this->service->getReportData([
            'period_type' => 'custom',
            'date_from' => '2025-11-01',
            'date_to' => '2026-04-01',
        ]);

        $rows = $report->getCollection();
        $this->assertCount(1, $rows);

        $row = $rows->first();
        $this->assertSame(5.0, $row->used_paid_days);
        $this->assertSame(22.0, $row->allocated_days);
        $this->assertSame(19.0, $row->available_balance);
        $this->assertSame('01 Jan 2026 - 31 Dec 2026', $row->leave_period_label);
    }

    public function test_custom_date_range_includes_only_fully_contained_approved_requests_and_flags_partial_overlaps(): void
    {
        $annual = LeaveType::create([
            'name' => 'Annual Leave',
            'code' => 'AL',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
        ]);

        $user = User::factory()->create(['name' => 'Bob', 'is_active' => true, 'delete_status' => false]);

        UserLeaveBalance::create([
            'user_id' => $user->id,
            'leave_type_id' => $annual->id,
            'year' => 2026,
            'valid_from' => '2026-01-01',
            'valid_to' => '2026-12-31',
            'yearly_entitlement' => 20,
            'monthly_entitlement' => 10,
            'opening_balance' => 20,
            'carry_forward_balance' => 0,
            'current_balance' => 11,
            'status' => true,
        ]);

        // 1. Fully inside custom range (2026-12-12 to 2026-12-20): 12-13 Dec (2 paid, 1 unpaid -> 3 days? Let's use 2 paid + 0 unpaid)
        LeaveRequest::create([
            'user_id' => $user->id,
            'leave_type_id' => $annual->id,
            'type' => 'full_day',
            'requested_from_date' => '2026-12-15',
            'requested_to_date' => '2026-12-16',
            'duration' => 2,
            'approved_from_date' => '2026-12-15',
            'approved_to_date' => '2026-12-16',
            'approved_duration' => 2,
            'paid_days' => 2,
            'unpaid_days' => 0,
            'status' => 'approved',
        ]);

        // 2. Partially overlapping custom range: 10-14 Dec (5 paid days) -> must NOT contribute 5 paid days.
        LeaveRequest::create([
            'user_id' => $user->id,
            'leave_type_id' => $annual->id,
            'type' => 'full_day',
            'requested_from_date' => '2026-12-10',
            'requested_to_date' => '2026-12-14',
            'duration' => 5,
            'approved_from_date' => '2026-12-10',
            'approved_to_date' => '2026-12-14',
            'approved_duration' => 5,
            'paid_days' => 4,
            'unpaid_days' => 1,
            'status' => 'approved',
        ]);

        // 3. Completely outside custom range: 01-02 Nov -> must be excluded from both usage and partial overlap.
        LeaveRequest::create([
            'user_id' => $user->id,
            'leave_type_id' => $annual->id,
            'type' => 'full_day',
            'requested_from_date' => '2026-11-01',
            'requested_to_date' => '2026-11-02',
            'duration' => 2,
            'approved_from_date' => '2026-11-01',
            'approved_to_date' => '2026-11-02',
            'approved_duration' => 2,
            'paid_days' => 2,
            'unpaid_days' => 0,
            'status' => 'approved',
        ]);

        $filters = [
            'period_type' => 'custom',
            'date_from' => '2026-12-12',
            'date_to' => '2026-12-20',
        ];

        $report = $this->service->getReportData($filters);
        $row = $report->getCollection()->first();

        $this->assertSame(2.0, $row->used_paid_days);
        $this->assertSame(0.0, $row->used_unpaid_days);
        $this->assertTrue($row->has_partial_overlap);
        $this->assertSame(1, $row->partial_overlap_count);

        $summary = $this->service->getSummaryStats($filters);
        $this->assertSame(2.0, $summary['total_used_paid_days']);
        $this->assertSame(0.0, $summary['total_used_unpaid_days']);
        $this->assertSame(1, $summary['total_partial_overlap_requests']);
    }

    public function test_custom_date_range_returns_matching_future_year_balance_period(): void
    {
        $annual = LeaveType::create([
            'name' => 'Annual Leave',
            'code' => 'AL',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
        ]);

        $user = User::factory()->create(['name' => 'Future User', 'is_active' => true, 'delete_status' => false]);

        UserLeaveBalance::create([
            'user_id' => $user->id,
            'leave_type_id' => $annual->id,
            'year' => 2027,
            'valid_from' => '2027-01-01',
            'valid_to' => '2027-12-31',
            'yearly_entitlement' => 22,
            'monthly_entitlement' => 5,
            'opening_balance' => 20,
            'carry_forward_balance' => 2,
            'current_balance' => 19,
            'status' => true,
        ]);

        LeaveRequest::create([
            'user_id' => $user->id,
            'leave_type_id' => $annual->id,
            'type' => 'full_day',
            'requested_from_date' => '2027-02-10',
            'requested_to_date' => '2027-02-12',
            'duration' => 3,
            'approved_from_date' => '2027-02-10',
            'approved_to_date' => '2027-02-12',
            'approved_duration' => 3,
            'paid_days' => 3,
            'unpaid_days' => 0,
            'status' => 'approved',
        ]);

        $report = $this->service->getReportData([
            'period_type' => 'custom',
            'date_from' => '2027-01-01',
            'date_to' => '2027-12-31',
        ]);

        $row = $report->getCollection()->first();
        $this->assertTrue($row->has_balance_record);
        $this->assertSame('01 Jan 2027 - 31 Dec 2027', $row->leave_period_label);
        $this->assertSame(22.0, $row->allocated_days);
        $this->assertSame(3.0, $row->used_paid_days);
        $this->assertSame(19.0, $row->available_balance);
    }

    public function test_custom_date_range_validates_date_order(): void
    {
        $this->expectException(ValidationException::class);

        $this->service->getReportData([
            'period_type' => 'custom',
            'date_from' => '2026-09-10',
            'date_to' => '2026-09-01',
        ]);
    }

    public function test_multi_team_employees_do_not_duplicate_and_summary_respects_all_filtered_pages(): void
    {
        $teamA = Team::create(['name' => 'Alpha']);
        $teamB = Team::create(['name' => 'Beta']);

        $annual = LeaveType::create([
            'name' => 'Annual Leave',
            'code' => 'AL',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
        ]);

        $emp1 = User::factory()->create(['name' => 'Emp 1', 'is_active' => true, 'delete_status' => false]);
        $emp2 = User::factory()->create(['name' => 'Emp 2', 'is_active' => true, 'delete_status' => false]);

        DB::table('team_user')->insert([
            ['team_id' => $teamA->id, 'user_id' => $emp1->id, 'team_role' => 'member', 'joined_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['team_id' => $teamB->id, 'user_id' => $emp1->id, 'team_role' => 'member', 'joined_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['team_id' => $teamA->id, 'user_id' => $emp2->id, 'team_role' => 'member', 'joined_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        foreach ([$emp1, $emp2] as $emp) {
            UserLeaveBalance::create([
                'user_id' => $emp->id,
                'leave_type_id' => $annual->id,
                'year' => 2026,
                'valid_from' => '2026-01-01',
                'valid_to' => '2026-12-31',
                'yearly_entitlement' => 10,
                'monthly_entitlement' => 5,
                'opening_balance' => 10,
                'carry_forward_balance' => 0,
                'current_balance' => 8,
                'status' => true,
            ]);
        }

        // Paginate with per_page=5 and filter by teamA -> should return 2 distinct rows (not 3).
        $report = $this->service->getReportData(['team_id' => $teamA->id, 'per_page' => 5]);
        $this->assertCount(2, $report->getCollection());

        $emp1Row = $report->getCollection()->firstWhere('user_id', $emp1->id);
        $this->assertSame('Alpha, Beta', $emp1Row->team_names);

        $summary = $this->service->getSummaryStats(['team_id' => $teamA->id]);
        $this->assertSame(2, $summary['total_active_employees']);
        $this->assertSame(20.0, $summary['total_allocated_days']);
        $this->assertSame(16.0, $summary['total_available_balance']);
    }
}
