<?php

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ReportDefaultDateRangeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Configuration::create([
            'company_name' => 'Test Company',
            'email' => 'admin@example.com',
        ]);

        $permissions = [
            'reports.time_tracking_view',
            'reports.break_work_view',
            'reports.daily_time_view',
            'reports.productivity_view',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $this->user = User::factory()->create([
            'is_super_admin' => false,
            'is_active' => true,
        ]);
        $this->user->givePermissionTo($permissions);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_time_tracking_report_defaults_date_range_to_this_month_on_initial_load(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 10, 0, 0, 'UTC'));

        $response = $this->actingAs($this->user)->get(route('reports.time_tracking'));

        $response->assertOk();
        $response->assertSee('name="start_date" value="2026-12-01"', false);
        $response->assertSee('name="end_date" value="2026-12-31"', false);
    }

    public function test_break_work_report_defaults_date_range_to_this_month_on_initial_load(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 10, 0, 0, 'UTC'));

        $response = $this->actingAs($this->user)->get(route('reports.break_work'));

        $response->assertOk();
        $response->assertSee('name="start_date" value="2026-12-01"', false);
        $response->assertSee('name="end_date" value="2026-12-31"', false);
    }

    public function test_daily_time_report_defaults_date_range_to_this_month_on_initial_load(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 10, 0, 0, 'UTC'));

        $response = $this->actingAs($this->user)->get(route('reports.daily_time'));

        $response->assertOk();
        $response->assertSee('name="from_date" value="2026-12-01"', false);
        $response->assertSee('name="to_date" value="2026-12-16"', false);
    }

    public function test_productivity_report_defaults_completed_date_to_this_month_on_initial_load(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 10, 0, 0, 'UTC'));

        $response = $this->actingAs($this->user)->get(route('reports.productivity'));

        $response->assertOk();
        $response->assertSee('name="from_date" value="2026-12-01"', false);
        $response->assertSee('name="to_date" value="2026-12-16"', false);
    }

    public function test_explicit_empty_or_custom_date_filters_are_not_overridden(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 10, 0, 0, 'UTC'));

        $clearedTimeTracking = $this->actingAs($this->user)->get(route('reports.time_tracking', [
            'start_date' => '',
            'end_date' => '',
        ]));
        $clearedTimeTracking->assertOk();
        $clearedTimeTracking->assertDontSee('value="2026-12-01"', false);

        $customProductivity = $this->actingAs($this->user)->get(route('reports.productivity', [
            'from_date' => '2026-11-01',
            'to_date' => '2026-11-15',
        ]));
        $customProductivity->assertOk();
        $customProductivity->assertSee('name="from_date" value="2026-11-01"', false);
        $customProductivity->assertSee('name="to_date" value="2026-11-15"', false);
    }
}
