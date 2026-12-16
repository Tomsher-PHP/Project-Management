<?php

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BreakWorkReportIntegrationTest extends TestCase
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
    }

    public function test_view_only_user_sees_sidebar_menu_but_not_export_button(): void
    {
        $user = User::factory()->create([
            'is_super_admin' => false,
            'is_active' => true,
        ]);
        $user->givePermissionTo('reports.break_work_view');

        $response = $this->actingAs($user)->get(route('reports.break_work', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-10',
        ]));

        $response->assertOk();
        $response->assertSee('Performance');
        $response->assertSee('Break work');
        $response->assertSee(route('reports.break_work'), false);
        $response->assertDontSee('<form method="GET" action="' . route('reports.break_work.export') . '"', false);
        $response->assertDontSee('Export Excel');
    }

    public function test_view_and_export_user_sees_export_button_only_with_eligible_date_range(): void
    {
        $user = User::factory()->create([
            'is_super_admin' => false,
            'is_active' => true,
        ]);
        $user->givePermissionTo(['reports.break_work_view', 'reports.break_work_export']);

        // Initial load defaults to this month (eligible <= 31 days): export button visible
        $initialLoad = $this->actingAs($user)->get(route('reports.break_work'));
        $initialLoad->assertOk();
        $initialLoad->assertSee('Break work');
        $initialLoad->assertSee('break-work-report-export-form', false);
        $initialLoad->assertSee(route('reports.break_work.export'), false);

        // Explicitly cleared date range: export button hidden
        $withoutDates = $this->actingAs($user)->get(route('reports.break_work', [
            'start_date' => '',
            'end_date' => '',
        ]));
        $withoutDates->assertOk();
        $withoutDates->assertSee('Break work');
        $withoutDates->assertDontSee('<form method="GET" action="' . route('reports.break_work.export') . '"', false);
        $withoutDates->assertDontSee('Export Excel');

        // With eligible date range: export button visible
        $withDates = $this->actingAs($user)->get(route('reports.break_work', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-10',
        ]));
        $withDates->assertOk();
        $withDates->assertSee('break-work-report-export-form', false);
        $withDates->assertSee(route('reports.break_work.export'), false);
    }

    public function test_export_only_user_does_not_see_break_work_in_either_sidebar(): void
    {
        $user = User::factory()->create([
            'is_super_admin' => false,
            'is_active' => true,
        ]);
        $user->givePermissionTo('reports.break_work_export');

        $this->actingAs($user);

        $sidebar = $this->view('layouts.sidebar');
        $sidebar->assertDontSee('Break work');
        $sidebar->assertDontSee(route('reports.break_work'), false);

        $sidebar2 = $this->view('layouts.sidebar2');
        $sidebar2->assertDontSee('Break work');
        $sidebar2->assertDontSee(route('reports.break_work'), false);
    }
}
