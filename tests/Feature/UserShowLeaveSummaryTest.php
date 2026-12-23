<?php

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Models\UserLeaveBalance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserShowLeaveSummaryTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        Configuration::create([
            'company_name' => 'Test Company',
            'email' => 'admin@example.com',
        ]);

        $this->adminUser = User::factory()->create([
            'is_super_admin' => true,
        ]);

        $this->actingAs($this->adminUser);
    }

    public function test_user_show_displays_current_period_leave_summary_tiles_with_leave_type_color(): void
    {
        $targetUser = User::factory()->create();

        $annualLeave = LeaveType::create([
            'name' => 'Annual Leave',
            'code' => 'AL',
            'color' => '#10B981',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
        ]);

        $sickLeave = LeaveType::create([
            'name' => 'Sick Leave',
            'code' => 'SL',
            'color' => '#EF4444',
            'is_paid' => false,
            'is_active' => true,
            'status' => true,
        ]);

        $zeroBalanceLeave = LeaveType::create([
            'name' => 'Zero Leave',
            'code' => 'ZL',
            'color' => '#6366F1',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
        ]);

        UserLeaveBalance::create([
            'user_id' => $targetUser->id,
            'leave_type_id' => $annualLeave->id,
            'year' => now()->year,
            'valid_from' => now()->startOfYear()->toDateString(),
            'valid_to' => now()->endOfYear()->toDateString(),
            'yearly_entitlement' => 18,
            'monthly_entitlement' => 1.5,
            'opening_balance' => 18,
            'current_balance' => 12.5,
            'used_balance' => 5.5,
            'paid_days_used' => 5.5,
            'unpaid_days_used' => 0,
            'status' => true,
        ]);

        // Zero opening balance should not appear in summary tiles
        UserLeaveBalance::create([
            'user_id' => $targetUser->id,
            'leave_type_id' => $zeroBalanceLeave->id,
            'year' => now()->year,
            'valid_from' => now()->startOfYear()->toDateString(),
            'valid_to' => now()->endOfYear()->toDateString(),
            'yearly_entitlement' => 0,
            'monthly_entitlement' => 0,
            'opening_balance' => 0,
            'current_balance' => 0,
            'used_balance' => 0,
            'paid_days_used' => 0,
            'unpaid_days_used' => 0,
            'status' => true,
        ]);

        // Past year balance should not appear in current period summary
        UserLeaveBalance::create([
            'user_id' => $targetUser->id,
            'leave_type_id' => $sickLeave->id,
            'year' => now()->subYear()->year,
            'valid_from' => now()->subYear()->startOfYear()->toDateString(),
            'valid_to' => now()->subYear()->endOfYear()->toDateString(),
            'yearly_entitlement' => 10,
            'monthly_entitlement' => 1,
            'opening_balance' => 10,
            'current_balance' => 9,
            'used_balance' => 1,
            'paid_days_used' => 0,
            'unpaid_days_used' => 1,
            'status' => true,
        ]);

        $response = $this->get(route('users.show', $targetUser));

        $response->assertStatus(200);
        $response->assertSee('Leave Summary');
        $response->assertSee('Annual Leave');
        $response->assertSee('style="color: #10B981;"', false);
        $response->assertSee('12.5');
        $response->assertSee('Used: 5.5');
        $response->assertSee('Monthly Eligible: 1.5');
        $response->assertSee('Remaining: 1.5');
        $response->assertDontSee('Sick Leave');
        $response->assertDontSee('Zero Leave');
    }

    public function test_user_show_accounts_for_pending_and_approved_requests_and_monthly_entitlement(): void
    {
        $targetUser = User::factory()->create();

        $sickLeave = LeaveType::create([
            'name' => 'Sick Leave',
            'code' => 'SL',
            'color' => '#EF4444',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
        ]);

        $casualLeave = LeaveType::create([
            'name' => 'Casual Leave',
            'code' => 'CL',
            'color' => '#3B82F6',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
        ]);

        // 12 remaining in period (after 0 approved), monthly limit 2
        UserLeaveBalance::create([
            'user_id' => $targetUser->id,
            'leave_type_id' => $sickLeave->id,
            'year' => now()->year,
            'valid_from' => now()->startOfYear()->toDateString(),
            'valid_to' => now()->endOfYear()->toDateString(),
            'yearly_entitlement' => 12,
            'monthly_entitlement' => 2,
            'opening_balance' => 12,
            'current_balance' => 11,
            'used_balance' => 1,
            'paid_days_used' => 1,
            'unpaid_days_used' => 0,
            'status' => true,
        ]);

        // No monthly restriction (monthly_entitlement = 0)
        UserLeaveBalance::create([
            'user_id' => $targetUser->id,
            'leave_type_id' => $casualLeave->id,
            'year' => now()->year,
            'valid_from' => now()->startOfYear()->toDateString(),
            'valid_to' => now()->endOfYear()->toDateString(),
            'yearly_entitlement' => 10,
            'monthly_entitlement' => 0,
            'opening_balance' => 10,
            'current_balance' => 10,
            'used_balance' => 0,
            'paid_days_used' => 0,
            'unpaid_days_used' => 0,
            'status' => true,
        ]);

        $today = now()->startOfMonth()->toDateString();

        // 1 approved day in current month (already deducted from current_balance -> 11)
        LeaveRequest::create([
            'user_id' => $targetUser->id,
            'leave_type_id' => $sickLeave->id,
            'type' => 'full_day',
            'requested_from_date' => $today,
            'requested_to_date' => $today,
            'duration' => 1,
            'approved_from_date' => $today,
            'approved_to_date' => $today,
            'approved_duration' => 1,
            'reason' => 'Fever',
            'status' => 'approved',
        ]);

        // 0.5 pending day in current month (not yet deducted from current_balance -> 11 - 0.5 = 10.5)
        LeaveRequest::create([
            'user_id' => $targetUser->id,
            'leave_type_id' => $sickLeave->id,
            'type' => 'half_day',
            'requested_from_date' => now()->startOfMonth()->addDay()->toDateString(),
            'requested_to_date' => now()->startOfMonth()->addDay()->toDateString(),
            'duration' => 0.5,
            'reason' => 'Doctor visit',
            'status' => 'pending',
        ]);

        $response = $this->get(route('users.show', $targetUser));

        $response->assertStatus(200);
        $response->assertSee('10.5');
        $response->assertSee('Pending: 0.5');
        $response->assertSee('Monthly Eligible: 2');
        $response->assertSee('Remaining: 0.5');
        $response->assertSee('Monthly: 0');
        $response->assertDontSee('Monthly: No restriction');
    }

    public function test_user_show_hides_leave_summary_when_no_current_period_allocation_exists(): void
    {
        $targetUser = User::factory()->create();

        $response = $this->get(route('users.show', $targetUser));

        $response->assertStatus(200);
        $response->assertDontSee('Leave Summary');
    }
}
