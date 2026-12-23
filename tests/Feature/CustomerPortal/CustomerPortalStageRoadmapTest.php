<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStatus;
use App\Models\StageTemplate;
use App\Models\User;
use App\Services\ProjectServices;
use App\Services\ProjectStageRoadmapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerPortalStageRoadmapTest extends TestCase
{
    use RefreshDatabase;

    private string $guard;

    protected function setUp(): void
    {
        $compiledViewsPath = sys_get_temp_dir() . '/pm_test_views';
        if (! is_dir($compiledViewsPath)) {
            mkdir($compiledViewsPath, 0777, true);
        }
        putenv("VIEW_COMPILED_PATH={$compiledViewsPath}");
        $_ENV['VIEW_COMPILED_PATH'] = $compiledViewsPath;
        $_SERVER['VIEW_COMPILED_PATH'] = $compiledViewsPath;

        parent::setUp();

        $this->guard = (string) config('customer_portal.authentication.guard', 'customer');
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

    private function sendWithJar(string $method, string $uri, array &$jar, array $data = [], array $headers = [])
    {
        $cookiesToSend = [];
        foreach ($jar as $name => $cookie) {
            if (str_starts_with($uri, $cookie['path'])) {
                $cookiesToSend[$name] = $cookie['value'];
            }
        }

        $response = $this->call($method, $uri, $data, $cookiesToSend, [], $headers);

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

    private function seedCustomerPortalScenario(): array
    {
        $inProgressStatus = ProjectStatus::create([
            'name' => 'In Progress',
            'code' => ProjectStatus::generateUniqueCode(),
            'color' => '#3B82F6',
            'type' => ProjectStatus::TYPE_IN_PROGRESS,
            'sort_order' => 1,
            'is_default' => true,
            'is_completed' => false,
            'is_active' => true,
        ]);

        $completedStatus = ProjectStatus::create([
            'name' => 'Completed',
            'code' => ProjectStatus::generateUniqueCode(),
            'color' => '#22C55E',
            'type' => ProjectStatus::TYPE_COMPLETED,
            'sort_order' => 2,
            'is_default' => false,
            'is_completed' => true,
            'is_active' => true,
        ]);

        $customerA = Customer::factory()->create([
            'username' => 'cp_alpha',
            'name' => 'Customer Alpha',
            'email' => 'alpha@example.com',
            'password' => \Illuminate\Support\Facades\Hash::make('SecretPass123!'),
            'is_active' => true,
            'login_enabled' => true,
            'password_set_at' => now(),
        ]);

        $customerB = Customer::factory()->create([
            'username' => 'cp_beta',
            'name' => 'Customer Beta',
            'email' => 'beta@example.com',
            'password' => \Illuminate\Support\Facades\Hash::make('SecretPass123!'),
            'is_active' => true,
            'login_enabled' => true,
            'password_set_at' => now(),
        ]);

        $employee = User::factory()->create(['name' => 'Internal Employee Secret']);

        $s1 = ProjectStage::create(['name' => 'Planning', 'code' => ProjectStage::generateUniqueCode(), 'color' => '#111111', 'sort_order' => 1, 'is_active' => true]);
        $s2 = ProjectStage::create(['name' => 'Design', 'code' => ProjectStage::generateUniqueCode(), 'color' => '#222222', 'sort_order' => 2, 'is_active' => true]);
        $s3 = ProjectStage::create(['name' => 'Development', 'code' => ProjectStage::generateUniqueCode(), 'color' => '#333333', 'sort_order' => 3, 'is_active' => true]);
        $s4 = ProjectStage::create(['name' => 'Handover', 'code' => ProjectStage::generateUniqueCode(), 'color' => '#444444', 'sort_order' => 4, 'is_active' => true]);

        $template = StageTemplate::create([
            'name' => 'Portal Delivery',
            'is_default' => true,
            'is_active' => true,
        ]);
        $template->items()->create(['project_stage_id' => $s1->id, 'sort_order' => 1]);
        $template->items()->create(['project_stage_id' => $s2->id, 'sort_order' => 2]);
        $template->items()->create(['project_stage_id' => $s3->id, 'sort_order' => 3]);
        $template->items()->create(['project_stage_id' => $s4->id, 'sort_order' => 4]);

        $project = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Alpha Portal Project',
            'customer_id' => $customerA->id,
            'project_flow' => 'agile',
            'priority' => 'medium',
            'status_id' => $inProgressStatus->id,
            'project_stage_id' => null,
            'is_public' => true,
            'is_active' => true,
            'is_system' => false,
        ]);

        app(ProjectStageRoadmapService::class)->allocateTemplate($project, $template->id);

        return compact('customerA', 'customerB', 'employee', 'project', 'inProgressStatus', 'completedStatus', 's1', 's2', 's3', 's4');
    }

    public function test_customer_access_restrictions_and_read_only_not_started_roadmap(): void
    {
        $d = $this->seedCustomerPortalScenario();
        $project = $d['project'];

        $jarB = $this->signInCustomerWithJar($d['customerB']);
        $jarA = $this->signInCustomerWithJar($d['customerA']);

        // Customer B cannot access Customer A's project
        $this->sendWithJar('GET', route('customer.projects.show', $project->id, false), $jarB)
            ->assertNotFound();

        $this->sendWithJar('GET', route('customer.projects.tabs.show', ['project' => $project->id, 'tab' => 'overview'], false), $jarB, [], ['HTTP_ACCEPT' => 'application/json'])
            ->assertNotFound();

        // Customer A sees read-only Not Started roadmap on overview
        $response = $this->sendWithJar('GET', route('customer.projects.show', $project->id, false), $jarA);

        $response->assertOk();
        $response->assertSee('Project Roadmap');
        $response->assertSee('Portal Delivery');
        $response->assertSee('0/4 Completed');
        $response->assertSee('data-stage-status="upcoming"', false);
        $response->assertDontSee('data-project-change-option', false);
        $response->assertDontSee('Save Changes');
    }

    public function test_customer_portal_displays_all_statuses_sanitizes_internal_data_and_reflects_completion(): void
    {
        $d = $this->seedCustomerPortalScenario();
        $project = $d['project'];
        $projectServices = app(ProjectServices::class);

        $jarA = $this->signInCustomerWithJar($d['customerA']);

        // Move Planning (1) -> skip Design (2) -> Development (3) with internal remark
        $project = $projectServices->updateStage($project, $d['s1']->id, '2026-12-01', null, $d['employee']);
        $project = $projectServices->updateStage($project, $d['s3']->id, '2026-12-03', 'Internal confidential remark', $d['employee']);

        $tabResponse = $this->sendWithJar('GET', route('customer.projects.tabs.show', ['project' => $project->id, 'tab' => 'overview'], false), $jarA, [], ['HTTP_ACCEPT' => 'application/json']);

        $tabResponse->assertOk();
        $html = $tabResponse->json('html');
        $this->assertStringContainsString('data-stage-status="completed"', $html);
        $this->assertStringContainsString('data-stage-status="skipped"', $html);
        $this->assertStringContainsString('data-stage-status="current"', $html);
        $this->assertStringContainsString('data-stage-status="upcoming"', $html);
        $this->assertStringContainsString('1/3 Completed', $html);
        $this->assertStringContainsString('1 Skipped', $html);

        // Ensure internal remarks, employee names, and change buttons are never exposed
        $this->assertStringNotContainsString('Internal confidential remark', $html);
        $this->assertStringNotContainsString('Internal Employee Secret', $html);
        $this->assertStringNotContainsString('data-project-change-option', $html);

        // Move to final stage and complete project -> 100% completed
        $project = $projectServices->updateStage($project, $d['s4']->id, '2026-12-05', null, $d['employee']);
        $project->update(['status_id' => $d['completedStatus']->id]);

        $completedHtml = $this->sendWithJar('GET', route('customer.projects.tabs.show', ['project' => $project->id, 'tab' => 'overview'], false), $jarA, [], ['HTTP_ACCEPT' => 'application/json'])
            ->assertOk()
            ->json('html');

        $this->assertStringContainsString('100%', $completedHtml);
        $this->assertStringNotContainsString('data-stage-status="current"', $completedHtml);

        // Backward movement marks later stages as upcoming
        $project->update(['status_id' => $d['inProgressStatus']->id]);
        $project = $projectServices->updateStage($project, $d['s2']->id, '2026-12-06', 'Revisit design', $d['employee']);

        $backwardHtml = $this->sendWithJar('GET', route('customer.projects.tabs.show', ['project' => $project->id, 'tab' => 'overview'], false), $jarA, [], ['HTTP_ACCEPT' => 'application/json'])
            ->assertOk()
            ->json('html');

        $this->assertStringContainsString('data-stage-status="current"', $backwardHtml);
        $this->assertStringContainsString('data-stage-status="upcoming"', $backwardHtml);
    }

    public function test_customer_portal_hides_roadmap_for_projects_without_allocated_roadmap(): void
    {
        $d = $this->seedCustomerPortalScenario();

        $legacyProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Legacy Customer Project',
            'customer_id' => $d['customerA']->id,
            'project_flow' => 'linear',
            'priority' => 'medium',
            'status_id' => $d['inProgressStatus']->id,
            'project_stage_id' => $d['s1']->id,
            'is_public' => true,
            'is_active' => true,
            'is_system' => false,
        ]);

        $jarA = $this->signInCustomerWithJar($d['customerA']);
        $response = $this->sendWithJar('GET', route('customer.projects.tabs.show', ['project' => $legacyProject->id, 'tab' => 'overview'], false), $jarA, [], ['HTTP_ACCEPT' => 'application/json']);

        $response->assertOk();
        $this->assertStringNotContainsString('data-cp-overview-roadmap', $response->json('html'));
    }
}
