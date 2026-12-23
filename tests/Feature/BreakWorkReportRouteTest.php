<?php

namespace Tests\Feature;

use App\Models\BreakWorkRequest;
use App\Models\Configuration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BreakWorkReportRouteTest extends TestCase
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

        Permission::firstOrCreate([
            'name' => 'reports.break_work_view',
            'guard_name' => 'web',
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('reports.break_work'))
            ->assertRedirect(route('login'));
    }

    public function test_unauthorized_user_cannot_access_break_work_report(): void
    {
        $user = User::factory()->create([
            'is_super_admin' => false,
            'is_active' => true,
        ]);

        // Web request is redirected back with error by PermissionByType middleware
        $this->actingAs($user)
            ->from('/dashboard')
            ->get(route('reports.break_work'))
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error', 'You do not have permission to perform this action.');

        // JSON/AJAX request receives 403 Forbidden
        $this->actingAs($user)
            ->getJson(route('reports.break_work'))
            ->assertForbidden();
    }

    public function test_authorized_user_can_render_break_work_report_with_records_and_filters(): void
    {
        $admin = User::factory()->create([
            'name' => 'Report Admin',
            'is_super_admin' => true,
            'is_active' => true,
        ]);

        $employee = User::factory()->create([
            'name' => 'Jane Employee',
            'is_active' => true,
        ]);

        BreakWorkRequest::create([
            'user_id' => $employee->id,
            'work_date' => '2026-12-10',
            'started_at' => '2026-12-10 12:00:00',
            'ended_at' => '2026-12-10 12:30:00',
            'duration_seconds' => 1800,
            'description' => 'Worked on urgent deployment',
            'status' => BreakWorkRequest::STATUS_APPROVED,
            'processing_status' => BreakWorkRequest::PROCESSING_STATUS_COMPLETED,
            'approved_by' => $admin->id,
            'approved_at' => '2026-12-10 13:00:00',
            'added_by' => $employee->id,
        ]);

        $response = $this->actingAs($admin)->get(route('reports.break_work', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]));

        $response->assertOk();
        $response->assertSee('Total Break Work Time');
        $response->assertSee('Users');
        $response->assertSee('Total Requests');
        $response->assertSee('Approved Requests');
        $response->assertSee('data-report="break_work_report"', false);
        $response->assertSee('Jane Employee');
        $response->assertSee('Worked on urgent deployment');
        $response->assertSee(formatSecondsToHMS(1800));
        $response->assertDontSee('col-status', false);
        $response->assertDontSee('col-processing_status', false);
        $response->assertDontSee('Request Status');
        $response->assertDontSee('Processing Status');
    }

    public function test_authorized_user_sees_empty_state_when_no_records_match(): void
    {
        $user = User::factory()->create([
            'is_super_admin' => false,
            'is_active' => true,
        ]);
        $user->givePermissionTo('reports.break_work_view');

        $response = $this->actingAs($user)->get(route('reports.break_work'));

        $response->assertOk();
        $response->assertSee('No records found.');
        $response->assertSee('Total Break Work Time');
        $response->assertSee('data-report="break_work_report"', false);
    }
}
