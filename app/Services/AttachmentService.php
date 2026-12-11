<?php

namespace App\Services;

use App\Models\Attachment;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
