<?php

namespace Tests\Feature\CustomerPortal;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\CustomerPortal\Auth\CustomerAuthService;
use App\Services\CustomerPortal\CustomerNotificationService;
use Database\Seeders\TicketCategorySeeder;
use Database\Seeders\TicketStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CustomerNotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    private CustomerNotificationService $notificationService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->notificationService = app(CustomerNotificationService::class);
    }

    private function createEligibleCustomer(array $overrides = []): Customer
    {
        return Customer::create(array_merge([
            'customer_code' => Customer::generateCustomerCode(),
            'name' => 'Portal Customer',
            'email' => 'cp-' . uniqid() . '@example.com',
            'username' => 'cp_' . uniqid(),
            'password' => Hash::make('SecretPass123!'),
            'password_set_at' => now(),
            'is_active' => true,
            'login_enabled' => true,
        ], $overrides));
    }

    private function createPublicProject(Customer $customer, array $overrides = []): Project
    {
        return Project::factory()->create(array_merge([
            'customer_id' => $customer->id,
            'is_public' => true,
            'is_active' => true,
            'is_system' => false,
        ], $overrides));
    }

    private function createTicket(Customer $customer, Project $project): Ticket
    {
        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketStatusSeeder::class);
        $staff = User::factory()->create();

        return Ticket::forceCreate([
            'ticket_number' => 'TKT-' . random_int(10000, 99999),
            'project_id' => $project->id,
            'customer_id' => $customer->id,
            'category_id' => TicketCategory::query()->firstOrFail()->id,
            'status_id' => TicketStatus::query()->firstOrFail()->id,
            'priority' => Ticket::PRIORITY_MEDIUM,
            'subject' => 'Portal Ticket',
            'description' => 'Portal Ticket Description',
            'created_by_type' => User::class,
            'created_by_id' => $staff->id,
        ]);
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

    public function test_unauthenticated_disabled_soft_deleted_revoked_and_employee_users_cannot_access_notifications(): void
    {
        $customer = $this->createEligibleCustomer();
        $notification = $this->notificationService->createForCustomer(
            $customer,
            CustomerNotification::TYPE_TICKET_CREATED,
            'Ticket Created',
            'A ticket was created.'
        );

        // 1. Unauthenticated
        $this->get(route('customer.notifications.index'))->assertRedirect(route('customer.login'));
        $this->getJson(route('customer.notifications.feed'))->assertUnauthorized();
        $this->patchJson(route('customer.notifications.mark_read', $notification))->assertUnauthorized();
        $this->postJson(route('customer.notifications.mark_all_read'))->assertUnauthorized();

        // 2. Disabled customer
        $jarDisabled = $this->signInCustomerWithJar($customer);
        Customer::query()->whereKey($customer->id)->update(['login_enabled' => false]);
        $this->sendJsonWithJar('GET', route('customer.notifications.feed', [], false), $jarDisabled)
            ->assertForbidden();

        // 3. Soft-deleted customer
        $customer2 = $this->createEligibleCustomer();
        $jarDeleted = $this->signInCustomerWithJar($customer2);
        $customer2->delete();
        $this->sendWithJar('GET', route('customer.notifications.index', [], false), $jarDeleted)
            ->assertRedirect(route('customer.login'));

        // 4. Revoked session
        $customer3 = $this->createEligibleCustomer();
        $jarRevoked = $this->signInCustomerWithJar($customer3);
        app(CustomerAuthService::class)->revokeCustomerSessions($customer3->id);
        $this->sendJsonWithJar('GET', route('customer.notifications.feed', [], false), $jarRevoked)
            ->assertForbidden();

        // 5. Internal PMS employee cannot access Customer Portal notifications
        $employee = User::factory()->create(['is_active' => true]);
        $this->actingAs($employee, 'web')
            ->get(route('customer.notifications.index'))
            ->assertRedirect(route('customer.login'));
    }

    public function test_feed_returns_customer_safe_items_respects_limit_and_excludes_inaccessible_references(): void
    {
        config(['customer_portal.notifications.dropdown_limit' => 3]);

        $customerA = $this->createEligibleCustomer();
        $customerB = $this->createEligibleCustomer();

        $publicProjectA = $this->createPublicProject($customerA);
        $privateProjectA = $this->createPublicProject($customerA, ['is_public' => false]);
        $ticketA = $this->createTicket($customerA, $publicProjectA);

        // Create 5 accessible notifications for customerA (4 unread, 1 read)
        for ($i = 1; $i <= 5; $i++) {
            $notif = $this->notificationService->createForCustomer(
                $customerA,
                CustomerNotification::TYPE_TICKET_REPLY,
                "Notification {$i}",
                "Message {$i}",
                $ticketA,
                ['internal_secret' => 'should_not_leak'],
                route('customer.tickets.show', $ticketA, false),
                "ticket:{$ticketA->id}:reply:{$i}"
            );
            CustomerNotification::query()->whereKey($notif->id)->update([
                'created_at' => now()->subMinutes(10 - $i),
            ]);
            if ($i === 5) {
                $this->notificationService->markAsRead($customerA, $notif);
            }
        }

        // Create a notification whose project later becomes non-public
        $toggledProject = $this->createPublicProject($customerA);
        $this->notificationService->createForCustomer(
            $customerA,
            CustomerNotification::TYPE_PROJECT_PUBLISHED,
            'Hidden Later',
            'Should disappear when non-public',
            $toggledProject
        );
        $toggledProject->update(['is_public' => false]);

        // Create an inaccessible notification for customerB
        $this->notificationService->createForCustomer(
            $customerB,
            CustomerNotification::TYPE_TICKET_CREATED,
            'Customer B Only',
            'Private to B'
        );

        // Also test empty feed for a third customer
        $customerC = $this->createEligibleCustomer();
        $jarC = $this->signInCustomerWithJar($customerC);
        $this->sendJsonWithJar('GET', route('customer.notifications.feed', [], false), $jarC)
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'unread_count' => 0,
                    'items' => [],
                ],
            ]);

        $jarA = $this->signInCustomerWithJar($customerA);
        $res = $this->sendJsonWithJar('GET', route('customer.notifications.feed', [], false), $jarA)
            ->assertOk();

        // 4 unread out of 5 total accessible (not limited to dropdown_limit of 3)
        $res->assertJsonPath('success', true);
        $res->assertJsonPath('data.unread_count', 4);
        $items = $res->json('data.items');
        $this->assertCount(3, $items);

        // Latest item is Notification 5 (read), followed by 4 and 3 (unread)
        $this->assertSame('Notification 5', $items[0]['title']);
        $this->assertTrue($items[0]['is_read']);
        $this->assertSame('Notification 4', $items[1]['title']);
        $this->assertFalse($items[1]['is_read']);

        // Ensure sensitive fields are excluded
        $this->assertArrayNotHasKey('dedupe_key', $items[0]);
        $this->assertArrayNotHasKey('data', $items[0]);
        $this->assertArrayNotHasKey('reference', $items[0]);
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
    }

    public function test_listing_page_filters_pagination_escaping_and_header_badges(): void
    {
        config(['customer_portal.notifications.pagination_limit' => 2]);

        $customerA = $this->createEligibleCustomer();
        $customerB = $this->createEligibleCustomer();

        for ($i = 1; $i <= 3; $i++) {
            $n = $this->notificationService->createForCustomer(
                $customerA,
                CustomerNotification::TYPE_TICKET_CREATED,
                "Title <script>alert({$i})</script>",
                "Body <b>{$i}</b>"
            );
            if ($i === 1) {
                $this->notificationService->markAsRead($customerA, $n);
            }
        }

        $this->notificationService->createForCustomer(
            $customerB,
            CustomerNotification::TYPE_TICKET_CREATED,
            'Other Customer Item',
            'Should never appear'
        );

        $jarA = $this->signInCustomerWithJar($customerA);

        // All filter page 1 (2 items)
        $allPage1 = $this->sendWithJar('GET', route('customer.notifications.index', [], false), $jarA)
            ->assertOk();
        $allPage1->assertSee('Title &lt;script&gt;alert(3)&lt;/script&gt;', false);
        $allPage1->assertDontSee('<script>alert(3)</script>', false);
        $allPage1->assertDontSee('Other Customer Item');

        // Unread filter (scope assertion to listing page container, since header dropdown shows latest read+unread)
        $unreadPage = $this->sendWithJar('GET', route('customer.notifications.index', ['filter' => 'unread'], false), $jarA)
            ->assertOk();
        $unreadListHtml = strstr($unreadPage->getContent(), 'data-cp-notifications-page-items') ?: '';
        $this->assertStringContainsString('alert(2)', $unreadListHtml);
        $this->assertStringNotContainsString('alert(1)', $unreadListHtml);

        // Read filter
        $readPage = $this->sendWithJar('GET', route('customer.notifications.index', ['filter' => 'read'], false), $jarA)
            ->assertOk();
        $readListHtml = strstr($readPage->getContent(), 'data-cp-notifications-page-items') ?: '';
        $this->assertStringContainsString('alert(1)', $readListHtml);
        $this->assertStringNotContainsString('alert(2)', $readListHtml);

        // Invalid filter falls back safely to 'all'
        $this->sendWithJar('GET', route('customer.notifications.index', ['filter' => 'invalid_filter'], false), $jarA)
            ->assertOk()
            ->assertSee('data-active-filter="all"', false);

        // Pagination preserves filter
        $unreadPage->assertSee('data-cp-notifications-list-page', false);

        // No duplicate HTML IDs on header notification controls (desktop + mobile = 2 triggers, 2 badges)
        $html = $allPage1->getContent();
        $this->assertSame(0, substr_count($html, 'id="notification-btn"'));
        $this->assertSame(2, preg_match_all('/<span[^>]*data-cp-notification-badge/', $html));
    }

    public function test_mark_as_read_mark_all_as_read_csrf_and_isolation(): void
    {
        $this->travelTo(now()->startOfSecond());

        $customerA = $this->createEligibleCustomer();
        $customerB = $this->createEligibleCustomer();

        $projectA = $this->createPublicProject($customerA);
        $ticketA = $this->createTicket($customerA, $projectA);

        $n1 = $this->notificationService->createForCustomer(
            $customerA,
            CustomerNotification::TYPE_TICKET_CREATED,
            'N1',
            'M1',
            $ticketA,
            null,
            route('customer.tickets.show', $ticketA, false)
        );
        $n2 = $this->notificationService->createForCustomer(
            $customerA,
            CustomerNotification::TYPE_TICKET_REPLY,
            'N2',
            'M2',
            $ticketA
        );
        $nB = $this->notificationService->createForCustomer(
            $customerB,
            CustomerNotification::TYPE_TICKET_CREATED,
            'NB',
            'MB'
        );

        $jarA = $this->signInCustomerWithJar($customerA);

        // CSRF middleware is enforced on state-changing notification routes via customer.web group
        $markReadRoute = app('router')->getRoutes()->getByName('customer.notifications.mark_read');
        $markAllRoute = app('router')->getRoutes()->getByName('customer.notifications.mark_all_read');
        $customerWebGroup = app('router')->getMiddlewareGroups()['customer.web'] ?? [];
        $this->assertContains(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, $customerWebGroup);
        $this->assertContains('customer.web', $markReadRoute->gatherMiddleware());
        $this->assertContains('customer.web', $markAllRoute->gatherMiddleware());

        // GET to index/feed does not modify read state
        $this->sendJsonWithJar('GET', route('customer.notifications.feed', [], false), $jarA)
            ->assertJsonPath('data.unread_count', 2);

        // Mark n1 as read
        $markRes = $this->sendJsonWithJar(
            'PATCH',
            route('customer.notifications.mark_read', $n1, false),
            $jarA
        )->assertOk();

        $markRes->assertJson([
            'success' => true,
            'data' => [
                'id' => $n1->id,
                'is_read' => true,
                'unread_count' => 1,
                'action_url' => "/c-portal/tickets/{$ticketA->id}",
            ],
        ]);
        $firstReadAt = $n1->fresh()->read_at;
        $this->assertNotNull($firstReadAt);

        // Repeated mark-as-read preserves original read_at timestamp
        $this->travel(5)->minutes();
        $this->sendJsonWithJar(
            'PATCH',
            route('customer.notifications.mark_read', $n1, false),
            $jarA
        )->assertOk();
        $this->assertTrue($n1->fresh()->read_at->equalTo($firstReadAt));

        // Cross-customer mark-as-read returns 404
        $this->sendJsonWithJar(
            'PATCH',
            route('customer.notifications.mark_read', $nB, false),
            $jarA
        )->assertNotFound();

        // Inaccessible reference returns 404
        $privateProject = $this->createPublicProject($customerA);
        $nPrivate = $this->notificationService->createForCustomer(
            $customerA,
            CustomerNotification::TYPE_PROJECT_PUBLISHED,
            'Soon Hidden',
            'Hidden',
            $privateProject
        );
        $privateProject->update(['is_public' => false]);

        $this->sendJsonWithJar(
            'PATCH',
            route('customer.notifications.mark_read', $nPrivate, false),
            $jarA
        )->assertNotFound();

        // Mark all as read affects only customerA's remaining accessible unread notification (n2)
        $markAllRes = $this->sendJsonWithJar(
            'POST',
            route('customer.notifications.mark_all_read', [], false),
            $jarA
        )->assertOk();

        $markAllRes->assertJson([
            'success' => true,
            'data' => [
                'affected_count' => 1,
                'unread_count' => 0,
            ],
        ]);

        $this->assertTrue($n1->fresh()->read_at->equalTo($firstReadAt));
        $this->assertNotNull($n2->fresh()->read_at);
        $this->assertNull($nB->fresh()->read_at);
    }

    public function test_tampered_stored_action_urls_are_nulled_in_responses(): void
    {
        $customer = $this->createEligibleCustomer();
        $tamperedExternal = CustomerNotification::create([
            'customer_id' => $customer->id,
            'type' => CustomerNotification::TYPE_TICKET_CREATED,
            'title' => 'Tampered External',
            'message' => 'External URL should be stripped.',
            'action_url' => 'https://evil.example.com/phish',
        ]);
        $tamperedPms = CustomerNotification::create([
            'customer_id' => $customer->id,
            'type' => CustomerNotification::TYPE_TICKET_CREATED,
            'title' => 'Tampered PMS',
            'message' => 'Internal PMS URL should be stripped.',
            'action_url' => '/dashboard',
        ]);

        $jar = $this->signInCustomerWithJar($customer);

        $feed = $this->sendJsonWithJar('GET', route('customer.notifications.feed', [], false), $jar)
            ->assertOk();

        foreach ($feed->json('data.items') as $item) {
            $this->assertNull($item['action_url']);
        }

        $this->sendJsonWithJar(
            'PATCH',
            route('customer.notifications.mark_read', $tamperedExternal, false),
            $jar
        )->assertOk()->assertJsonPath('data.action_url', null);

        $this->sendJsonWithJar(
            'PATCH',
            route('customer.notifications.mark_read', $tamperedPms, false),
            $jar
        )->assertOk()->assertJsonPath('data.action_url', null);

        // Server-rendered listing page and header dropdown must not expose tampered action buttons
        $project = $this->createPublicProject($customer);
        $validNotif = $this->notificationService->createForCustomer(
            $customer,
            CustomerNotification::TYPE_PROJECT_PUBLISHED,
            'Valid Project',
            'Valid action URL.',
            $project,
            null,
            route('customer.projects.show', $project, false)
        );

        $indexHtml = $this->sendWithJar('GET', route('customer.notifications.index', [], false), $jar)
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($indexHtml, 'data-cp-notification-open'));
        $this->assertStringContainsString("data-notification-id=\"{$validNotif->id}\"", $indexHtml);
        $this->assertStringContainsString('data-first-page-url=', $indexHtml);
    }

    public function test_actual_csrf_enforcement_rejects_missing_token_and_allows_valid_token(): void
    {
        $customer = $this->createEligibleCustomer();
        $notification = $this->notificationService->createForCustomer(
            $customer,
            CustomerNotification::TYPE_TICKET_CREATED,
            'CSRF Test',
            'CSRF enforcement check.'
        );

        $jar = $this->signInCustomerWithJar($customer);

        // Force ValidateCsrfToken to run even under PHPUnit so actual CSRF enforcement is exercised.
        $this->app->bind(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, function ($app) {
            return new class($app, $app->make(\Illuminate\Contracts\Encryption\Encrypter::class)) extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken {
                protected function runningUnitTests(): bool
                {
                    return false;
                }
            };
        });

        $jarNoCsrf = $jar;
        unset($jarNoCsrf['_csrf']);

        $this->sendJsonWithJar('PATCH', route('customer.notifications.mark_read', $notification, false), $jarNoCsrf)
            ->assertStatus(419);
        $this->assertNull($notification->fresh()->read_at);

        $this->sendJsonWithJar('POST', route('customer.notifications.mark_all_read', [], false), $jarNoCsrf)
            ->assertStatus(419);
        $this->assertNull($notification->fresh()->read_at);

        // Valid CSRF token succeeds
        $this->sendJsonWithJar('PATCH', route('customer.notifications.mark_read', $notification, false), $jar)
            ->assertOk()
            ->assertJsonPath('data.is_read', true);
        $this->assertNotNull($notification->fresh()->read_at);
    }
}
