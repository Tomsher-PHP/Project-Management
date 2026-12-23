<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Broadcast;
use App\Models\Configuration;
use App\Models\HandoffRequest;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\ProjectNote;
use App\Models\ProjectTracking;
use App\Models\TaskNote;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToCheckFileExistence;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentService
{
    public function getUrl(Attachment $attachment)
    {
        return $attachment->url;
    }

    public function getTemporaryUrl(Attachment $attachment, int $minutes = 15)
    {
        if (! $attachment->file_path) {
            return null;
        }

        $disk = $attachment->disk ?? config('filesystems.default');

        if ($disk !== 's3') {
            return Storage::disk($disk)->url($attachment->file_path);
        }

        return Storage::disk($disk)->temporaryUrl($attachment->file_path, now()->addMinutes($minutes));
    }

    /**
     * Authorize access to an attachment and build an uncached view response.
     */
    public function viewAttachment(Attachment $attachment, User $user, int $minutes = 15): Response
    {
        if (! $this->canViewAttachment($attachment, $user)) {
            abort(Response::HTTP_FORBIDDEN, 'You are not authorized to access this attachment.');
        }

        $filePath = $this->normalizeAndValidatePath($attachment->file_path);
        if (! $filePath) {
            abort(Response::HTTP_NOT_FOUND, 'Attachment file not found.');
        }

        $disk = $attachment->disk ?? config('filesystems.default');

        try {
            $storage = Storage::disk($disk);

            try {
                if (! $storage->exists($filePath)) {
                    abort(Response::HTTP_NOT_FOUND, 'Attachment file not found.');
                }
            } catch (UnableToCheckFileExistence $exception) {
                if ($disk !== 's3') {
                    throw $exception;
                }
            }

            $filename = $attachment->original_name ?: basename($filePath);
            $mimeType = $attachment->file_type ?: ($storage->mimeType($filePath) ?: 'application/octet-stream');

            if (in_array($mimeType, self::INLINE_PREVIEW_MIMES, true)) {
                $safeFilename = str_replace(['"', '\\', "\r", "\n"], '_', $filename);

                $response = $storage->response($filePath, $filename, [
                    'Content-Type' => $mimeType,
                    'Content-Disposition' => 'inline; filename="' . $safeFilename . '"',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            } else {
                $response = $storage->download(
                    $filePath,
                    $filename,
                    ['X-Content-Type-Options' => 'nosniff']
                );
            }

            return $this->withNoCacheHeaders($response);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);
            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Unable to access attachment.');
        }
    }

    /**
     * Determine whether the given user is authorized to view the attachment.
     */
    public function canViewAttachment(Attachment $attachment, User $user): bool
    {
        if (! $attachment->link_type || ! $attachment->link_id) {
            return false;
        }

        return match ($attachment->link_type) {
            Project::class => $this->canViewProject($user, Project::withTrashed()->find($attachment->link_id)),
            ProjectNote::class => $this->canViewProject(
                $user,
                ProjectNote::withTrashed()
                    ->with(['project' => fn($query) => $query->withTrashed()])
                    ->find($attachment->link_id)?->project
            ),
            ProjectTracking::class => $this->canViewProject(
                $user,
                ProjectTracking::with(['project' => fn($query) => $query->withTrashed()])
                    ->find($attachment->link_id)?->project
            ),
            TaskNote::class => $this->canViewTask(
                $user,
                TaskNote::withTrashed()->with('task')->find($attachment->link_id)?->task
            ),
            Meeting::class => $this->canViewMeeting($user, Meeting::find($attachment->link_id)),
            Broadcast::class => $this->canViewBroadcast($user, Broadcast::find($attachment->link_id)),
            LeaveRequest::class => $this->canViewLeaveRequest($user, LeaveRequest::find($attachment->link_id)),
            HandoffRequest::class => $this->canViewHandoffRequest($user, HandoffRequest::find($attachment->link_id)),
            User::class => User::whereKey($attachment->link_id)->exists(),
            Team::class => Team::whereKey($attachment->link_id)->exists(),
            Configuration::class => Configuration::whereKey($attachment->link_id)->exists(),
            default => false,
        };
    }

    private function canViewProject(User $user, ?Project $project): bool
    {
        if (! $project) {
            return false;
        }

        return $user->can('view', $project);
    }

    private function canViewTask(User $user, mixed $task): bool
    {
        if (! $task) {
            return false;
        }

        return $user->can('view', $task);
    }

    private function canViewMeeting(User $user, ?Meeting $meeting): bool
    {
        if (! $meeting) {
            return false;
        }

        if ($user->is_super_admin || $user->can('meeting.view_all')) {
            return true;
        }

        return Meeting::query()
            ->whereKey($meeting->id)
            ->accessibleBy($user)
            ->exists();
    }

    private function canViewBroadcast(User $user, ?Broadcast $broadcast): bool
    {
        if (! $broadcast) {
            return false;
        }

        if ($user->is_super_admin || (int) $broadcast->created_by === (int) $user->id) {
            return true;
        }

        return $user->can('broadcast.view');
    }

    private function canViewLeaveRequest(User $user, ?LeaveRequest $leaveRequest): bool
    {
        if (! $leaveRequest) {
            return false;
        }

        return $user->is_super_admin
            || (int) $leaveRequest->user_id === (int) $user->id
            || $user->can('leave.view_all')
            || $user->can('leave_request.view_all');
    }

    private function canViewHandoffRequest(User $user, ?HandoffRequest $handoff): bool
    {
        if (! $handoff) {
            return false;
        }

        return $user->is_super_admin
            || (int) $handoff->from_user_id === (int) $user->id
            || (int) $handoff->to_user_id === (int) $user->id
            || $user->can('handoff.view_all');
    }

    private function normalizeAndValidatePath(?string $filePath): ?string
    {
        if (! is_string($filePath)) {
            return null;
        }

        $trimmed = trim($filePath);
        if ($trimmed === '' || str_contains($trimmed, '..') || str_contains($trimmed, "\0")) {
            return null;
        }

        return ltrim($trimmed, '/');
    }

    private function withNoCacheHeaders(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        return $response;
    }

    /**
     * Upload a file and attach it to a model.
     *
     * @param \Illuminate\Http\UploadedFile|string $file
     *        The uploaded file instance or file path to be stored.
     *
     * @param string $directory
     *        The target directory where the file will be stored
     *        (default: 'attachments').
     *
     * @param \Illuminate\Database\Eloquent\Model $attachable
     *        The Eloquent model instance that the file will be attached to
     *        (polymorphic relationship).
     *
     * @param int|null $uploadedBy
     *        The ID of the user who uploaded the file.
     *        Typically auth()->id(). Nullable.
     *
     * @param string $disk
     *        The storage disk defined in config/filesystems.php
     *        (default: 'public').
     *
     * @param string $visibility
     *        The file visibility ('public' or 'private').
     *        Determines file access level.
     *
     * @param bool $isPrimary
     *        Indicates whether this file should be marked as the primary attachment
     *        for the given model (default: false).
     *
     * @param string|null $category
     *        Optional category used to group or scope the attachment.
     *
     * @return \App\Models\Attachment|null
     *        Returns the created Attachment model instance
     *        or null on failure.
     */
    public function upload($file, $directory = 'attachments', $attachable, $disk = 'public', $visibility = 'public', $isPrimary = false, $category = null, bool $useExplicitAddedBy = false, ?int $addedBy = null, ?string $sourceUrl = null)
    {
        // 1. Generate Unique File Name
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

        $originalName = Str::slug($originalName, '_');

        $fileName = sprintf(
            '%s_%04d_%d.%s',
            $originalName,
            random_int(1000, 9999),
            time(),
            $file->getClientOriginalExtension()
        );

        // 2. Resolve Storage Disk and Visibility
        $actualDisk = $disk ?? config('filesystems.default');
        $actualVisibility = $actualDisk === 's3' ? config('filesystems.disks.s3.visibility', $visibility) : $visibility;

        // 3. Store File
        try {
            $path = Storage::disk($actualDisk)->putFileAs($directory, $file, $fileName, [
                'visibility' => $actualVisibility,
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }

        if (! $path) {
            return null;
        }

        // 4. If Primary, Remove Old Primary
        if ($isPrimary) {
            Attachment::where('link_id', $attachable->id)
                ->where('link_type', get_class($attachable))
                ->where('is_primary', 1)
                ->update(['is_primary' => 0]);
        }

        // 5. Create Attachment Record
        $attributes = [
            'link_id'       => $attachable->id,
            'link_type'     => get_class($attachable),
            'category'      => $category,

            'file_name'     => $fileName,
            'original_name' => $file->getClientOriginalName(),
            'file_path'     => $path,
            'file_type'     => $file->getMimeType(),
            'file_size'     => $file->getSize(),

            'disk'          => $actualDisk,
            'visibility'    => $actualVisibility,
            'is_primary'    => $isPrimary ? 1 : 0,
            'is_active'     => 1,
        ];

        if ($useExplicitAddedBy) {
            $attributes['added_by'] = $addedBy;
        }

        if ($sourceUrl !== null && $sourceUrl !== '') {
            $attributes['source_url'] = $sourceUrl;
            $attributes['source_url_hash'] = hash('sha256', $sourceUrl);
        }

        return Attachment::create($attributes);
    }

    /**
     * MIME types safe to stream inline in a new browser tab.
     *
     * @var array<int, string>
     */
    private const INLINE_PREVIEW_MIMES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'text/plain',
    ];

    /**
     * Stream an authorised attachment download or safe inline preview from its configured storage disk.
     */
    public function download(Attachment $attachment, bool $inline = false): StreamedResponse
    {
        $disk = $attachment->disk ?? config('filesystems.default');
        abort_unless($attachment->file_path && Storage::disk($disk)->exists($attachment->file_path), 404);

        $filename = $attachment->original_name ?: $attachment->file_name;
        $mimeType = $attachment->file_type ?: (Storage::disk($disk)->mimeType($attachment->file_path) ?: 'application/octet-stream');

        if ($inline && in_array($mimeType, self::INLINE_PREVIEW_MIMES, true)) {
            $safeFilename = str_replace(['"', '\\', "\r", "\n"], '_', $filename);

            return Storage::disk($disk)->response($attachment->file_path, $filename, [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline; filename="' . $safeFilename . '"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return Storage::disk($disk)->download(
            $attachment->file_path,
            $filename,
            ['X-Content-Type-Options' => 'nosniff']
        );
    }

    /**
     * Delete an attachment record and its physical file from storage.
     *
     * @param \App\Models\Attachment $attachment
     *        The Attachment model instance to be deleted.
     *        This includes both the database record and the stored file.
     *
     * @return bool|null
     *        Returns true on successful deletion,
     *        false if deletion fails,
     *        or null if the model delete method returns null.
     */
    public function delete($attachments)
    {
        $deleted = true;

        foreach ($attachments as $attachment) {
            if ($attachment->file_path) {
                $disk = $attachment->disk ?? 'public';
                Storage::disk($disk)->delete($attachment->file_path);
            }

            $deleted = $attachment->delete() && $deleted;
        }

        return $deleted;
    }
}
