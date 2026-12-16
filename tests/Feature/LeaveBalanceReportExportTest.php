<?php

namespace Tests\Feature;

use App\Exports\LeaveBalanceReportExport;
use App\Models\Configuration;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Models\UserDetail;
use App\Models\UserLeaveBalance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LeaveBalanceReportExportTest extends TestCase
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

    public function test_export_requires_export_permission(): void
    {
        $viewerOnly = User::factory()->create(['is_active' => true, 'delete_status' => false]);
        $viewerOnly->givePermissionTo('reports.leave_balance_view');

        $this->actingAs($viewerOnly)
            ->get(route('reports.leave_balance.export'))
            ->assertRedirect()
            ->assertSessionHas('error', 'You do not have permission to perform this action.');

        $this->actingAs($viewerOnly)
            ->getJson(route('reports.leave_balance.export'))
            ->assertForbidden();
    }

    public function test_export_generates_excel_with_all_matching_filtered_records_across_pagination(): void
    {
        $exporter = User::factory()->create(['name' => 'Exporter User', 'is_active' => true, 'delete_status' => false]);
        $exporter->givePermissionTo(['reports.leave_balance_view', 'reports.leave_balance_export']);

        $salesDept = Department::create(['name' => 'Sales', 'status' => true]);
        $hrDept = Department::create(['name' => 'HR', 'status' => true]);

        $annual = LeaveType::create([
            'name' => 'Annual Leave',
            'code' => 'AL',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
        ]);

        // 6 employees in Sales (more than per_page=5), plus 1 in HR (should be filtered out).
        for ($i = 1; $i <= 6; $i++) {
            $emp = User::factory()->create(['name' => "Sales Rep {$i}", 'is_active' => true, 'delete_status' => false]);
            UserDetail::create(['user_id' => $emp->id, 'employee_id' => "SAL-0{$i}", 'department_id' => $salesDept->id]);

            UserLeaveBalance::create([
                'user_id' => $emp->id,
                'leave_type_id' => $annual->id,
                'year' => 2026,
                'valid_from' => '2026-01-01',
                'valid_to' => '2026-12-31',
                'yearly_entitlement' => 20,
                'monthly_entitlement' => 5,
                'opening_balance' => 18,
                'carry_forward_balance' => 2,
                'current_balance' => 18.5,
                'status' => true,
            ]);

            if ($i === 1) {
                LeaveRequest::create([
                    'user_id' => $emp->id,
                    'leave_type_id' => $annual->id,
                    'type' => 'half_day',
                    'requested_from_date' => '2026-06-01',
                    'requested_to_date' => '2026-06-03',
                    'duration' => 1.5,
                    'approved_from_date' => '2026-06-01',
                    'approved_to_date' => '2026-06-03',
                    'approved_duration' => 1.5,
                    'paid_days' => 1.5,
                    'unpaid_days' => 0,
                    'status' => 'approved',
                ]);
            }
        }

        $hrEmp = User::factory()->create(['name' => 'HR Rep', 'is_active' => true, 'delete_status' => false]);
        UserDetail::create(['user_id' => $hrEmp->id, 'employee_id' => 'HR-01', 'department_id' => $hrDept->id]);

        $response = $this->actingAs($exporter)->get(route('reports.leave_balance.export', [
            'department_id' => [$salesDept->id],
            'per_page' => 5,
            'page' => 2,
        ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'leave-balance-report-2026-08-15.xlsx',
            (string) $response->headers->get('content-disposition')
        );

        $filePath = $response->getFile()->getPathname();
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray();

        // Row 1: Title; Row 2: Leave Period; Row 3: Departments; Row 4: Generated At; Row 5: Spacer; Row 6: Headings; Rows 7-12: 6 Sales Rep rows
        $this->assertSame('Leave Balance Report', $rows[0][0]);
        $this->assertSame('Leave Period:', $rows[1][0]);
        $this->assertSame('Current Leave Period', $rows[1][1]);
        $this->assertSame('Departments:', $rows[2][0]);
        $this->assertSame('Sales', $rows[2][1]);
        $this->assertSame('Generated At:', $rows[3][0]);

        $this->assertCount(12, $rows);
        $this->assertSame([
            'Users',
            'Employee Code',
            'Team',
            'Department',
            'Leave Type',
            'Leave Period',
            'Allocated Days',
            'Used Paid Days',
            'Used Unpaid Days',
            'Pending Days',
            'Available Balance',
        ], $rows[5]);

        $this->assertSame('E8EEF9', $sheet->getStyle('A6')->getFill()->getStartColor()->getRGB());
        $this->assertGreaterThanOrEqual(13.25, $sheet->getColumnDimension('A')->getWidth());

        $this->assertSame('Sales Rep 1', $rows[6][0]);
        $this->assertSame('SAL-01', $rows[6][1]);
        $this->assertSame('N/A', $rows[6][2]);
        $this->assertSame('Sales', $rows[6][3]);
        $this->assertSame('Annual Leave', $rows[6][4]);
        $this->assertSame('01 Jan 2026 - 31 Dec 2026', $rows[6][5]);
        $this->assertEquals(20, $rows[6][6]);
        $this->assertEquals(1.5, $rows[6][7]);
        $this->assertEquals(0, $rows[6][8]);
        $this->assertEquals(0, $rows[6][9]);
        $this->assertEquals(18.5, $rows[6][10]);
    }
}
