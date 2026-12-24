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
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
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

        // Row 1: Title; Row 2: Leave Period; Row 3: Departments; Row 4: Generated At; Row 5: Spacer; Row 6: Headings; Rows 7-12: 6 Sales Rep rows (1 row per employee)
        $this->assertSame('Leave Balance Report', $rows[0][0]);
        $this->assertSame('Leave Period:', $rows[1][0]);
        $this->assertSame('Current Leave Period', $rows[1][1]);
        $this->assertSame('Departments:', $rows[2][0]);
        $this->assertSame('Sales', $rows[2][1]);
        $this->assertSame('Generated At:', $rows[3][0]);

        $this->assertCount(12, $rows);
        $this->assertSame([
            '#',
            'Users',
            'Leave Period',
            'Annual Leave',
        ], $rows[5]);

        $this->assertSame('E8EEF9', $sheet->getStyle('A6')->getFill()->getStartColor()->getRGB());
        $this->assertGreaterThanOrEqual(22.0, $sheet->getColumnDimension('B')->getWidth());

        $this->assertEquals(1, $rows[6][0]);
        $this->assertSame("Sales Rep 1\nSAL-01", $rows[6][1]);
        $this->assertSame('01 Jan 2026 - 31 Dec 2026', $rows[6][2]);
        $this->assertSame(
            "Allocated: 20\nUsed Paid: 1.5\nUsed Unpaid: 0\nPending: 0\nBalance: 18.5",
            $rows[6][3]
        );
    }

    public function test_export_groups_multiple_leave_types_and_lists_differing_periods_individually(): void
    {
        $exporter = User::factory()->create(['name' => 'Exporter User', 'is_active' => true, 'delete_status' => false]);
        $exporter->givePermissionTo(['reports.leave_balance_view', 'reports.leave_balance_export']);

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

        $emp = User::factory()->create(['name' => 'Alice Smith', 'is_active' => true, 'delete_status' => false]);
        UserDetail::create(['user_id' => $emp->id, 'employee_id' => 'EMP-01']);

        UserLeaveBalance::create([
            'user_id' => $emp->id,
            'leave_type_id' => $annual->id,
            'year' => 2026,
            'valid_from' => '2026-01-01',
            'valid_to' => '2026-12-31',
            'yearly_entitlement' => 20,
            'monthly_entitlement' => 5,
            'opening_balance' => 20,
            'carry_forward_balance' => 0,
            'current_balance' => 17,
            'status' => true,
        ]);

        UserLeaveBalance::create([
            'user_id' => $emp->id,
            'leave_type_id' => $sick->id,
            'year' => 2026,
            'valid_from' => '2026-04-01',
            'valid_to' => '2027-03-31',
            'yearly_entitlement' => 10,
            'monthly_entitlement' => 2,
            'opening_balance' => 10,
            'carry_forward_balance' => 0,
            'current_balance' => 10,
            'status' => true,
        ]);

        $response = $this->actingAs($exporter)->get(route('reports.leave_balance.export', [
            'employee_id' => [$emp->id],
        ]));

        $response->assertOk();

        $spreadsheet = IOFactory::load($response->getFile()->getPathname());
        $rows = $spreadsheet->getActiveSheet()->toArray();

        // Header at row 6 (index 5): Title, Leave Period, Users filter, Generated At, Spacer, Headings
        $this->assertSame(['#', 'Users', 'Leave Period', 'Annual Leave', 'Sick Leave'], $rows[5]);
        $this->assertEquals(1, $rows[6][0]);
        $this->assertSame("Alice Smith\nEMP-01", $rows[6][1]);
        $this->assertSame(
            "Annual Leave: 01 Jan 2026 - 31 Dec 2026\nSick Leave: 01 Apr 2026 - 31 Mar 2027",
            $rows[6][2]
        );
        $this->assertSame(
            "Allocated: 20\nUsed Paid: 0\nUsed Unpaid: 0\nPending: 0\nBalance: 17",
            $rows[6][3]
        );
        $this->assertSame(
            "Allocated: 10\nUsed Paid: 0\nUsed Unpaid: 0\nPending: 0\nBalance: 10",
            $rows[6][4]
        );
    }

    public function test_export_applies_conditional_colours_status_comments_and_numeric_index(): void
    {
        $exporter = User::factory()->create(['name' => 'Exporter User', 'is_active' => true, 'delete_status' => false]);
        $exporter->givePermissionTo(['reports.leave_balance_view', 'reports.leave_balance_export']);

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
        $unpaid = LeaveType::create([
            'name' => 'Unpaid Leave',
            'code' => 'UL',
            'is_paid' => false,
            'is_active' => true,
            'status' => true,
            'sort_order' => 3,
        ]);
        $comp = LeaveType::create([
            'name' => 'Comp Off',
            'code' => 'CO',
            'is_paid' => true,
            'is_active' => true,
            'status' => true,
            'sort_order' => 4,
        ]);

        $emp = User::factory()->create(['name' => 'Status Tester', 'is_active' => true, 'delete_status' => false]);
        UserDetail::create(['user_id' => $emp->id, 'employee_id' => 'ST-01']);

        // 1) Annual: Allocated > 0, Used Paid > 0, Used Unpaid > 0, Pending > 0, Balance > 0
        UserLeaveBalance::create([
            'user_id' => $emp->id,
            'leave_type_id' => $annual->id,
            'year' => 2026,
            'valid_from' => '2026-01-01',
            'valid_to' => '2026-12-31',
            'yearly_entitlement' => 20,
            'monthly_entitlement' => 5,
            'opening_balance' => 20,
            'carry_forward_balance' => 0,
            'current_balance' => 14,
            'status' => true,
        ]);
        LeaveRequest::create([
            'user_id' => $emp->id,
            'leave_type_id' => $annual->id,
            'type' => 'full_day',
            'requested_from_date' => '2026-05-01',
            'requested_to_date' => '2026-05-04',
            'duration' => 4,
            'approved_from_date' => '2026-05-01',
            'approved_to_date' => '2026-05-04',
            'approved_duration' => 4,
            'paid_days' => 3,
            'unpaid_days' => 1,
            'status' => 'approved',
        ]);
        LeaveRequest::create([
            'user_id' => $emp->id,
            'leave_type_id' => $annual->id,
            'type' => 'full_day',
            'requested_from_date' => '2026-09-01',
            'requested_to_date' => '2026-09-02',
            'duration' => 2,
            'status' => 'pending',
        ]);

        // 2) Sick: Allocated > 0 and Balance = 0 -> Fully Utilised (Red)
        UserLeaveBalance::create([
            'user_id' => $emp->id,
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

        // 3) Unpaid: Balance < 0 -> Red, no status label
        UserLeaveBalance::create([
            'user_id' => $emp->id,
            'leave_type_id' => $unpaid->id,
            'year' => 2026,
            'valid_from' => '2026-01-01',
            'valid_to' => '2026-12-31',
            'yearly_entitlement' => 0,
            'monthly_entitlement' => 0,
            'opening_balance' => 0,
            'carry_forward_balance' => 0,
            'current_balance' => -2,
            'status' => true,
        ]);

        // 4) Comp Off: No allocation record -> Grey, Not Allocated

        $response = $this->actingAs($exporter)->get(route('reports.leave_balance.export', [
            'employee_id' => [$emp->id],
        ]));

        $response->assertOk();

        $spreadsheet = IOFactory::load($response->getFile()->getPathname());
        $sheet = $spreadsheet->getActiveSheet();

        $headings = $sheet->toArray()[5];
        $colFor = static fn (string $name): string => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(
            array_search($name, $headings, true) + 1
        );

        // Numeric index cell preserved as numeric data type (Row 7 is first data row)
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('A7')->getDataType());

        // Annual Leave: RichText with exact conditional hex colors
        $annualCoord = $colFor('Annual Leave') . '7';
        $annualCell = $sheet->getCell($annualCoord)->getValue();
        $this->assertInstanceOf(RichText::class, $annualCell);
        $runs = $annualCell->getRichTextElements();
        $this->assertSame('2563EB', $runs[1]->getFont()->getColor()->getRGB()); // Allocated > 0
        $this->assertSame('7C3AED', $runs[3]->getFont()->getColor()->getRGB()); // Used Paid > 0
        $this->assertSame('DC2626', $runs[5]->getFont()->getColor()->getRGB()); // Used Unpaid > 0
        $this->assertSame('D97706', $runs[7]->getFont()->getColor()->getRGB()); // Pending > 0
        $this->assertSame('059669', $runs[9]->getFont()->getColor()->getRGB()); // Balance > 0
        $this->assertTrue($runs[9]->getFont()->getBold());

        // Sick Leave: Fully Utilised
        $sickCoord = $colFor('Sick Leave') . '7';
        $this->assertStringContainsString('Fully Utilised', (string) $sheet->getCell($sickCoord)->getValue());
        $this->assertStringContainsString('Fully Utilised', $sheet->getComment($sickCoord)->getText()->getPlainText());

        // Unpaid Leave: Negative balance -> Red, no status label
        $unpaidCoord = $colFor('Unpaid Leave') . '7';
        $unpaidRuns = $sheet->getCell($unpaidCoord)->getValue()->getRichTextElements();
        $this->assertSame('DC2626', $unpaidRuns[9]->getFont()->getColor()->getRGB());
        $this->assertStringNotContainsString('Fully Utilised', (string) $sheet->getCell($unpaidCoord)->getValue());
        $this->assertStringNotContainsString('Not Allocated', (string) $sheet->getCell($unpaidCoord)->getValue());

        // Comp Off: Not Allocated
        $compCoord = $colFor('Comp Off') . '7';
        $this->assertStringContainsString('Not Allocated', (string) $sheet->getCell($compCoord)->getValue());
        $this->assertStringContainsString('Not Allocated', $sheet->getComment($compCoord)->getText()->getPlainText());
    }
}
