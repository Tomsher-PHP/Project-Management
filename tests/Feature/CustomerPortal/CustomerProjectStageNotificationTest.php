<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStageHistory;
use App\Models\ProjectStageRoadmap;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\CustomerPortal\CustomerNotificationService;
use App\Services\CustomerPortal\ProjectNotificationService as CustomerProjectNotificationService;
use App\Services\ProjectServices;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CustomerProjectStageNotificationTest extends TestCase
{
    private static bool $migrated = false;

    private ProjectServices $projectServices;
    private ProjectStatus $openStatus;
    private ProjectStage $stageOne;
    private ProjectStage $stageTwo;
    private ProjectStage $stageThree;

    /**
     * @var array<int, string>
     */
    private array $tablesToClean = [
        'activity_log',
        'customer_notifications',
        'customers',
        'jobs',
        'model_has_permissions',
        'notifications',
        'project_stage_histories',
        'project_stage_roadmaps',
        'project_status_histories',
        'project_timelines',
        'projects',
        'sessions',
        'users',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (! self::$migrated) {
            if (! Schema::hasTable('customer_notifications')) {
                Artisan::call('migrate', ['--force' => true]);
            }
            self::$migrated = true;
        }

        $this->cleanTestTables();

        foreach (['project.create', 'project.edit', 'project.status_change', 'project.view', 'project.view_all_projects'] as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        $this->projectServices = app(ProjectServices::class);

        $this->openStatus = ProjectStatus::firstOrCreate(
            ['name' => 'CPSN Open'],
            ['code' => '994001', 'color' => '#3B82F6', 'type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true, 'is_completed' => false, 'is_default' => true]
        );
        $this->stageOne = ProjectStage::firstOrCreate(
            ['name' => 'CPSN Discovery'],
            ['code' => '994101', 'color' => '#6366F1', 'sort_order' => 1, 'is_active' => true, 'is_default' => true]
        );
        $this->stageTwo = ProjectStage::firstOrCreate(
            ['name' => 'CPSN Implementation'],
            ['code' => '994102', 'color' => '#10B981', 'sort_order' => 2, 'is_active' => true]
        );
        $this->stageThree = ProjectStage::firstOrCreate(
            ['name' => 'CPSN Launch'],
            ['code' => '994103', 'color' => '#F59E0B', 'sort_order' => 3, 'is_active' => true]
        );
    }

    protected function tearDown(): void
    {
        $this->cleanTestTables();
        parent::tearDown();
    }

    private function cleanTestTables(): void
    {
        if (DB::connection()->getDatabaseName() === 'db_project_management') {
            throw new \RuntimeException('Refusing to clean primary development database.');
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->tablesToClean as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->delete();
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function createStaff(): User
    {
        $user = User::factory()->create(['is_active' => true, 'delete_status' => false]);
        $user->givePermissionTo(['project.create', 'project.edit', 'project.status_change', 'project.view', 'project.view_all_projects']);

        return $user;
    }

    private function createCustomer(array $overrides = []): Customer
    {
        return Customer::create(array_merge([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'Portal Stage Customer',
            'email' => 'cpsn-' . uniqid() . '@example.com',
            'username' => 'cpsn_' . uniqid(),
            'password' => Hash::make('SecretPass123!'),
            'password_set_at' => now(),
            'is_active' => true,
            'login_enabled' => true,
        ], $overrides));
    }

    private function createProject(Customer $customer, array $overrides = []): Project
    {
        return Project::create(array_merge([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Stage Test Project ' . uniqid(),
            'customer_id' => $customer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->openStatus->id,
            'project_stage_id' => $this->stageOne->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ], $overrides));
    }

    private function signInCustomerWithJar(Customer $customer): array
    {
        config(['session.driver' => 'database']);

        $jar = [];
        $loginPage = $this->sendWithJar('GET', route('customer.login', [], false), $jar);
        preg_match('/name="_token"\s+value="([^"]+)"/', $loginPage->getContent(), $matches);

        $this->sendWithJar('POST', route('customer.login.store', [], false), $jar, [
            '_token' => $matches[1] ?? '',
            'username' => $customer->username,
            'password' => 'SecretPass123!',
        ])->assertRedirect(route('customer.dashboard'));

        return $jar;
    }

    private function sendWithJar(string $method, string $uri, array &$jar, array $data = [], array $server = [])
    {
        $cookiesToSend = [];
        foreach ($jar as $name => $cookie) {
            if ($name === '_csrf') {
                continue;
            }
            if (str_starts_with($uri, $cookie['path'])) {
                $cookiesToSend[$name] = $cookie['value'];
            }
        }

        $response = $this->call($method, $uri, $data, $cookiesToSend, [], $server);

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() < time()) {
                unset($jar[$cookie->getName()]);
            } else {
                $jar[$cookie->getName()] = [
                    'value' => $cookie->getValue(),
                    'path' => $cookie->getPath() ?: '/',
                ];
            }
        }

        return $response;
    }

    public function test_admin_stage_change_notifies_customer_and_appears_in_customer_portal_feed(): void
    {
        $staff = $this->createStaff();
        $customer = $this->createCustomer();
        $otherCustomer = $this->createCustomer();
        $project = $this->createProject($customer, [
            'name' => 'Website Redesign',
            'project_stage_id' => $this->stageOne->id,
        ]);
        ProjectStageRoadmap::create([
            'project_id' => $project->id,
            'project_stage_id' => $this->stageOne->id,
            'stage_name' => $this->stageOne->name,
            'stage_color' => $this->stageOne->color,
            'sort_order' => 1,
        ]);
        ProjectStageRoadmap::create([
            'project_id' => $project->id,
            'project_stage_id' => $this->stageTwo->id,
            'stage_name' => $this->stageTwo->name,
            'stage_color' => $this->stageTwo->color,
            'sort_order' => 2,
        ]);

        $this->actingAs($staff)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $this->stageTwo->id,
                'change_date' => now()->toDateString(),
                'remarks' => 'Moving to implementation',
            ])
            ->assertOk();

        $history = ProjectStageHistory::query()->where('project_id', $project->id)->latest('id')->first();
        $this->assertNotNull($history);

        $notification = CustomerNotification::query()->forCustomer($customer)->latest('id')->first();
        $this->assertNotNull($notification);
        $this->assertSame(CustomerNotification::TYPE_PROJECT_STAGE_CHANGED, $notification->type);
        $this->assertSame('Project stage updated', $notification->title);
        $this->assertStringContainsString('Website Redesign', $notification->message);
        $this->assertStringContainsString('CPSN Discovery', $notification->message);
        $this->assertStringContainsString('CPSN Implementation', $notification->message);
        $this->assertSame("/c-portal/projects/{$project->id}", $notification->action_url);
        $this->assertSame("project:{$project->id}:stage-change:{$history->id}", $notification->dedupe_key);
        $this->assertSame('CPSN Discovery', $notification->data['previous_stage_name'] ?? null);
        $this->assertSame('CPSN Implementation', $notification->data['new_stage_name'] ?? null);
        $this->assertSame(0, CustomerNotification::query()->forCustomer($otherCustomer)->count());

        $jar = $this->signInCustomerWithJar($customer);
        $this->sendWithJar('GET', route('customer.notifications.feed', [], false), $jar, [], ['HTTP_ACCEPT' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonPath('data.items.0.id', $notification->id)
            ->assertJsonPath('data.items.0.type', CustomerNotification::TYPE_PROJECT_STAGE_CHANGED)
            ->assertJsonPath('data.items.0.action_url', "/c-portal/projects/{$project->id}");

        $otherJar = $this->signInCustomerWithJar($otherCustomer);
        $this->sendWithJar('GET', route('customer.notifications.feed', [], false), $otherJar, [], ['HTTP_ACCEPT' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0)
            ->assertJsonCount(0, 'data.items');
    }

    public function test_stage_change_uses_project_roadmap_custom_stage_names_and_handles_not_started(): void
    {
        $staff = $this->createStaff();
        $customer = $this->createCustomer();
        $project = $this->createProject($customer, [
            'name' => 'Roadmap Portal App',
            'project_stage_id' => null,
        ]);

        ProjectStageRoadmap::create([
            'project_id' => $project->id,
            'project_stage_id' => $this->stageOne->id,
            'stage_name' => 'Custom Blueprinting',
            'stage_color' => '#6366F1',
            'sort_order' => 1,
        ]);
        ProjectStageRoadmap::create([
            'project_id' => $project->id,
            'project_stage_id' => $this->stageTwo->id,
            'stage_name' => 'Custom Build Phase',
            'stage_color' => '#10B981',
            'sort_order' => 2,
        ]);

        // Transition from Not Started (null) -> first roadmap stage
        $this->actingAs($staff)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $this->stageOne->id,
                'change_date' => now()->toDateString(),
            ])
            ->assertOk();

        $firstNotif = CustomerNotification::query()->forCustomer($customer)->latest('id')->first();
        $this->assertNotNull($firstNotif);
        $this->assertSame('Not Started', $firstNotif->data['previous_stage_name'] ?? null);
        $this->assertSame('Custom Blueprinting', $firstNotif->data['new_stage_name'] ?? null);
        $this->assertStringContainsString('Not Started', $firstNotif->message);
        $this->assertStringContainsString('Custom Blueprinting', $firstNotif->message);

        // Transition from first roadmap stage -> second roadmap stage
        $this->actingAs($staff)
            ->patchJson(route('projects.updateProjectStage', $project), [
                'project_stage_id' => $this->stageTwo->id,
                'change_date' => now()->toDateString(),
            ])
            ->assertOk();

        $secondNotif = CustomerNotification::query()->forCustomer($customer)->latest('id')->first();
        $this->assertNotNull($secondNotif);
        $this->assertSame('Custom Blueprinting', $secondNotif->data['previous_stage_name'] ?? null);
        $this->assertSame('Custom Build Phase', $secondNotif->data['new_stage_name'] ?? null);
        $this->assertStringContainsString('Custom Blueprinting', $secondNotif->message);
        $this->assertStringContainsString('Custom Build Phase', $secondNotif->message);
    }

    public function test_no_notification_when_stage_unchanged_update_fails_or_project_inaccessible(): void
    {
        $staff = $this->createStaff();
        $customer = $this->createCustomer();

        // 1. Unassigned stage template project is rejected without notification
        $legacyProject = $this->createProject($customer, ['project_stage_id' => $this->stageOne->id]);
        $this->actingAs($staff)
            ->patchJson(route('projects.updateProjectStage', $legacyProject), [
                'project_stage_id' => $this->stageOne->id,
                'change_date' => now()->toDateString(),
            ])
            ->assertStatus(422);
        $this->assertSame(0, CustomerNotification::query()->forCustomer($customer)->count());

        // 2. Failed roadmap transition (skipping stage without required remarks)
        $roadmapProject = $this->createProject($customer, ['project_stage_id' => $this->stageOne->id]);
        ProjectStageRoadmap::create([
            'project_id' => $roadmapProject->id,
            'project_stage_id' => $this->stageOne->id,
            'stage_name' => 'Stage 1',
            'stage_color' => '#6366F1',
            'sort_order' => 1,
        ]);
        ProjectStageRoadmap::create([
            'project_id' => $roadmapProject->id,
            'project_stage_id' => $this->stageTwo->id,
            'stage_name' => 'Stage 2',
            'stage_color' => '#10B981',
            'sort_order' => 2,
        ]);
        ProjectStageRoadmap::create([
            'project_id' => $roadmapProject->id,
            'project_stage_id' => $this->stageThree->id,
            'stage_name' => 'Stage 3',
            'stage_color' => '#F59E0B',
            'sort_order' => 3,
        ]);

        $this->actingAs($staff)
            ->patchJson(route('projects.updateProjectStage', $roadmapProject), [
                'project_stage_id' => $this->stageThree->id,
                'change_date' => now()->toDateString(),
            ])
            ->assertStatus(422);
        $this->assertSame(0, CustomerNotification::query()->forCustomer($customer)->count());

        // 3. Private, inactive, and system projects do not notify customer
        $privateProject = $this->createProject($customer, ['is_public' => false, 'project_stage_id' => $this->stageOne->id]);
        $inactiveProject = $this->createProject($customer, ['is_active' => false, 'project_stage_id' => $this->stageOne->id]);
        $systemProject = $this->createProject($customer, ['project_stage_id' => $this->stageOne->id]);
        $systemProject->forceFill(['is_system' => true])->save();

        $this->projectServices->updateStage($privateProject, $this->stageTwo->id, now()->toDateString(), null, $staff);
        $this->projectServices->updateStage($inactiveProject, $this->stageTwo->id, now()->toDateString(), null, $staff);
        $this->actingAs($staff)
            ->patchJson(route('projects.updateProjectStage', $systemProject), [
                'project_stage_id' => $this->stageTwo->id,
                'change_date' => now()->toDateString(),
            ])
            ->assertForbidden();

        $this->assertSame(0, CustomerNotification::query()->forCustomer($customer)->count());

        // 4. Ineligible customer (login disabled)
        $disabledCustomer = $this->createCustomer(['login_enabled' => false]);
        $disabledCustomerProject = $this->createProject($disabledCustomer, ['project_stage_id' => $this->stageOne->id]);
        $this->projectServices->updateStage($disabledCustomerProject, $this->stageTwo->id, now()->toDateString(), null, $staff);
        $this->assertSame(0, CustomerNotification::query()->forCustomer($disabledCustomer)->count());
    }

    public function test_duplicate_stage_change_notifications_are_prevented_and_read_at_preserved(): void
    {
        $customer = $this->createCustomer();
        $project = $this->createProject($customer, ['project_stage_id' => $this->stageTwo->id]);
        $svc = app(CustomerProjectNotificationService::class);
        $notifSvc = app(CustomerNotificationService::class);

        $this->assertTrue($svc->notifyProjectStageChanged(
            $project,
            $this->stageOne->id,
            $this->stageTwo->id,
            'CPSN Discovery',
            'CPSN Implementation',
            501,
            $customer->id
        ));

        $first = CustomerNotification::query()->forCustomer($customer)->latest('id')->first();
        $this->assertNotNull($first);
        $notifSvc->markAsRead($customer, $first);
        $readAt = $first->fresh()->read_at;
        $this->assertNotNull($readAt);

        // Retry with same dedupe key does not create a duplicate or clear read_at
        $this->assertTrue($svc->notifyProjectStageChanged(
            $project,
            $this->stageOne->id,
            $this->stageTwo->id,
            'CPSN Discovery',
            'CPSN Implementation',
            501,
            $customer->id
        ));

        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());
        $this->assertTrue($first->fresh()->read_at->equalTo($readAt));
    }
}
