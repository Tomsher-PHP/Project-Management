<?php

namespace Tests\Feature;

use App\Models\BreakWorkRequest;
use App\Models\Configuration;
use App\Models\User;
use App\Models\UserDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BreakWorkReportExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Configuration::create([
            'company_name' => 'Test Company',
            'email' => 'admin@example.com',
        ]);

        foreach (['reports.break_work_view', 'reports.break_work_export'] as $permissionName) {
            Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        config([
            'constants.timezone' => 'UTC',
            'constants.date_format' => 'Y-m-d',
            'constants.time_format' => 'H:i',
        ]);
    }

    public function test_unauthorized_user_cannot_access_export_endpoint(): void
    {
        $viewOnlyUser = User::factory()->create([
            'is_super_admin' => false,
            'is_active' => true,
        ]);
        $viewOnlyUser->givePermissionTo('reports.break_work_view');

        $this->actingAs($viewOnlyUser)
            ->from('/reports/break-work-report')
            ->get(route('reports.break_work.export', [
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-10',
            ]))
            ->assertRedirect('/reports/break-work-report')
            ->assertSessionHas('error', 'You do not have permission to perform this action.');

        $this->actingAs($viewOnlyUser)
            ->getJson(route('reports.break_work.export', [
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-10',
            ]))
            ->assertForbidden();
    }

    public function test_invalid_reversed_or_excessive_date_ranges_are_rejected(): void
    {
        $admin = User::factory()->create([
            'is_super_admin' => true,
            'is_active' => true,
        ]);

        // Missing date range
        $this->actingAs($admin)
            ->from('/reports/break-work-report')
            ->get(route('reports.break_work.export'))
            ->assertSessionHasErrors('export');

        // Excessive (> 31 days)
        $this->actingAs($admin)
            ->from('/reports/break-work-report')
            ->get(route('reports.break_work.export', [
                'start_date' => '2026-11-01',
                'end_date' => '2026-12-15',
            ]))
            ->assertSessionHasErrors('export');

        // Reversed date range
        $this->actingAs($admin)
            ->from('/reports/break-work-report')
            ->get(route('reports.break_work.export', [
                'start_date' => '2026-12-15',
                'end_date' => '2026-12-01',
            ]))
            ->assertSessionHasErrors('export');

        // Invalid date string
        $this->actingAs($admin)
            ->from('/reports/break-work-report')
            ->get(route('reports.break_work.export', [
                'start_date' => 'not-a-date',
            ]))
            ->assertSessionHasErrors('export');
    }

    public function test_authorized_user_can_export_filtered_accessible_records_and_visible_columns(): void
    {
        $manager = User::factory()->create([
            'name' => 'Manager User',
            'is_super_admin' => false,
            'is_active' => true,
        ]);
        $manager->givePermissionTo(['reports.break_work_view', 'reports.break_work_export']);

        $subordinate = User::factory()->create(['name' => 'Subordinate User']);
        $outsider = User::factory()->create(['name' => 'Outsider User']);

        UserDetail::create([
            'user_id' => $subordinate->id,
            'reporter_id' => $manager->id,
        ]);

        BreakWorkRequest::create([
            'user_id' => $subordinate->id,
            'work_date' => '2026-12-10',
            'started_at' => '2026-12-10 12:00:00',
            'ended_at' => '2026-12-10 12:30:00',
            'duration_seconds' => 1800,
            'description' => '=CMD("calc") Formula Safe Note',
            'status' => BreakWorkRequest::STATUS_APPROVED,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_COMPLETED,
            'approved_by' => $manager->id,
            'approved_at' => '2026-12-10 13:00:00',
            'added_by' => $subordinate->id,
        ]);

        // Non-approved record should never be exported
        BreakWorkRequest::create([
            'user_id' => $subordinate->id,
            'work_date' => '2026-12-10',
            'started_at' => '2026-12-10 14:00:00',
            'ended_at' => '2026-12-10 14:15:00',
            'duration_seconds' => 900,
            'description' => 'Pending break request',
            'status' => BreakWorkRequest::STATUS_PENDING,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_PENDING,
            'added_by' => $subordinate->id,
        ]);

        // Outsider record should not be exported even if user_id is manually passed
        BreakWorkRequest::create([
            'user_id' => $outsider->id,
            'work_date' => '2026-12-10',
            'started_at' => '2026-12-10 12:00:00',
            'ended_at' => '2026-12-10 12:30:00',
            'duration_seconds' => 1800,
            'description' => 'Outsider secret work',
            'status' => BreakWorkRequest::STATUS_APPROVED,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_COMPLETED,
            'added_by' => $outsider->id,
        ]);

        $response = $this->actingAs($manager)->get(route('reports.break_work.export', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-15',
            'visible_columns' => 'user,work_date,duration,description,status,processing_status,invalid_col',
        ]));

        $response->assertOk();
        $contentDisposition = (string) $response->headers->get('content-disposition');
        $this->assertStringContainsString('break_work_report_user_' . $manager->id . '_', $contentDisposition);
        $this->assertStringContainsString('.xlsx', $contentDisposition);

        $filePath = $response->getFile()->getPathname();
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertSame('Break-to-Work Report', $sheet->getCell('A1')->getValue());
        $this->assertSame('Date Range:', $sheet->getCell('A2')->getValue());
        $this->assertSame('2026-12-01 - 2026-12-15', $sheet->getCell('B2')->getValue());

        // Header row: 1 filter summary row ("Date Range") + 4 = row 5
        $this->assertSame('User', $sheet->getCell('A5')->getValue());
        $this->assertSame('Work Date', $sheet->getCell('B5')->getValue());
        $this->assertSame('Duration', $sheet->getCell('C5')->getValue());
        $this->assertSame('Description', $sheet->getCell('D5')->getValue());
        $this->assertNull($sheet->getCell('E5')->getValue());

        // Data row 6
        $this->assertSame('Subordinate User', $sheet->getCell('A6')->getValue());
        $this->assertSame('2026-12-10', $sheet->getCell('B6')->getValue());
        $this->assertSame(formatSecondsToHMS(1800), $sheet->getCell('C6')->getValue());
        $this->assertSame('=CMD("calc") Formula Safe Note', $sheet->getCell('D6')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('D6')->getDataType());

        // Pending and outsider rows must not exist
        $this->assertNull($sheet->getCell('A7')->getValue());
    }
}
