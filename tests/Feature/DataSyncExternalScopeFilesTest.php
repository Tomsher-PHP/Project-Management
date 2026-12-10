<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStatus;
use App\Services\ApiClientService;
use App\Services\AttachmentService;
use App\Services\DataSync\ExternalScopeFileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DataSyncExternalScopeFilesTest extends TestCase
{
    use RefreshDatabase;

    protected string $authorizedKey;
    protected string $disk;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('api-client:*');

        $this->disk = env('FILESYSTEM_DISK', 'public');
        Storage::fake($this->disk);

        ProjectStatus::firstOrCreate(['is_default' => 1], [
            'name' => 'Default Planned',
            'code' => '100001',
            'type' => 'open',
            'sort_order' => 1,
            'is_completed' => 0,
            'is_system' => 1,
            'is_active' => 1,
        ]);

        ProjectStage::firstOrCreate(['is_default' => 1], [
            'name' => 'Default Planning',
            'code' => '200001',
            'color' => '#000000',
            'sort_order' => 1,
            'is_system' => 1,
            'is_active' => 1,
        ]);

        $issued = app(ApiClientService::class)->createClient(
            'Test CRM Integration',
            [ApiClient::SCOPE_PROJECTS_WRITE]
        );
        $this->authorizedKey = $issued['plain_text_key'];

        // Bind ExternalScopeFileService with deterministic DNS resolution for test hostnames
        // while keeping full IP/hostname SSRF checks active.
        $this->app->bind(ExternalScopeFileService::class, function ($app) {
            return new class($app->make(AttachmentService::class)) extends ExternalScopeFileService {
                protected function resolveHostIps(string $host): array
                {
                    if (strtolower($host) === 'crm.example.com') {
                        return ['93.184.216.34'];
                    }

                    return parent::resolveHostIps($host);
                }
            };
        });
    }

    protected function minimalPdfBytes(): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] >>\nendobj\nxref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \ntrailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF";
    }

    protected function minimalPngBytes(): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        );
    }

    protected function validStorePayload(array $projectOverrides = []): array
    {
        return [
            'customer' => [
                'external_code' => 'CRM-CUS-9001',
                'name' => 'Acme Corp',
                'contacts' => [
                    [
                        'name' => 'Jane Doe',
                        'email' => 'jane@acme.test',
                        'is_primary' => true,
                    ],
                ],
            ],
            'projects' => [
                array_merge([
                    'external_code' => 'CRM-PRJ-9001',
                    'name' => 'Scope Sync Project',
                ], $projectOverrides),
            ],
        ];
    }

    public function test_project_creation_with_external_scope_files(): void
    {
        Http::fake([
            'https://crm.example.com/uploads/project-scope.pdf' => Http::response(
                $this->minimalPdfBytes(),
                200,
                ['Content-Type' => 'application/pdf']
            ),
            'https://crm.example.com/uploads/wireframe.png' => Http::response(
                $this->minimalPngBytes(),
                200,
                [
                    'Content-Type' => 'image/png',
                    'Content-Disposition' => 'attachment; filename="home-wireframe.png"',
                ]
            ),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $this->authorizedKey)
            ->postJson('/api/data-sync/projects', $this->validStorePayload([
                'external_scope_file_urls' => [
                    'https://crm.example.com/uploads/project-scope.pdf',
                    'https://crm.example.com/uploads/wireframe.png',
                ],
            ]));

        $response->assertStatus(201)
            ->assertJsonPath('success', true);

        $project = Project::where('name', 'Scope Sync Project')->firstOrFail();

        $externalAttachments = $project->externalScopeFiles()->orderBy('id')->get();
        $this->assertCount(2, $externalAttachments);

        $this->assertSame(Project::CAT_EXTERNAL_SCOPEFILES, $externalAttachments[0]->category);
        $this->assertSame('project-scope.pdf', $externalAttachments[0]->original_name);
        $this->assertSame('https://crm.example.com/uploads/project-scope.pdf', $externalAttachments[0]->source_url);
        Storage::disk($this->disk)->assertExists($externalAttachments[0]->file_path);

        $this->assertSame(Project::CAT_EXTERNAL_SCOPEFILES, $externalAttachments[1]->category);
        $this->assertSame('home-wireframe.png', $externalAttachments[1]->original_name);
        Storage::disk($this->disk)->assertExists($externalAttachments[1]->file_path);

        // Ensure PMS scope_files remains completely separate
        $this->assertCount(0, $project->scopeFiles()->get());
    }

    public function test_project_update_with_external_scope_files_preserves_existing_attachments(): void
    {
        $customer = Customer::create([
            'customer_code' => 'CUS00999',
            'name' => 'Existing Customer',
            'is_active' => true,
        ]);

        $project = Project::create([
            'project_code' => 'PRJ00999',
            'name' => 'Existing Project',
            'customer_id' => $customer->id,
            'status_id' => ProjectStatus::where('is_default', 1)->value('id'),
            'project_stage_id' => ProjectStage::where('is_default', 1)->value('id'),
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);

        // Existing PMS scope file must not be touched
        Attachment::create([
            'link_id' => $project->id,
            'link_type' => Project::class,
            'category' => Project::CAT_SCOPEFILES,
            'file_name' => 'pms_scope_1234.pdf',
            'file_path' => 'project_files/PRJ00999/pms_scope_1234.pdf',
            'file_type' => 'application/pdf',
            'original_name' => 'pms_scope.pdf',
            'file_size' => 100,
            'disk' => $this->disk,
            'visibility' => 'public',
        ]);

        Http::fake([
            'https://crm.example.com/uploads/updated-scope.pdf' => Http::response(
                $this->minimalPdfBytes(),
                200,
                ['Content-Type' => 'application/pdf']
            ),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $this->authorizedKey)
            ->putJson('/api/integrations/projects/' . $project->project_code, [
                'external_scope_file_urls' => [
                    'https://crm.example.com/uploads/updated-scope.pdf',
                ],
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.updated', true);

        $this->assertCount(1, $project->externalScopeFiles()->get());
        $this->assertCount(1, $project->scopeFiles()->get());
    }

    public function test_requests_without_or_empty_external_scope_files_preserve_existing(): void
    {
        Http::fake([
            'https://crm.example.com/uploads/initial.pdf' => Http::response(
                $this->minimalPdfBytes(),
                200,
                ['Content-Type' => 'application/pdf']
            ),
        ]);

        $this->withHeader('Authorization', 'Bearer ' . $this->authorizedKey)
            ->postJson('/api/data-sync/projects', $this->validStorePayload([
                'external_scope_file_urls' => ['https://crm.example.com/uploads/initial.pdf'],
            ]))
            ->assertStatus(201);

        $project = Project::where('name', 'Scope Sync Project')->firstOrFail();
        $this->assertCount(1, $project->externalScopeFiles()->get());

        // Update omitted field
        $this->withHeader('Authorization', 'Bearer ' . $this->authorizedKey)
            ->putJson('/api/integrations/projects/' . $project->project_code, [
                'name' => 'Scope Sync Project Renamed',
            ])
            ->assertStatus(200);

        $this->assertCount(1, $project->externalScopeFiles()->get());

        // Update with empty array
        $this->withHeader('Authorization', 'Bearer ' . $this->authorizedKey)
            ->putJson('/api/integrations/projects/' . $project->project_code, [
                'external_scope_file_urls' => [],
            ])
            ->assertStatus(200);

        $this->assertCount(1, $project->externalScopeFiles()->get());
    }

    public function test_duplicate_attachment_prevention_within_request_and_across_repeated_requests(): void
    {
        // 1. Duplicate URLs in the same request -> 422
        $dupResponse = $this->withHeader('Authorization', 'Bearer ' . $this->authorizedKey)
            ->postJson('/api/data-sync/projects', $this->validStorePayload([
                'external_scope_file_urls' => [
                    'https://crm.example.com/uploads/project-scope.pdf',
                    'https://CRM.EXAMPLE.COM/uploads/project-scope.pdf',
                ],
            ]));

        $dupResponse->assertStatus(422);

        // 2. Repeated API requests with the same URL -> stored only once
        Http::fake([
            'https://crm.example.com/uploads/project-scope.pdf' => Http::response(
                $this->minimalPdfBytes(),
                200,
                ['Content-Type' => 'application/pdf']
            ),
        ]);

        $this->withHeader('Authorization', 'Bearer ' . $this->authorizedKey)
            ->postJson('/api/data-sync/projects', $this->validStorePayload([
                'external_scope_file_urls' => ['https://crm.example.com/uploads/project-scope.pdf'],
            ]))
            ->assertStatus(201);

        $project = Project::where('name', 'Scope Sync Project')->firstOrFail();

        $this->withHeader('Authorization', 'Bearer ' . $this->authorizedKey)
            ->putJson('/api/integrations/projects/' . $project->project_code, [
                'external_scope_file_urls' => ['https://crm.example.com/uploads/project-scope.pdf'],
            ])
            ->assertStatus(200);

        $this->assertCount(1, $project->externalScopeFiles()->get());
        Http::assertSentCount(1);
    }

    public function test_inaccessible_or_invalid_file_urls_handle_gracefully_without_orphans(): void
    {
        // Non-HTTPS URL rejected with 422
        $this->withHeader('Authorization', 'Bearer ' . $this->authorizedKey)
            ->postJson('/api/data-sync/projects', $this->validStorePayload([
                'external_scope_file_urls' => ['http://crm.example.com/uploads/project-scope.pdf'],
            ]))
            ->assertStatus(422);

        // 404 URL and disallowed file type (plain HTML) during download -> graceful warning, no orphaned records/files
        Http::fake([
            'https://crm.example.com/uploads/missing.pdf' => Http::response('Not Found', 404),
            'https://crm.example.com/uploads/page.html' => Http::response(
                '<html><body>not a scope file</body></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $this->authorizedKey)
            ->postJson('/api/data-sync/projects', $this->validStorePayload([
                'external_scope_file_urls' => [
                    'https://crm.example.com/uploads/missing.pdf',
                    'https://crm.example.com/uploads/page.html',
                ],
            ]));

        $response->assertStatus(201)
            ->assertJsonPath('success', true);
        $this->assertNotEmpty($response->json('data.warnings'));

        $project = Project::where('name', 'Scope Sync Project')->firstOrFail();
        $this->assertCount(0, $project->externalScopeFiles()->get());
        $this->assertEmpty(Storage::disk($this->disk)->allFiles('project_files/' . $project->project_code));
    }

    public function test_unsafe_remote_urls_and_unsafe_redirects_are_rejected(): void
    {
        $unsafeUrls = [
            'https://127.0.0.1/secret.pdf',
            'https://localhost/secret.pdf',
            'https://169.254.169.254/latest/meta-data',
            'https://10.0.0.5/internal.pdf',
            'https://192.168.1.10/internal.pdf',
        ];

        foreach ($unsafeUrls as $unsafeUrl) {
            $this->withHeader('Authorization', 'Bearer ' . $this->authorizedKey)
                ->postJson('/api/data-sync/projects', $this->validStorePayload([
                    'external_scope_file_urls' => [$unsafeUrl],
                ]))
                ->assertStatus(422);
        }

        // Unsafe redirect from an allowed domain to loopback IP
        Http::fake([
            'https://crm.example.com/uploads/redirect-ssrf.pdf' => Http::response('', 302, [
                'Location' => 'https://127.0.0.1/admin.pdf',
            ]),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $this->authorizedKey)
            ->postJson('/api/data-sync/projects', $this->validStorePayload([
                'external_scope_file_urls' => ['https://crm.example.com/uploads/redirect-ssrf.pdf'],
            ]));

        $response->assertStatus(201);
        $this->assertNotEmpty($response->json('data.warnings'));

        $project = Project::where('name', 'Scope Sync Project')->firstOrFail();
        $this->assertCount(0, $project->externalScopeFiles()->get());
    }
}
