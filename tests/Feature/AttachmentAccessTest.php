<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Project;
use App\Models\ProjectNote;
use App\Models\ProjectTracking;
use App\Models\User;
use App\Services\AttachmentService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AttachmentAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([
            'project.view',
            'project.view_all_projects',
            'project.add_scope',
            'project.remove_scope',
            'project_tracking.view',
            'task.view',
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
    }

    private function fakeS3TemporaryUrls(string $disk = 's3'): void
    {
        Storage::disk($disk)->buildTemporaryUrlsUsing(
            function (string $path, \DateTimeInterface $expiration): string {
                return 'https://example-bucket.s3.ap-south-1.amazonaws.com/'
                    . ltrim($path, '/')
                    . '?X-Amz-Expires='
                    . max(0, $expiration->getTimestamp() - now()->getTimestamp())
                    . '&Expires='
                    . $expiration->getTimestamp();
            }
        );
    }

    public function test_authorised_user_can_open_existing_s3_attachment_with_15_minute_expiry(): void
    {
        Storage::fake('s3');
        $this->fakeS3TemporaryUrls('s3');
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));

        $owner = User::factory()->create();
        $project = Project::factory()->create(['added_by' => $owner->id]);

        $path = 'project_files/PRJ00001/existing_file.pdf';
        Storage::disk('s3')->put($path, 'pdf-content');

        $attachment = Attachment::create([
            'link_id' => $project->id,
            'link_type' => Project::class,
            'category' => 'scope_files',
            'file_name' => 'existing_file.pdf',
            'original_name' => 'existing_file.pdf',
            'file_path' => $path,
            'file_type' => 'application/pdf',
            'file_size' => 11,
            'disk' => 's3',
            'visibility' => 'private',
            'is_primary' => false,
            'is_active' => true,
        ]);

        $response = $this->actingAs($owner)->get(route('attachments.view', $attachment));

        $response->assertOk();
        $this->assertSame('pdf-content', $response->streamedContent());
        $this->assertStringContainsString('inline;', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
        $this->assertSame('0', $response->headers->get('Expires'));
    }

    public function test_authorised_user_can_open_newly_uploaded_s3_attachment_and_delete_it(): void
    {
        Storage::fake('s3');
        Storage::fake('public');
        $this->fakeS3TemporaryUrls('s3');

        $owner = User::factory()->create();
        $owner->givePermissionTo(['project.add_scope', 'project.remove_scope']);

        $project = Project::factory()->create([
            'added_by' => $owner->id,
            'project_code' => 'PRJ00999',
        ]);

        // 1. Upload directly to S3 via AttachmentService::upload()
        $s3Attachment = app(AttachmentService::class)->upload(
            UploadedFile::fake()->image('s3-scope-diagram.png'),
            'project_files/' . $project->project_code,
            $project,
            's3',
            'private',
            false,
            'scope_files'
        );

        $this->assertNotNull($s3Attachment);
        $this->assertSame('s3', $s3Attachment->disk);
        Storage::disk('s3')->assertExists($s3Attachment->file_path);

        $viewResponse = $this->actingAs($owner)->get(route('attachments.view', $s3Attachment));
        $viewResponse->assertOk();
        $this->assertStringContainsString('no-store', (string) $viewResponse->headers->get('Cache-Control'));
        $this->assertNull($viewResponse->headers->get('Location'));

        // 2. Upload and delete via existing project scope-files HTTP endpoints
        $uploadResponse = $this->actingAs($owner)->postJson(
            route('projects.uploadScopeFile', $project),
            [
                'project_files' => [
                    UploadedFile::fake()->image('scope-diagram.png'),
                ],
            ]
        );

        $uploadResponse->assertOk()->assertJson(['success' => true]);

        $uploadedAttachment = Attachment::where('link_id', $project->id)
            ->where('link_type', Project::class)
            ->where('id', '!=', $s3Attachment->id)
            ->firstOrFail();

        $renderedHtml = implode("\n", $uploadResponse->json('html'));
        $this->assertStringContainsString(route('attachments.view', $uploadedAttachment), $renderedHtml);
        $this->assertStringNotContainsString('X-Amz-Signature', $renderedHtml);

        $deleteResponse = $this->actingAs($owner)->deleteJson(
            route('projects.deleteScopeFile', ['project' => $project, 'fileId' => $uploadedAttachment->id])
        );

        $deleteResponse->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseMissing('attachments', ['id' => $uploadedAttachment->id]);
        Storage::disk($uploadedAttachment->disk)->assertMissing($uploadedAttachment->file_path);
    }

    public function test_attachment_access_works_after_more_than_15_minutes_and_generates_fresh_urls(): void
    {
        Storage::fake('s3');
        $this->fakeS3TemporaryUrls('s3');
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));

        $owner = User::factory()->create();
        $project = Project::factory()->create(['added_by' => $owner->id]);

        $path = 'project_files/PRJ00427/diagram.png';
        Storage::disk('s3')->put($path, 'png-bytes');

        $attachment = Attachment::create([
            'link_id' => $project->id,
            'link_type' => Project::class,
            'category' => 'scope_files',
            'file_name' => 'diagram.png',
            'original_name' => 'diagram.png',
            'file_path' => $path,
            'file_type' => 'image/png',
            'file_size' => 9,
            'disk' => 's3',
            'visibility' => 'private',
            'is_primary' => false,
            'is_active' => true,
        ]);

        // Render the partial at T=0; it should contain the protected route, not an S3 URL.
        $this->actingAs($owner);
        $html = view('projects.partials.file-item', ['file' => $attachment, 'showDelete' => false])->render();
        $this->assertStringContainsString(route('attachments.view', $attachment), $html);
        $this->assertStringNotContainsString('X-Amz-Expires', $html);

        $firstResponse = $this->actingAs($owner)->get(route('attachments.view', $attachment));
        $firstResponse->assertOk();
        $this->assertSame('png-bytes', $firstResponse->streamedContent());

        // Simulate the page remaining open for 2 hours (> 15 minutes).
        $this->travel(120)->minutes();

        $secondResponse = $this->actingAs($owner)->get(route('attachments.view', $attachment));
        $secondResponse->assertOk();
        $this->assertSame('png-bytes', $secondResponse->streamedContent());
        $this->assertNull($secondResponse->headers->get('Location'));
    }

    public function test_unauthenticated_users_cannot_access_protected_attachments(): void
    {
        $project = Project::factory()->create();
        $attachment = Attachment::create([
            'link_id' => $project->id,
            'link_type' => Project::class,
            'file_name' => 'secret.pdf',
            'original_name' => 'secret.pdf',
            'file_path' => 'project_files/secret.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 100,
            'disk' => 's3',
            'visibility' => 'private',
        ]);

        $response = $this->get(route('attachments.view', $attachment));

        $response->assertRedirect(route('login'));
    }

    public function test_users_without_project_access_cannot_open_project_or_note_attachments(): void
    {
        Storage::fake('s3');
        $this->fakeS3TemporaryUrls('s3');

        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $outsider->givePermissionTo('project.view');

        $project = Project::factory()->create(['added_by' => $owner->id]);
        $path = 'project_files/private.pdf';
        Storage::disk('s3')->put($path, 'confidential');

        $projectAttachment = Attachment::create([
            'link_id' => $project->id,
            'link_type' => Project::class,
            'category' => 'scope_files',
            'file_name' => 'private.pdf',
            'original_name' => 'private.pdf',
            'file_path' => $path,
            'file_type' => 'application/pdf',
            'file_size' => 12,
            'disk' => 's3',
            'visibility' => 'private',
        ]);

        $note = ProjectNote::create([
            'project_id' => $project->id,
            'description' => 'Internal note',
            'added_by' => $owner->id,
        ]);

        $noteAttachment = Attachment::create([
            'link_id' => $note->id,
            'link_type' => ProjectNote::class,
            'category' => 'project_note',
            'file_name' => 'note.pdf',
            'original_name' => 'note.pdf',
            'file_path' => $path,
            'file_type' => 'application/pdf',
            'file_size' => 12,
            'disk' => 's3',
            'visibility' => 'private',
        ]);

        $this->actingAs($outsider)
            ->get(route('attachments.view', $projectAttachment))
            ->assertForbidden();

        $this->actingAs($outsider)
            ->get(route('attachments.view', $noteAttachment))
            ->assertForbidden();
    }

    public function test_unsupported_parent_entity_type_is_denied_safely(): void
    {
        Storage::fake('s3');
        $user = User::factory()->create();

        $path = 'misc/unknown.pdf';
        Storage::disk('s3')->put($path, 'data');

        $attachment = Attachment::create([
            'link_id' => 999,
            'link_type' => 'App\\Models\\UnsupportedEntity',
            'file_name' => 'unknown.pdf',
            'original_name' => 'unknown.pdf',
            'file_path' => $path,
            'file_type' => 'application/pdf',
            'file_size' => 4,
            'disk' => 's3',
            'visibility' => 'private',
        ]);

        $this->actingAs($user)
            ->get(route('attachments.view', $attachment))
            ->assertForbidden();
    }

    public function test_missing_attachment_id_and_missing_storage_file_return_404(): void
    {
        Storage::fake('s3');

        $owner = User::factory()->create();
        $project = Project::factory()->create(['added_by' => $owner->id]);

        $this->actingAs($owner)
            ->get('/attachments/999999/view')
            ->assertNotFound();

        $this->actingAs($owner)
            ->get('/attachments/invalid-id/view')
            ->assertNotFound();

        $missingFileAttachment = Attachment::create([
            'link_id' => $project->id,
            'link_type' => Project::class,
            'category' => 'scope_files',
            'file_name' => 'missing.pdf',
            'original_name' => 'missing.pdf',
            'file_path' => 'project_files/does-not-exist.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 10,
            'disk' => 's3',
            'visibility' => 'private',
        ]);

        $this->actingAs($owner)
            ->get(route('attachments.view', $missingFileAttachment))
            ->assertNotFound();
    }

    public function test_local_and_public_storage_attachments_continue_to_work(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $owner = User::factory()->create();
        $project = Project::factory()->create(['added_by' => $owner->id]);
        $projectNote = ProjectNote::create([
            'project_id' => $project->id,
            'description' => 'Project note with local file',
            'added_by' => $owner->id,
        ]);

        Storage::disk('public')->put('attachments/public-doc.txt', 'hello-public');
        Storage::disk('local')->put('attachments/local-doc.txt', 'hello-local');

        $publicAttachment = Attachment::create([
            'link_id' => $project->id,
            'link_type' => Project::class,
            'category' => 'scope_files',
            'file_name' => 'public-doc.txt',
            'original_name' => 'public-doc.txt',
            'file_path' => 'attachments/public-doc.txt',
            'file_type' => 'text/plain',
            'file_size' => 12,
            'disk' => 'public',
            'visibility' => 'public',
        ]);

        $localAttachment = Attachment::create([
            'link_id' => $projectNote->id,
            'link_type' => ProjectNote::class,
            'category' => 'project_note',
            'file_name' => 'local-doc.txt',
            'original_name' => 'local-doc.txt',
            'file_path' => 'attachments/local-doc.txt',
            'file_type' => 'text/plain',
            'file_size' => 11,
            'disk' => 'local',
            'visibility' => 'private',
        ]);

        $publicResponse = $this->actingAs($owner)->get(route('attachments.view', $publicAttachment));
        $publicResponse->assertOk();
        $this->assertSame('hello-public', $publicResponse->streamedContent());
        $this->assertStringContainsString('no-store', (string) $publicResponse->headers->get('Cache-Control'));

        $localResponse = $this->actingAs($owner)->get(route('attachments.view', $localAttachment));
        $localResponse->assertOk();
        $this->assertSame('hello-local', $localResponse->streamedContent());
        $this->assertStringContainsString('no-store', (string) $localResponse->headers->get('Cache-Control'));
    }

    public function test_s3_attachment_still_redirects_when_exists_check_throws_unable_to_check_existence(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->create(['added_by' => $owner->id]);

        $attachment = Attachment::create([
            'link_id' => $project->id,
            'link_type' => Project::class,
            'category' => 'scope_files',
            'file_name' => 'department_icon.png',
            'original_name' => 'department_icon.png',
            'file_path' => 'project_files/PRJ00427/department_icon.png',
            'file_type' => 'image/png',
            'file_size' => 1234,
            'disk' => 's3',
            'visibility' => 'private',
        ]);

        $mockDisk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $mockDisk->shouldReceive('exists')
            ->once()
            ->with('project_files/PRJ00427/department_icon.png')
            ->andThrow(\League\Flysystem\UnableToCheckFileExistence::forLocation('project_files/PRJ00427/department_icon.png'));
        $mockDisk->shouldReceive('response')
            ->once()
            ->withArgs(function (string $path, string $name, array $headers) {
                return $path === 'project_files/PRJ00427/department_icon.png'
                    && $name === 'department_icon.png'
                    && ($headers['Content-Type'] ?? null) === 'image/png';
            })
            ->andReturn(response()->streamDownload(fn () => print('png-stream'), 'department_icon.png', ['Content-Type' => 'image/png']));

        Storage::shouldReceive('disk')
            ->with('s3')
            ->andReturn($mockDisk);

        $response = $this->actingAs($owner)->get(route('attachments.view', $attachment));

        $response->assertOk();
        $this->assertSame('png-stream', $response->streamedContent());
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_project_note_card_edit_note_and_tracking_edit_use_attachment_view_route(): void
    {
        Storage::fake('s3');
        $this->fakeS3TemporaryUrls('s3');

        $owner = User::factory()->create();
        $owner->givePermissionTo('project_tracking.view');
        $this->actingAs($owner);
        $project = Project::factory()->create(['added_by' => $owner->id]);

        $note = ProjectNote::create([
            'project_id' => $project->id,
            'description' => '<p>Note with attachment</p>',
            'added_by' => $owner->id,
        ]);

        $noteAttachment = Attachment::create([
            'link_id' => $note->id,
            'link_type' => ProjectNote::class,
            'category' => 'project_note',
            'file_name' => 'note-image.png',
            'original_name' => 'note-image.png',
            'file_path' => 'project_notes/note-image.png',
            'file_type' => 'image/png',
            'file_size' => 1024,
            'disk' => 's3',
            'visibility' => 'private',
            'added_by' => $owner->id,
        ]);

        $note->load(['addedBy', 'attachments']);

        $this->actingAs($owner);
        $noteCardHtml = view('projects.partials.project-note-card', [
            'note' => $note,
            'canRemove' => true,
        ])->render();

        $expectedNoteUrl = route('attachments.view', $noteAttachment);
        $this->assertStringContainsString($expectedNoteUrl, $noteCardHtml);
        $this->assertStringNotContainsString('X-Amz-Signature', $noteCardHtml);
        $this->assertStringNotContainsString('X-Amz-Expires', $noteCardHtml);

        $editNoteResponse = $this->actingAs($owner)->getJson(
            route('projects.editNote', ['project' => $project, 'note' => $note])
        );
        $editNoteResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.attachments.0.url', $expectedNoteUrl);

        $tracking = ProjectTracking::create([
            'project_id' => $project->id,
            'date' => '2026-12-15',
            'title' => 'Tracking entry',
            'description' => 'Details',
            'added_by' => $owner->id,
        ]);

        $trackingAttachment = Attachment::create([
            'link_id' => $tracking->id,
            'link_type' => ProjectTracking::class,
            'category' => 'project_tracking',
            'file_name' => 'tracking-doc.pdf',
            'original_name' => 'tracking-doc.pdf',
            'file_path' => 'project_trackings/tracking-doc.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 2048,
            'disk' => 's3',
            'visibility' => 'private',
            'added_by' => $owner->id,
        ]);

        $expectedTrackingUrl = route('attachments.view', $trackingAttachment);
        $editTrackingResponse = $this->actingAs($owner)->getJson(
            route('projects.trackings.show', [$project, $tracking]) . '?mode=edit'
        );
        $editTrackingResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('tracking.attachments.0.url', $expectedTrackingUrl);
    }
}
