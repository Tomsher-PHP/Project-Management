<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\ApiClient;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Industry;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\ApiClientService;
use App\Services\CustomerPortal\CustomerNotificationService;
use App\Services\CustomerPortal\ProjectNotificationService as CustomerProjectNotificationService;
use App\Services\DataSync\ProjectUpdateService;
use App\Services\ProjectServices;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CustomerProjectNotificationTest extends TestCase
{
    private static bool $migrated = false;

    private ProjectServices $projectServices;
    private ProjectStatus $openStatus;
    private ProjectStatus $inProgressStatus;
    private ProjectStatus $completedStatus;
    private ProjectStage $defaultStage;
    private Industry $industry;
    private Country $country;

    /**
     * @var array<int, string>
     */
    private array $tablesToClean = [
        'activity_log',
        'api_clients',
        'customer_notifications',
        'customers',
        'data_sync_entity_mappings',
        'jobs',
        'model_has_permissions',
        'notifications',
        'project_notification_defaults',
        'project_notification_preferences',
        'project_stage_histories',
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
        RateLimiter::clear('api-client:*');

        foreach (['project.create', 'project.edit', 'project.status_change', 'project.view', 'project.view_all_projects'] as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        $this->projectServices = app(ProjectServices::class);

        $this->openStatus = ProjectStatus::firstOrCreate(
            ['name' => 'CPN Open'],
            ['code' => '993001', 'color' => '#3B82F6', 'type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true, 'is_completed' => false, 'is_default' => true]
        );
        $this->inProgressStatus = ProjectStatus::firstOrCreate(
            ['name' => 'CPN In Progress'],
            ['code' => '993002', 'color' => '#F59E0B', 'type' => ProjectStatus::TYPE_IN_PROGRESS, 'sort_order' => 2, 'is_active' => true, 'is_completed' => false]
        );
        $this->completedStatus = ProjectStatus::firstOrCreate(
            ['name' => 'CPN Completed'],
            ['code' => '993003', 'color' => '#22C55E', 'type' => ProjectStatus::TYPE_COMPLETED, 'sort_order' => 3, 'is_active' => true, 'is_completed' => true]
        );
        $this->defaultStage = ProjectStage::firstOrCreate(
            ['name' => 'CPN Planning'],
            ['code' => '993101', 'color' => '#6366F1', 'sort_order' => 1, 'is_active' => true, 'is_default' => true]
        );
        $this->industry = Industry::firstOrCreate(['code' => '743813'], ['name' => 'Information Technology', 'is_active' => true]);
        $this->country = Country::firstOrCreate(['code' => 'AE'], ['name' => 'United Arab Emirates', 'is_active' => true]);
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
            'name' => 'Portal Project Customer',
            'email' => 'cpn-' . uniqid() . '@example.com',
            'username' => 'cpn_' . uniqid(),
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
            'name' => 'Test Project ' . uniqid(),
            'customer_id' => $customer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->openStatus->id,
            'project_stage_id' => $this->defaultStage->id,
            'is_active' => true,
            'is_public' => true,
            'is_system' => false,
        ], $overrides));
    }

    private function createApiKey(): string
    {
        $created = app(ApiClientService::class)->createClient(
            'Test Sync Client',
            [ApiClient::SCOPE_PROJECTS_WRITE]
        );

        return $created['plain_text_key'];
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

        $dash = $this->sendWithJar('GET', route('customer.dashboard', [], false), $jar);
        if (preg_match('/name="csrf-token"\s+content="([^"]+)"/', $dash->getContent(), $csrfMatches)) {
            $jar['_csrf'] = $csrfMatches[1];
        }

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

        if ($method !== 'GET' && ! isset($data['_token']) && isset($jar['_csrf']) && ! array_key_exists('HTTP_X_CSRF_TOKEN', $server)) {
            $server['HTTP_X_CSRF_TOKEN'] = $jar['_csrf'];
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

    private function sendJsonWithJar(string $method, string $uri, array &$jar, array $data = [], array $server = [])
    {
        $server['HTTP_ACCEPT'] = 'application/json';
        $server['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

        return $this->sendWithJar($method, $uri, $jar, $data, $server);
    }

    public function test_project_creation_rules_for_private_public_system_and_no_customer(): void
    {
        $staff = $this->createStaff();
        $customer = $this->createCustomer();

        // ProjectServices::create() creates private (is_public=false) projects by default -> NO notification
        $privateProject = $this->projectServices->create([
            'name' => 'Private Internal Project',
            'customer_id' => $customer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->openStatus->id,
            'project_stage_id' => $this->defaultStage->id,
            'end_date' => now()->addDays(10)->toDateString(),
        ], $staff);
        $this->assertFalse((bool) $privateProject->fresh()->is_public);
        $this->assertSame(0, CustomerNotification::query()->forCustomer($customer)->count());

        // Public, active, non-system project published -> 1 notification
        $publicProject = $this->createProject($customer, ['name' => 'Portal Public Project']);
        $dispatched = app(CustomerProjectNotificationService::class)->notifyProjectPublished($publicProject, 'created');
        $this->assertTrue($dispatched);
        $created = CustomerNotification::query()->forCustomer($customer)->latest('id')->first();
        $this->assertNotNull($created);
        $this->assertSame(CustomerNotification::TYPE_PROJECT_PUBLISHED, $created->type);
        $this->assertSame('New project available', $created->title);
        $this->assertSame("Your project Portal Public Project is now available in the Customer Portal.", $created->message);
        $this->assertSame("/c-portal/projects/{$publicProject->id}", $created->action_url);
        $this->assertSame("project:{$publicProject->id}:published:created", $created->dedupe_key);

        // Inactive, system, and no-customer projects produce NO notifications
        $inactiveProject = $this->createProject($customer, ['is_active' => false]);
        $systemProject = $this->createProject($customer, ['is_public' => true]);
        $systemProject->forceFill(['is_system' => true])->save();
        $noCustomerProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'No Customer',
            'customer_id' => null,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $this->openStatus->id,
            'project_stage_id' => $this->defaultStage->id,
            'is_active' => true,
            'is_public' => true,
        ]);

        $svc = app(CustomerProjectNotificationService::class);
        $this->assertFalse($svc->notifyProjectPublished($inactiveProject, 'created'));
        $this->assertFalse($svc->notifyProjectPublished($systemProject, 'created'));
        $this->assertFalse($svc->notifyProjectPublished($noCustomerProject, 'created'));
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());
    }

    public function test_publication_transitions_and_repeated_publications(): void
    {
        $staff = $this->createStaff();
        $customer = $this->createCustomer();
        $project = $this->createProject($customer, [
            'name' => 'Toggle Visibility Project',
            'is_public' => false,
        ]);

        // 1. Private -> Public via ProjectController::updateNotificationSettings
        $this->actingAs($staff)
            ->putJson(route('projects.settings.notifications.update', $project), ['is_public' => true])
            ->assertOk();

        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->where('type', CustomerNotification::TYPE_PROJECT_PUBLISHED)->count());

        // 2. Remains accessible (updating name/domain) -> NO duplicate notification
        $this->projectServices->update($project->fresh(), [
            'name' => 'Toggle Visibility Project Renamed',
            'customer_id' => $customer->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'default_billable' => true,
            'end_date' => now()->addDays(15)->toDateString(),
        ], $staff);
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());

        // 3. Public -> Private -> NO notification
        $this->actingAs($staff)
            ->putJson(route('projects.settings.notifications.update', $project), ['is_public' => false])
            ->assertOk();
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());

        // 4. Private -> Public again -> second legitimate publication notification
        $this->actingAs($staff)
            ->putJson(route('projects.settings.notifications.update', $project), ['is_public' => true])
            ->assertOk();
        $this->assertSame(2, CustomerNotification::query()->forCustomer($customer)->count());
    }

    public function test_project_status_changes_completion_reopening_and_inaccessible_exclusions(): void
    {
        $staff = $this->createStaff();
        $customer = $this->createCustomer();

        // Accessible project status transitions
        $publicProject = $this->createProject($customer, ['name' => 'Status Project']);

        // 1. Open -> In Progress
        $this->projectServices->updateStatus($publicProject->fresh(), $this->inProgressStatus->id, null, 'Internal remark', $staff);
        $n1 = CustomerNotification::query()->forCustomer($customer)->latest('id')->firstOrFail();
        $this->assertSame(CustomerNotification::TYPE_PROJECT_STATUS_CHANGED, $n1->type);
        $this->assertSame('Project status updated', $n1->title);
        $this->assertStringNotContainsString('Internal remark', $n1->message);

        // 2. Unchanged status -> NO notification
        $this->projectServices->updateStatus($publicProject->fresh(), $this->inProgressStatus->id, null, null, $staff);
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());

        // 3. In Progress -> Completed
        $this->projectServices->updateStatus($publicProject->fresh(), $this->completedStatus->id, null, null, $staff);
        $n2 = CustomerNotification::query()->forCustomer($customer)->latest('id')->firstOrFail();
        $this->assertSame(CustomerNotification::TYPE_PROJECT_STATUS_CHANGED, $n2->type);
        $this->assertSame('Project completed', $n2->title);

        // 4. Completed -> Open (reopened)
        $this->projectServices->updateStatus($publicProject->fresh(), $this->openStatus->id, null, null, $staff);
        $n3 = CustomerNotification::query()->forCustomer($customer)->latest('id')->firstOrFail();
        $this->assertSame(CustomerNotification::TYPE_PROJECT_STATUS_CHANGED, $n3->type);
        $this->assertSame('Project reopened', $n3->title);

        // 5. Repeated legitimate transition: Open -> In Progress again
        $this->projectServices->updateStatus($publicProject->fresh(), $this->inProgressStatus->id, null, null, $staff);
        $this->assertSame(4, CustomerNotification::query()->forCustomer($customer)->count());

        // Private, inactive, and system projects status changes -> NO notification
        $privateProject = $this->createProject($customer, ['is_public' => false]);
        $inactiveProject = $this->createProject($customer, ['is_active' => false]);
        $systemProject = $this->createProject($customer, ['is_public' => true]);
        $systemProject->forceFill(['is_system' => true])->save();

        $this->projectServices->updateStatus($privateProject, $this->inProgressStatus->id, null, null, $staff);
        $this->projectServices->updateStatus($inactiveProject, $this->inProgressStatus->id, null, null, $staff);
        $this->projectServices->updateStatus($systemProject, $this->inProgressStatus->id, null, null, $staff);

        $this->assertSame(4, CustomerNotification::query()->forCustomer($customer)->count());
    }

    public function test_combined_updates_and_customer_ownership_transfer(): void
    {
        $staff = $this->createStaff();
        $customerA = $this->createCustomer();
        $customerB = $this->createCustomer();

        $project = $this->createProject($customerA, ['name' => 'Ownership Project', 'is_public' => true, 'is_active' => false]);

        // Combined: Inactive -> Active + Status Change via Data Sync ProjectUpdateService -> ONE project.published
        app(ProjectUpdateService::class)->update($project->project_code, [
            'is_active' => true,
            'status_code' => $this->inProgressStatus->code,
        ]);

        $notifsA = CustomerNotification::query()->forCustomer($customerA)->get();
        $this->assertCount(1, $notifsA);
        $this->assertSame(CustomerNotification::TYPE_PROJECT_PUBLISHED, $notifsA[0]->type);

        // Customer A also gets a status change notification
        $this->projectServices->updateStatus($project->fresh(), $this->completedStatus->id, null, null, $staff);
        $this->assertSame(2, CustomerNotification::query()->forCustomer($customerA)->count());

        // Transfer ownership from Customer A to Customer B + status change via updateFromImport -> ONE project.published for Customer B only
        $this->projectServices->updateFromImport($project->fresh(), [
            'customer_id' => $customerB->id,
            'status_id' => $this->openStatus->id,
        ], $staff);

        // Customer A receives NO new notification
        $this->assertSame(2, CustomerNotification::query()->forCustomer($customerA)->count());

        // Customer B receives ONE project.published
        $notifsB = CustomerNotification::query()->forCustomer($customerB)->get();
        $this->assertCount(1, $notifsB);
        $this->assertSame(CustomerNotification::TYPE_PROJECT_PUBLISHED, $notifsB[0]->type);

        // Customer A's unread count excludes the now-inaccessible project notifications; Customer B cannot see A's notifications
        $notifService = app(CustomerNotificationService::class);
        $this->assertSame(0, $notifService->getUnreadCount($customerA));
        $this->assertSame(1, $notifService->getUnreadCount($customerB));
        $this->assertNull($notifService->getNotification($customerB, $notifsA[0]->id));

        // Combined: Project becomes inactive while status changes -> NO notification
        app(ProjectUpdateService::class)->update($project->project_code, [
            'is_active' => false,
            'status_code' => $this->inProgressStatus->code,
        ]);
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customerB)->count());
    }

    public function test_inbound_data_sync_api_creation_update_failures_and_unchanged_payloads(): void
    {
        $apiKey = $this->createApiKey();
        $customer = $this->createCustomer();
        $project = $this->createProject($customer, ['name' => 'API Sync Project', 'is_public' => true, 'is_active' => false]);

        // 1. Activation update via PUT /api/integrations/projects/{project_code} -> project.published
        $this->withHeader('Authorization', 'Bearer ' . $apiKey)
            ->putJson("/api/integrations/projects/{$project->project_code}", [
                'is_active' => true,
            ])
            ->assertOk();

        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->where('type', CustomerNotification::TYPE_PROJECT_PUBLISHED)->count());

        // 2. Unchanged payload -> NO duplicate notification
        $this->withHeader('Authorization', 'Bearer ' . $apiKey)
            ->putJson("/api/integrations/projects/{$project->project_code}", [
                'is_active' => true,
            ])
            ->assertOk();

        $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());

        // 3. Status update via PUT /api/integrations/projects/{project_code} -> project.status_changed
        $this->withHeader('Authorization', 'Bearer ' . $apiKey)
            ->putJson("/api/integrations/projects/{$project->project_code}", [
                'status_code' => $this->inProgressStatus->code,
            ])
            ->assertOk();

        $this->assertSame(2, CustomerNotification::query()->forCustomer($customer)->count());

        // 4. Failed API request (404 project) -> NO notification
        $this->withHeader('Authorization', 'Bearer ' . $apiKey)
            ->putJson('/api/integrations/projects/PRJ-MISSING', [
                'status' => $this->completedStatus->name,
            ])
            ->assertNotFound();

        $this->assertSame(2, CustomerNotification::query()->forCustomer($customer)->count());

        // 5. Inbound API project creation via POST /api/data-sync/projects (defaults is_public=false -> NO notification)
        $this->withHeader('Authorization', 'Bearer ' . $apiKey)
            ->postJson('/api/data-sync/projects', [
                'customer' => [
                    'name' => 'API Created Customer',
                    'email' => 'apicust-' . uniqid() . '@example.com',
                    'industry' => $this->industry->name,
                    'country' => $this->country->name,
                    'contacts' => [
                        [
                            'name' => 'Primary Contact',
                            'email' => 'contact-' . uniqid() . '@example.com',
                            'is_primary' => true,
                        ],
                    ],
                ],
                'projects' => [
                    [
                        'name' => 'API Created Private Project',
                        'project_flow' => 'agile',
                        'priority' => 'medium',
                        'status' => $this->openStatus->name,
                        'stage' => $this->defaultStage->name,
                        'end_date' => now()->addDays(10)->toDateString(),
                    ],
                ],
            ])
            ->assertCreated();

        $this->assertSame(2, CustomerNotification::count());
    }

    public function test_transaction_rollback_failure_isolation_and_ineligible_customers(): void
    {
        $staff = $this->createStaff();
        $customer = $this->createCustomer();
        $project = $this->createProject($customer, ['name' => 'Transaction Project']);

        // 1. Rolled-back outer transaction must NOT dispatch DB::afterCommit notification
        try {
            DB::transaction(function () use ($project, $staff): void {
                $this->projectServices->updateStatus($project, $this->inProgressStatus->id, null, null, $staff);
                throw new \RuntimeException('Simulated rollback');
            });
        } catch (\RuntimeException) {
            // expected
        }
        $this->assertSame(0, CustomerNotification::query()->forCustomer($customer)->count());

        // 2. Notification service execution failure is isolated and logs safely without raw message
        Log::spy();
        $failingService = \Mockery::mock(CustomerNotificationService::class);
        $failingService->shouldReceive('isCustomerEligible')->andReturn(true);
        $failingService->shouldReceive('isReferenceAccessible')->andReturn(true);
        $failingService->shouldReceive('createForCustomer')
            ->once()
            ->andThrow(new \RuntimeException('Sensitive secret token'));
        $this->app->instance(CustomerNotificationService::class, $failingService);
        $this->app->forgetInstance(CustomerProjectNotificationService::class);

        $updated = $this->projectServices->updateStatus($project->fresh(), $this->inProgressStatus->id, null, null, $staff);
        $this->assertSame($this->inProgressStatus->id, $updated->status_id);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn (string $msg, array $ctx) => ($ctx['project_id'] ?? null) === $project->id
                && ($ctx['exception_class'] ?? null) === \RuntimeException::class
                && ! array_key_exists('exception', $ctx));

        // 3. Container resolution failure is isolated
        $this->app->bind(CustomerProjectNotificationService::class, function (): CustomerProjectNotificationService {
            throw new \RuntimeException('Container outage');
        });
        try {
            $updated2 = $this->projectServices->updateStatus($project->fresh(), $this->completedStatus->id, null, null, $staff);
            $this->assertSame($this->completedStatus->id, $updated2->status_id);
        } finally {
            $this->app->offsetUnset(CustomerProjectNotificationService::class);
            $this->app->offsetUnset(CustomerNotificationService::class);
        }

        // 4. Ineligible customers receive NO notifications
        foreach ([
            $this->createCustomer(['is_active' => false]),
            $this->createCustomer(['login_enabled' => false]),
            $this->createCustomer(['password' => null]),
        ] as $ineligible) {
            $p = $this->createProject($ineligible);
            $this->projectServices->updateStatus($p, $this->inProgressStatus->id, null, null, $staff);
            $this->assertSame(0, CustomerNotification::query()->forCustomer($ineligible)->count());
        }
    }

    public function test_end_to_end_project_notification_feed_listing_read_and_inaccessible_hiding(): void
    {
        $staff = $this->createStaff();
        $customerA = $this->createCustomer();
        $customerB = $this->createCustomer();

        $project = $this->createProject($customerA, ['name' => 'E2E Portal Project', 'is_public' => false]);

        $this->actingAs($staff)
            ->putJson(route('projects.settings.notifications.update', $project), ['is_public' => true])
            ->assertOk();

        $this->projectServices->updateStatus($project->fresh(), $this->inProgressStatus->id, null, null, $staff);

        $jarA = $this->signInCustomerWithJar($customerA);
        $jarB = $this->signInCustomerWithJar($customerB);

        $feedA = $this->sendJsonWithJar('GET', route('customer.notifications.feed', [], false), $jarA)
            ->assertOk()
            ->assertJsonPath('data.unread_count', 2);
        $this->assertSame("/c-portal/projects/{$project->id}", $feedA->json('data.items.0.action_url'));

        $this->sendWithJar('GET', route('customer.notifications.index', [], false), $jarA)
            ->assertOk()
            ->assertSee('E2E Portal Project');

        $notifId = $feedA->json('data.items.0.id');

        // Customer B cannot access
        $this->sendJsonWithJar('PATCH', route('customer.notifications.mark_read', $notifId, false), $jarB)
            ->assertNotFound();

        // Customer A marks read
        $this->sendJsonWithJar('PATCH', route('customer.notifications.mark_read', $notifId, false), $jarA)
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonPath('data.action_url', "/c-portal/projects/{$project->id}");

        // Becomes hidden when project becomes non-public
        $project->fresh()->update(['is_public' => false]);
        $this->sendJsonWithJar('GET', route('customer.notifications.feed', [], false), $jarA)
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0)
            ->assertJsonCount(0, 'data.items');
    }

    public function test_ownership_race_duplicate_retry_read_preservation_and_missing_activity_log_fallback(): void
    {
        $customerA = $this->createCustomer();
        $customerB = $this->createCustomer();
        $customerC = $this->createCustomer();

        $project = $this->createProject($customerA, ['name' => 'Race & Dedupe Project', 'is_public' => false]);
        $svc = app(CustomerProjectNotificationService::class);
        $notifSvc = app(CustomerNotificationService::class);

        // 1. Ownership race: project was transferred to B, then transferred to C before B's callback ran.
        $before = $this->projectServices->captureAccessibilityState($project);
        $project->update(['customer_id' => $customerC->id, 'is_public' => true]);
        $afterClaimedB = [
            'customer_id' => $customerB->id,
            'is_public' => true,
            'is_active' => true,
            'is_system' => false,
            'status_id' => $project->status_id,
        ];

        $this->assertFalse($svc->notifyForTransition($project->fresh(), $before, $afterClaimedB, 101));
        $this->assertSame(0, CustomerNotification::query()->forCustomer($customerB)->count());
        $this->assertSame(0, CustomerNotification::query()->forCustomer($customerC)->count());

        // 2. Missing activity log ID uses deterministic fallback dedupe key and preserves read_at on retry
        $afterC = $this->projectServices->captureAccessibilityState($project->fresh());
        $this->assertTrue($svc->notifyForTransition($project->fresh(), $before, $afterC, null));
        $first = CustomerNotification::query()->forCustomer($customerC)->latest('id')->first();
        $this->assertNotNull($first);
        $this->assertStringStartsWith("project:{$project->id}:published:state:", (string) $first->dedupe_key);

        $notifSvc->markAsRead($customerC, $first);
        $originalReadAt = $first->fresh()->read_at;
        $this->assertNotNull($originalReadAt);

        $this->assertTrue($svc->notifyForTransition($project->fresh(), $before, $afterC, null));
        $retry = CustomerNotification::query()->forCustomer($customerC)->latest('id')->first();
        $this->assertSame($first->id, $retry->id);
        $this->assertTrue($retry->fresh()->read_at->equalTo($originalReadAt));
        $this->assertSame(1, CustomerNotification::query()->forCustomer($customerC)->count());
    }

    public function test_project_notifications_are_queued_and_processed_via_database_queue_end_to_end(): void
    {
        config(['queue.default' => 'database']);

        try {
            $staff = $this->createStaff();
            $customer = $this->createCustomer();

            $project = $this->projectServices->create([
                'project_code' => Project::generateProjectCode(),
                'name' => 'Queued Portal Project',
                'customer_id' => $customer->id,
                'project_flow' => 'linear',
                'priority' => 'medium',
                'status_id' => $this->openStatus->id,
                'project_stage_id' => $this->defaultStage->id,
                'end_date' => now()->addDays(10)->toDateString(),
            ], $staff);

            $this->actingAs($staff)
                ->putJson(route('projects.settings.notifications.update', $project), ['is_public' => true])
                ->assertOk();

            // Pending jobs exist (1 database + 1 mail); no customer notification created synchronously
            $this->assertSame(2, DB::table('jobs')->where('queue', 'default')->count());
            $this->assertSame(0, CustomerNotification::query()->forCustomer($customer)->count());

            Artisan::call('queue:work', [
                '--stop-when-empty' => true,
            ]);

            $this->assertSame(0, DB::table('jobs')->count());
            $this->assertSame(0, DB::table('failed_jobs')->count());
            $this->assertSame(1, CustomerNotification::query()->forCustomer($customer)->count());

            $jar = $this->signInCustomerWithJar($customer);
            $this->sendJsonWithJar('GET', route('customer.notifications.feed', [], false), $jar)
                ->assertOk()
                ->assertJsonPath('data.unread_count', 1)
                ->assertJsonPath('data.items.0.action_url', "/c-portal/projects/{$project->id}");
        } finally {
            config(['queue.default' => 'sync']);
        }
    }
}
