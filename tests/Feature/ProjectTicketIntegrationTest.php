<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\TicketService;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProjectTicketIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    protected TicketCategory $defaultCategory;
    protected TicketCategory $otherCategory;
    protected TicketStatus $openStatus;
    protected TicketStatus $inProgressStatus;
    protected ProjectStatus $projectOpenStatus;
    protected ProjectStatus $projectArchivedStatus;
    protected Customer $customerA;
    protected Customer $customerB;
    protected Project $projectA;
    protected Project $projectB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        foreach ([
            'project.view',
            'project.view_all_projects',
            'ticket.view_all',
            'ticket.view',
            'ticket.create',
            'ticket.edit',
            'ticket.reply',
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketStatusSeeder::class);

        $this->defaultCategory = TicketCategory::query()->active()->default()->firstOrFail();
        $this->otherCategory = TicketCategory::query()->active()->whereKeyNot($this->defaultCategory->id)->firstOrFail();
        $this->openStatus = TicketStatus::query()->active()->default()->ofType(TicketStatus::TYPE_OPEN)->firstOrFail();
        $this->inProgressStatus = TicketStatus::query()->active()->ofType(TicketStatus::TYPE_IN_PROGRESS)->firstOrFail();

        $this->projectOpenStatus = ProjectStatus::firstOrCreate(
            ['name' => 'PT Test Open Status'],
            ['code' => '996001', 'color' => '#3B82F6', 'type' => ProjectStatus::TYPE_OPEN, 'sort_order' => 1, 'is_active' => true, 'is_completed' => false]
        );
        $this->projectArchivedStatus = ProjectStatus::firstOrCreate(
            ['name' => 'PT Test Archived Status'],
            ['code' => '996002', 'color' => '#64748B', 'type' => ProjectStatus::TYPE_ARCHIVED, 'sort_order' => 2, 'is_active' => true, 'is_completed' => false]
        );

        $this->customerA = Customer::create([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'PT Customer Alpha',
            'email' => 'ptalpha@example.com',
            'is_active' => true,
            'login_enabled' => true,
        ]);

        $this->customerB = Customer::create([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'PT Customer Beta',
            'email' => 'ptbeta@example.com',
            'is_active' => true,
            'login_enabled' => true,
        ]);

        $this->projectA = Project::create([
            'name' => 'PT Alpha Project',
            'project_code' => 'PRJ-PT-A',
            'customer_id' => $this->customerA->id,
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
            'is_system' => false,
        ]);

        $this->projectB = Project::create([
            'name' => 'PT Beta Project',
            'project_code' => 'PRJ-PT-B',
            'customer_id' => $this->customerB->id,
            'status_id' => $this->projectOpenStatus->id,
            'is_active' => true,
            'is_system' => false,
        ]);
    }

    protected function makeEmployee(array $permissions = [], bool $superAdmin = false): User
    {
        $user = User::factory()->create([
            'is_active' => true,
            'delete_status' => 0,
            'is_super_admin' => $superAdmin,
        ]);

        if (! empty($permissions)) {
            $user->givePermissionTo($permissions);
        }

        return $user;
    }

    protected function assignToProject(Project $project, User $user): void
    {
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'role' => 'developer',
            'is_active' => true,
        ]);
    }

    protected function createTicketForProject(Project $project, User $creator, array $overrides = []): Ticket
    {
        /** @var TicketService $service */
        $service = app(TicketService::class);

        $ticket = $service->create($creator, array_merge([
            'project_id' => $project->id,
            'category_id' => $this->defaultCategory->id,
            'subject' => 'Ticket for ' . $project->project_code,
            'description' => '<p>Issue description</p>',
            'priority' => Ticket::PRIORITY_MEDIUM,
        ], $overrides));

        if (! empty($overrides['status_id'])) {
            $ticket->forceFill(['status_id' => $overrides['status_id']])->save();
        }

        return $ticket->fresh();
    }

    public function test_initial_project_detail_page_renders_tickets_tab_for_authorized_user_without_loading_ticket_data(): void
    {
        $user = $this->makeEmployee(['project.view', 'ticket.view']);
        $this->assignToProject($this->projectA, $user);

        $ticketA = $this->createTicketForProject($this->projectA, $user, [
            'subject' => 'Lazy Loaded Ticket Alpha Only',
        ]);

        $response = $this->actingAs($user)->get(route('projects.edit', $this->projectA));

        $response->assertOk();
        $response->assertSee('data-project-tab-trigger="tickets"', false);
        $response->assertSee('data-project-tab-panel="tickets"', false);
        $response->assertDontSee($ticketA->subject);
        $response->assertDontSee($ticketA->ticket_number);
    }

    public function test_user_without_ticket_view_cannot_see_tickets_tab_or_access_endpoints(): void
    {
        $user = $this->makeEmployee(['project.view']);
        $this->assignToProject($this->projectA, $user);

        $detailResponse = $this->actingAs($user)->get(route('projects.edit', $this->projectA));
        $detailResponse->assertOk();
        $detailResponse->assertDontSee('data-project-tab-trigger="tickets"', false);
        $detailResponse->assertDontSee('data-project-tab-panel="tickets"', false);

        $this->actingAs($user)
            ->getJson(route('projects.tabs.show', ['project' => $this->projectA, 'tab' => 'tickets']))
            ->assertForbidden();

        $this->actingAs($user)
            ->getJson(route('projects.tickets.index', $this->projectA))
            ->assertForbidden();
    }

    public function test_employee_without_project_access_cannot_retrieve_project_tickets(): void
    {
        $user = $this->makeEmployee(['project.view', 'ticket.view']);
        // Not assigned to projectA

        $this->actingAs($user)
            ->getJson(route('projects.tabs.show', ['project' => $this->projectA, 'tab' => 'tickets']))
            ->assertForbidden();

        $this->actingAs($user)
            ->getJson(route('projects.tickets.index', $this->projectA))
            ->assertForbidden();
    }

    public function test_tickets_tab_and_index_only_return_selected_project_tickets_and_summary(): void
    {
        $admin = $this->makeEmployee([], true);
        $user = $this->makeEmployee(['project.view', 'ticket.view', 'ticket.create', 'ticket.edit']);
        $this->assignToProject($this->projectA, $user);
        $this->assignToProject($this->projectB, $user);

        $ticketA1 = $this->createTicketForProject($this->projectA, $admin, [
            'subject' => 'Alpha Open Issue',
        ]);
        $ticketA2 = $this->createTicketForProject($this->projectA, $admin, [
            'subject' => 'Alpha Progress Issue',
            'status_id' => $this->inProgressStatus->id,
        ]);
        $ticketB = $this->createTicketForProject($this->projectB, $admin, [
            'subject' => 'Beta Hidden Issue',
        ]);

        $tabResponse = $this->actingAs($user)
            ->getJson(route('projects.tabs.show', ['project' => $this->projectA, 'tab' => 'tickets']));

        $tabResponse->assertOk()->assertJsonPath('status', true);
        $tabHtml = $tabResponse->json('html');
        $this->assertStringContainsString($ticketA1->subject, $tabHtml);
        $this->assertStringContainsString($ticketA2->subject, $tabHtml);
        $this->assertStringContainsString(route('tickets.show', $ticketA1->id), $tabHtml);
        $this->assertStringNotContainsString($ticketB->subject, $tabHtml);
        $this->assertStringNotContainsString($ticketB->ticket_number, $tabHtml);

        // Manipulated project_id / customer_id filter must not expose projectB tickets
        $indexResponse = $this->actingAs($user)
            ->getJson(route('projects.tickets.index', [
                'project' => $this->projectA,
                'project_id' => $this->projectB->id,
                'customer_id' => $this->customerB->id,
            ]));

        $indexResponse->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.summary.total', 2)
            ->assertJsonPath('data.summary.' . TicketStatus::TYPE_OPEN, 1)
            ->assertJsonPath('data.summary.' . TicketStatus::TYPE_IN_PROGRESS, 1);

        $listHtml = $indexResponse->json('data.list_html');
        $this->assertStringContainsString($ticketA1->subject, $listHtml);
        $this->assertStringNotContainsString($ticketB->subject, $listHtml);
    }

    public function test_search_filter_sort_and_pagination_preserve_fixed_project_scope(): void
    {
        $admin = $this->makeEmployee([], true);
        $user = $this->makeEmployee(['project.view', 'ticket.view']);
        $this->assignToProject($this->projectA, $user);

        $t1 = $this->createTicketForProject($this->projectA, $admin, [
            'subject' => 'Searchable Alpha Urgent',
            'priority' => Ticket::PRIORITY_URGENT,
            'category_id' => $this->otherCategory->id,
        ]);
        $t2 = $this->createTicketForProject($this->projectA, $admin, [
            'subject' => 'Other Alpha Low',
            'priority' => Ticket::PRIORITY_LOW,
            'category_id' => $this->defaultCategory->id,
        ]);
        $tB = $this->createTicketForProject($this->projectB, $admin, [
            'subject' => 'Searchable Beta Urgent',
            'priority' => Ticket::PRIORITY_URGENT,
        ]);

        $response = $this->actingAs($user)->getJson(route('projects.tickets.index', [
            'project' => $this->projectA,
            'search' => 'Searchable',
            'priority' => Ticket::PRIORITY_URGENT,
            'category_id' => $this->otherCategory->id,
            'sort_by' => 'subject',
            'sort_dir' => 'asc',
            'per_page' => 10,
            'page' => 1,
        ]));

        $response->assertOk()->assertJsonPath('status', true);
        $listHtml = $response->json('data.list_html');
        $this->assertStringContainsString($t1->subject, $listHtml);
        $this->assertStringNotContainsString($t2->subject, $listHtml);
        $this->assertStringNotContainsString($tB->subject, $listHtml);
    }

    public function test_create_ticket_in_project_context_enforces_project_and_rejects_manipulated_project(): void
    {
        $user = $this->makeEmployee(['project.view', 'ticket.view', 'ticket.create']);
        $this->assignToProject($this->projectA, $user);
        $this->assignToProject($this->projectB, $user);

        // Manipulated project_id in payload must be rejected
        $rejected = $this->actingAs($user)->postJson(route('projects.tickets.store', $this->projectA), [
            'project_id' => $this->projectB->id,
            'category_id' => $this->defaultCategory->id,
            'subject' => 'Tampered Project Ticket',
            'description' => '<p>Should fail</p>',
            'priority' => Ticket::PRIORITY_HIGH,
        ]);

        $rejected->assertStatus(422)->assertJsonValidationErrors(['project_id']);

        // Valid creation within projectA
        $created = $this->actingAs($user)->postJson(route('projects.tickets.store', $this->projectA), [
            'project_id' => $this->projectA->id,
            'category_id' => $this->defaultCategory->id,
            'subject' => 'Valid Project A Ticket',
            'description' => '<p>Created from project tab</p>',
            'priority' => Ticket::PRIORITY_HIGH,
        ]);

        $created->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.project_id', $this->projectA->id)
            ->assertJsonPath('data.customer_id', $this->customerA->id);

        $this->assertDatabaseHas('tickets', [
            'subject' => 'Valid Project A Ticket',
            'project_id' => $this->projectA->id,
            'customer_id' => $this->customerA->id,
        ]);
    }

    public function test_create_ticket_button_hidden_for_ineligible_project_status(): void
    {
        $user = $this->makeEmployee(['project.view', 'ticket.view', 'ticket.create']);
        $archivedProject = Project::create([
            'name' => 'PT Archived Project',
            'project_code' => 'PRJ-PT-ARCH',
            'customer_id' => $this->customerA->id,
            'status_id' => $this->projectArchivedStatus->id,
            'is_active' => true,
            'is_system' => false,
        ]);
        $this->assignToProject($archivedProject, $user);

        $response = $this->actingAs($user)
            ->getJson(route('projects.tabs.show', ['project' => $archivedProject, 'tab' => 'tickets']));

        $response->assertOk();
        $this->assertStringNotContainsString('data-ticket-create-trigger', $response->json('html'));
    }

    public function test_edit_ticket_metadata_from_project_context_preserves_protected_fields(): void
    {
        $user = $this->makeEmployee(['project.view', 'ticket.view', 'ticket.edit']);
        $this->assignToProject($this->projectA, $user);

        $ticket = $this->createTicketForProject($this->projectA, $user, [
            'subject' => 'Original Subject',
            'priority' => Ticket::PRIORITY_LOW,
        ]);

        $updateResponse = $this->actingAs($user)->putJson(route('tickets.update', $ticket->id), [
            'subject' => 'Updated Subject From Project Tab',
            'category_id' => $this->otherCategory->id,
            'priority' => Ticket::PRIORITY_URGENT,
            'project_id' => $this->projectB->id,
            'customer_id' => $this->customerB->id,
        ]);

        $updateResponse->assertOk()->assertJsonPath('status', true);

        $ticket->refresh();
        $this->assertSame('Updated Subject From Project Tab', $ticket->subject);
        $this->assertSame($this->otherCategory->id, $ticket->category_id);
        $this->assertSame(Ticket::PRIORITY_URGENT, $ticket->priority);
        $this->assertSame($this->projectA->id, $ticket->project_id);
        $this->assertSame($this->customerA->id, $ticket->customer_id);
    }
}
