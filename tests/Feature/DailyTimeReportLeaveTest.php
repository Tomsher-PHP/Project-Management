<?php

namespace Tests\Feature;

use App\Exports\DailyTimeReportExport;
use App\Models\Configuration;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserShiftAssignment;
use App\Services\Reports\DailyTimeReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DailyTimeReportLeaveTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Configuration::create([
            'company_name' => 'Test Company',
            'email' => 'admin@example.com',
        ]);

        foreach (['report.daily_time', 'report.daily_time_export'] as $permissionName) {
            Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        $this->admin = User::factory()->create([
            'is_super_admin' => true,
        ]);

        $this->employee = User::factory()->create([
            'name' => 'Jane Doe',
            'is_active' => true,
        ]);

        config([
            'constants.timezone' => 'UTC',
            'constants.date_format' => 'Y-m-d',
            'constants.time_format' => 'H:i',
        ]);
    }

    public function test_daily_time_report_prioritizes_leave_over_day_off_and_marks_worked_time_green(): void
    {
        $shift = Shift::create([
            'name' => 'Morning Shift',
            'time_from' => '09:00:00',
            'time_to' => '18:00:00',
            'break_duration' => 3600,
            'color_code' => '#3B82F6',
            'is_active' => true,
        ]);

        $assignment = UserShiftAssignment::create([
            'user_id' => $this->employee->id,
            'shift_id' => $shift->id,
            'shift_name' => 'Morning Shift',
            'time_from' => '09:00:00',
            'time_to' => '18:00:00',
            'break_duration' => 3600,
            'color_code' => '#3B82F6',
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
        ]);

        // 2026-12-05 is Saturday (dayOfWeek = 6, week_number = 1)
        // 2026-12-06 is Sunday (dayOfWeek = 0, week_number = 1)
        $assignment->weekends()->createMany([
            ['weekday' => 6, 'week_number' => 1],
            ['weekday' => 0, 'week_number' => 1],
        ]);

        $annualLeaveType = LeaveType::create([
            'name' => 'Annual',
            'code' => 'ANN',
            'color' => '#2563EB',
            'is_paid' => true,
            'status' => true,
        ]);

        $sickLeaveType = LeaveType::create([
            'name' => 'Sick Leave',
            'code' => 'SL',
            'is_paid' => true,
            'status' => true,
        ]);

        // Approved leave on working day (2026-12-04) AND Day Off (2026-12-05)
        LeaveRequest::create([
            'user_id' => $this->employee->id,
            'leave_type_id' => $annualLeaveType->id,
            'type' => 'full_day',
            'requested_from_date' => '2026-12-04',
            'requested_to_date' => '2026-12-05',
            'approved_from_date' => '2026-12-04',
            'approved_to_date' => '2026-12-05',
            'duration' => 2,
            'approved_duration' => 2,
            'status' => 'approved',
        ]);

        // Rejected leave on 2026-12-07 should be ignored
        LeaveRequest::create([
            'user_id' => $this->employee->id,
            'leave_type_id' => $sickLeaveType->id,
            'type' => 'full_day',
            'requested_from_date' => '2026-12-07',
            'requested_to_date' => '2026-12-07',
            'duration' => 1,
            'status' => 'rejected',
        ]);

        $request = Request::create('/reports/daily-time', 'GET', [
            'from_date' => '2026-12-04',
            'to_date' => '2026-12-07',
            'user_id' => [$this->employee->id],
        ]);
        $request->setUserResolver(fn () => $this->admin);

        $service = app(DailyTimeReportService::class);
        $reportData = $service->getReportData($request, 50);
        $rowsByDate = collect($reportData['reports']->items())->keyBy('date');

        // 2026-12-04: working day + approved Annual leave => shows On Annual Leave, worked_time_status = success
        $leaveDay = $rowsByDate->get('2026-12-04');
        $this->assertNotNull($leaveDay);
        $this->assertTrue($leaveDay['is_on_leave']);
        $this->assertSame('#2563EB', $leaveDay['leave_color']);
        $this->assertSame('On Annual Leave', $leaveDay['shift_working_hour']);
        $this->assertSame('success', $leaveDay['worked_time_status']);

        // 2026-12-05: Day Off + approved Annual leave => Leave takes priority over Day Off
        $leaveAndDayOff = $rowsByDate->get('2026-12-05');
        $this->assertNotNull($leaveAndDayOff);
        $this->assertTrue($leaveAndDayOff['is_on_leave']);
        $this->assertSame('On Annual Leave', $leaveAndDayOff['shift_working_hour']);
        $this->assertSame('success', $leaveAndDayOff['worked_time_status']);

        // 2026-12-06: Day Off only => Day Off, worked_time_status = success
        $dayOffOnly = $rowsByDate->get('2026-12-06');
        $this->assertNotNull($dayOffOnly);
        $this->assertFalse($dayOffOnly['is_on_leave']);
        $this->assertSame('Day Off', $dayOffOnly['shift_working_hour']);
        $this->assertSame('success', $dayOffOnly['worked_time_status']);

        // 2026-12-07: Rejected leave => normal shift hours, worked_time_status = danger
        $normalDay = $rowsByDate->get('2026-12-07');
        $this->assertNotNull($normalDay);
        $this->assertFalse($normalDay['is_on_leave']);
        $this->assertSame('8h 00m', $normalDay['shift_working_hour']);
        $this->assertSame('danger', $normalDay['worked_time_status']);

        // Verify Excel export outputs leave label and green worked time styling
        $rowsCollection = collect($reportData['reports']->items());
        $export = new DailyTimeReportExport(
            $rowsCollection,
            $service->getColumnLabels(),
            $request->all(),
            Carbon::parse('2026-12-07 12:00:00')
        );

        $exportRows = $export->collection()->values();
        // Default sort is date DESC: 07, 06, 05, 04
        $this->assertSame('8h 00m', $exportRows[0]['Shift Hours']);
        $this->assertSame('Day Off', $exportRows[1]['Shift Hours']);
        $this->assertSame('On Annual Leave', $exportRows[2]['Shift Hours']);
        $this->assertSame('On Annual Leave', $exportRows[3]['Shift Hours']);

        // Verify green styling on Worked Hours cell for leave row in generated spreadsheet
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $startRow = (int) ltrim($export->startCell(), 'A');
        $sheet->fromArray($export->headings(), null, "A{$startRow}");
        $sheet->fromArray($exportRows->map(fn ($r) => array_values($r))->all(), null, 'A' . ($startRow + 1));

        $eventClass = \Maatwebsite\Excel\Events\AfterSheet::class;
        $maatevents = $export->registerEvents();
        $sheetWrapper = new \Maatwebsite\Excel\Sheet($sheet);
        $maatevents[$eventClass](new \Maatwebsite\Excel\Events\AfterSheet($sheetWrapper, $export));

        // Worked Hours is column H (8th column), row for 2026-12-04 is $startRow + 4
        $leaveWorkedColor = $sheet->getStyle('H' . ($startRow + 4))->getFont()->getColor()->getRGB();
        $this->assertSame('166534', $leaveWorkedColor);

        // Normal day with 0 worked hours (2026-12-07) is $startRow + 1 => danger red B91C1C
        $normalWorkedColor = $sheet->getStyle('H' . ($startRow + 1))->getFont()->getColor()->getRGB();
        $this->assertSame('B91C1C', $normalWorkedColor);

        // Verify Blade view renders leave in green and Day Off in amber
        $response = $this->actingAs($this->admin)->get(route('reports.daily_time', [
            'from_date' => '2026-12-04',
            'to_date' => '2026-12-07',
            'user_id' => [$this->employee->id],
        ]));

        $response->assertOk();
        $response->assertSee('On Annual Leave');
        $response->assertSee('style="color: #2563EB;"', false);
        $response->assertSee('Day Off');
        $response->assertSee('text-amber-700');
    }
}
