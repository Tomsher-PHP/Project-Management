<?php

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Team;
use App\Models\User;
use App\Models\UserDetail;
use App\Models\UserLeaveBalance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LeaveBalanceReportControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-08-15 10:00:00'));

        Configuration::create([
            'company_name' => 'Test Company',
            'email' => 'admin@example.com',
        ]);

        Permission::firstOrCreate(['name' => 'reports.leave_balance_view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'reports.leave_balance_export', 'guard_name' => 'web']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_unauthorized_user_cannot_access_leave_balance_report(): void
    {
        $user = User::factory()->create(['is_active' => true, 'delete_status' => false]);

        $this->actingAs($user)
            ->get(route('reports.leave_balance'))
            ->assertRedirect()
            ->assertSessionHas('error', 'You do not have permission to perform this action.');

        $this->actingAs($user)
            ->getJson(route('reports.leave_balance'))
            ->assertForbidden();
    }

    public function test_authorized_user_can_view_current_leave_period_report_with_summary_and_fallbacks(): void
    {
        $viewer = User::factory()->create(['name' => 'HR Viewer', 'is_active' => true, 'delete_status' => false]);
        $viewer->givePermissionTo('reports.leave_balance_view');

        $dept = Department::create(['name' => 'Engineering', 'status' => true]);
        $team = Team::create(['name' => 'Core Team']);

        $annual = LeaveType::create([
            'name' => 'Annual Leave',
            'code' => 'AL',
            'color' => '#10B981',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
        ]);

        $employee = User::factory()->create(['name' => 'Jane Doe', 'is_active' => true, 'delete_status' => false]);
        UserDetail::create([
            'user_id' => $employee->id,
            'employee_id' => 'EMP-100',
            'department_id' => $dept->id,
        ]);
        DB::table('team_user')->insert([
            'team_id' => $team->id,
            'user_id' => $employee->id,
            'team_role' => 'member',
            'joined_at' => now(),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        UserLeaveBalance::create([
            'user_id' => $employee->id,
            'leave_type_id' => $annual->id,
            'year' => 2026,
            'valid_from' => '2026-04-01',
            'valid_to' => '2027-03-31',
            'yearly_entitlement' => 20,
            'monthly_entitlement' => 5,
            'opening_balance' => 18,
            'carry_forward_balance' => 2,
            'current_balance' => 16.5,
            'status' => true,
        ]);

        LeaveRequest::create([
            'user_id' => $employee->id,
            'leave_type_id' => $annual->id,
            'type' => 'half_day',
            'requested_from_date' => '2026-05-01',
            'requested_to_date' => '2026-05-07',
            'duration' => 3.5,
            'approved_from_date' => '2026-05-01',
            'approved_to_date' => '2026-05-07',
            'approved_duration' => 3.5,
            'paid_days' => 3.5,
            'unpaid_days' => 0,
            'status' => 'approved',
        ]);

        $response = $this->actingAs($viewer)->get(route('reports.leave_balance'));

        $response->assertOk()
            ->assertViewIs('leave-reports.leave-balance')
            ->assertViewHasAll(['reports', 'summaryStats', 'filterOptions', 'filters', 'perPage', 'canExport'])
            ->assertSee('Leave Balance Report')
            ->assertSee('Users')
            ->assertDontSee('Allocated Days</div>')
            ->assertSee('Jane Doe')
            ->assertSee('EMP-100')
            ->assertSee('Core Team')
            ->assertSee('Engineering')
            ->assertSee('Annual Leave')
            ->assertSee('01 Apr 2026 - 31 Mar 2027')
            ->assertSee('16.5')
            ->assertDontSee('Export Excel');
    }

    public function test_custom_date_range_shows_partial_overlap_warning_and_validates_invalid_dates(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true, 'is_active' => true, 'delete_status' => false]);

        $annual = LeaveType::create([
            'name' => 'Annual Leave',
            'code' => 'AL',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
        ]);

        UserLeaveBalance::create([
            'user_id' => $admin->id,
            'leave_type_id' => $annual->id,
            'year' => 2026,
            'valid_from' => '2026-01-01',
            'valid_to' => '2026-12-31',
            'yearly_entitlement' => 20,
            'monthly_entitlement' => 10,
            'opening_balance' => 20,
            'carry_forward_balance' => 0,
            'current_balance' => 15,
            'status' => true,
        ]);

        LeaveRequest::create([
            'user_id' => $admin->id,
            'leave_type_id' => $annual->id,
            'type' => 'full_day',
            'requested_from_date' => '2026-12-10',
            'requested_to_date' => '2026-12-14',
            'duration' => 5,
            'approved_from_date' => '2026-12-10',
            'approved_to_date' => '2026-12-14',
            'approved_duration' => 5,
            'paid_days' => 5,
            'unpaid_days' => 0,
            'status' => 'approved',
        ]);

        // Valid custom range with partial overlap
        $this->actingAs($admin)
            ->get(route('reports.leave_balance', [
                'period_type' => 'custom',
                'date_from' => '2026-12-12',
                'date_to' => '2026-12-20',
            ]))
            ->assertOk()
            ->assertSee('Export Excel')
            ->assertSee('partially overlapping approved leave request')
            ->assertSee('Partial overlap warning');

        // Invalid custom range (date_from > date_to)
        $this->actingAs($admin)
            ->get(route('reports.leave_balance', [
                'period_type' => 'custom',
                'date_from' => '2026-12-20',
                'date_to' => '2026-12-10',
            ]))
            ->assertSessionHasErrors(['date_to']);
    }

    public function test_filters_empty_state_and_pagination_preserve_query_string(): void
    {
        $admin = User::factory()->create(['name' => 'Admin A', 'is_super_admin' => true, 'is_active' => true, 'delete_status' => false]);

        $dept = Department::create(['name' => 'Sales', 'status' => true]);

        LeaveType::create([
            'name' => 'Annual Leave',
            'code' => 'AL',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
        ]);

        for ($i = 1; $i <= 6; $i++) {
            $emp = User::factory()->create(['name' => "Sales Rep {$i}", 'is_active' => true, 'delete_status' => false]);
            UserDetail::create(['user_id' => $emp->id, 'department_id' => $dept->id]);
        }

        // Paginated filtered request (per_page=5)
        $response = $this->actingAs($admin)->get(route('reports.leave_balance', [
            'department_id' => [$dept->id],
            'per_page' => 5,
        ]));

        $response->assertOk();
        $reports = $response->viewData('reports');
        $this->assertSame(6, $reports->total());
        $this->assertStringContainsString('department_id%5B0%5D=' . $dept->id, $reports->nextPageUrl());

        // Empty state when filtering non-existent employee
        $this->actingAs($admin)
            ->get(route('reports.leave_balance', ['employee_id' => [999999]]))
            ->assertOk()
            ->assertSee('No leave balance records found.');
    }

    public function test_ui_renders_conditional_colours_and_balance_status_labels(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true, 'is_active' => true, 'delete_status' => false]);

        $annual = LeaveType::create([
            'name' => 'Annual Leave',
            'code' => 'AL',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
            'sort_order' => 1,
        ]);
        $sick = LeaveType::create([
            'name' => 'Sick Leave',
            'code' => 'SL',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
            'sort_order' => 2,
        ]);
        $zeroEnt = LeaveType::create([
            'name' => 'Zero Entitlement',
            'code' => 'ZE',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
            'sort_order' => 3,
        ]);
        $unallocated = LeaveType::create([
            'name' => 'Unallocated Type',
            'code' => 'UT',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
            'sort_order' => 4,
        ]);

        // Positive balance
        UserLeaveBalance::create([
            'user_id' => $admin->id,
            'leave_type_id' => $annual->id,
            'year' => 2026,
            'valid_from' => '2026-01-01',
            'valid_to' => '2026-12-31',
            'yearly_entitlement' => 12,
            'monthly_entitlement' => 5,
            'opening_balance' => 12,
            'carry_forward_balance' => 0,
            'current_balance' => 10,
            'status' => true,
        ]);

        // Fully utilised (Allocated > 0, Balance = 0)
        UserLeaveBalance::create([
            'user_id' => $admin->id,
            'leave_type_id' => $sick->id,
            'year' => 2026,
            'valid_from' => '2026-01-01',
            'valid_to' => '2026-12-31',
            'yearly_entitlement' => 5,
            'monthly_entitlement' => 5,
            'opening_balance' => 5,
            'carry_forward_balance' => 0,
            'current_balance' => 0,
            'status' => true,
        ]);

        // Valid zero-day entitlement
        UserLeaveBalance::create([
            'user_id' => $admin->id,
            'leave_type_id' => $zeroEnt->id,
            'year' => 2026,
            'valid_from' => '2026-01-01',
            'valid_to' => '2026-12-31',
            'yearly_entitlement' => 0,
            'monthly_entitlement' => 0,
            'opening_balance' => 0,
            'carry_forward_balance' => 0,
            'current_balance' => 0,
            'status' => true,
        ]);

        $response = $this->actingAs($admin)->get(route('reports.leave_balance', [
            'employee_id' => [$admin->id],
        ]));

        $response->assertOk()
            ->assertSee('color: #2563EB;', false)
            ->assertSee('color: #059669;', false)
            ->assertSee('color: #DC2626;', false)
            ->assertSee('color: #94A3B8;', false)
            ->assertSee('Fully Utilised')
            ->assertSee('Not Allocated');
    }
}
