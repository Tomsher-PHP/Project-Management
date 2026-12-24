<?php

namespace App\Mail;

use App\Mail\Concerns\UsesNotificationTheme;
use App\Models\Broadcast;
use App\Models\Configuration;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class BroadcastPublishedMail extends Mailable
{
    use Queueable, SerializesModels, UsesNotificationTheme;

    public Broadcast $broadcast;
    public ?User $recipient;
    public ?Configuration $configuration;

    /**
     * Create a new message instance.
     */
    public function __construct(
        Broadcast $broadcast,
        ?User $recipient = null,
        ?Configuration $configuration = null,
    )
    {
        $this->broadcast = $broadcast;
        $this->recipient = $recipient;
        $this->configuration = $configuration;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $fromAddress = trim((string) config('mail.from.address', ''));
        $fromName = config('mail.from.name');

        return new Envelope(
            from: $fromAddress !== ''
                ? new Address($fromAddress, is_string($fromName) ? $fromName : null)
                : null,
            subject: $this->themedSubject($this->broadcast->title),
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $configuration = $this->configuration ?? Configuration::first();
        $logoAttachment = $configuration?->relationLoaded('attachments')
            ? ($configuration->attachments->sortByDesc('id')->first(
                fn ($attachment) => str_starts_with((string) $attachment->file_path, 'configurations/logo/')
            ) ?? $configuration->attachments->sortByDesc('id')->first())
            : ($configuration?->attachments()
                ->where('file_path', 'like', 'configurations/logo/%')
                ->latest('id')
                ->first() ?? $configuration?->attachments()->latest('id')->first());

        $companyLogoUrl = $logoAttachment?->url;
        $companyName = $configuration?->company_name ?? config('app.name', 'Tomsher PMS');

        $logoDisk = $logoAttachment?->disk ?? config('filesystems.default', 'public');
        $logoFilePath = $logoAttachment?->file_path;
        $logoStorage = $logoFilePath ? Storage::disk($logoDisk) : null;
        $companyLogoPath = ($logoStorage && $logoStorage->exists($logoFilePath)) ? $logoStorage->path($logoFilePath) : null;

        return new Content(
            view: 'emails.broadcasts.broadcast_email_preview',
            with: [
                'broadcast' => $this->broadcast,
                'recipient' => $this->recipient,
                'companyConfig' => $configuration,
                'companyBrandResolved' => true,
                'companyLogoUrl' => $companyLogoUrl,
                'companyLogoPath' => $companyLogoPath,
                'companyName' => $companyName,
                'categoryName' => $this->broadcast->category?->name,
                'categoryColor' => $this->broadcast->category?->color,
                'priorityLabel' => Broadcast::priorityOptions()[$this->broadcast->priority] ?? 'Normal',
                'contentHtml' => $this->broadcast->content,
                'dateRangeFormatted' => $this->formatDateRange(),
                'broadcastUrl' => route('broadcasts.index'),
                'attachmentsList' => $this->formatAttachmentsList(),
                'notificationTheme' => $this->notificationTheme(),
            ],
        );
    }

    protected function notificationThemeEvent(): string
    {
        return (int) $this->broadcast->priority === Broadcast::PRIORITY_URGENT
            ? 'broadcast_urgent'
            : 'broadcast_published';
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        $mailAttachments = [];
        $maxTotalBytes = 15 * 1024 * 1024; // 15MB total limit for email attachments
        $currentTotalBytes = 0;

        foreach ($this->broadcast->attachments as $attachment) {
            $disk = $attachment->disk ?? config('filesystems.default', 'local');
            $storage = Storage::disk($disk);

            if (! $storage->exists($attachment->file_path)) {
                Log::warning('Broadcast email attachment missing on disk', [
                    'broadcast_id' => $this->broadcast->id,
                    'attachment_id' => $attachment->id,
                    'path' => $attachment->file_path,
                    'disk' => $disk,
                ]);
                continue;
            }

            $size = (int) ($attachment->file_size ?: $storage->size($attachment->file_path));

            if (($currentTotalBytes + $size) > $maxTotalBytes) {
                Log::info('Broadcast email attachment skipped due to combined size limit', [
                    'broadcast_id' => $this->broadcast->id,
                    'attachment_id' => $attachment->id,
                    'file_name' => $attachment->file_name,
                    'file_size' => $size,
                ]);
                continue;
            }

            $currentTotalBytes += $size;
            $fileName = $attachment->original_name ?: $attachment->file_name;

            $mailAttachments[] = Attachment::fromStorageDisk($disk, $attachment->file_path)
                ->as($fileName)
                ->withMime($attachment->file_type ?? 'application/octet-stream');
        }

        return $mailAttachments;
    }

    /**
     * Format broadcast date range if available.
     */
    protected function formatDateRange(): ?string
    {
        $dateFormat = config('constants.date_format', 'd M Y');

        if ($this->broadcast->start_date && $this->broadcast->end_date) {
            $start = $this->broadcast->start_date->format($dateFormat);
            $end = $this->broadcast->end_date->format($dateFormat);

            return $start === $end ? $start : "{$start} — {$end}";
        }

        if ($this->broadcast->start_date) {
            return 'From ' . $this->broadcast->start_date->format($dateFormat);
        }

        if ($this->broadcast->end_date) {
            return 'Until ' . $this->broadcast->end_date->format($dateFormat);
        }

        return null;
    }

    /**
     * Format attachment list for email template view.
     */
    protected function formatAttachmentsList(): array
    {
        $list = [];

        foreach ($this->broadcast->attachments as $attachment) {
            $size = (int) ($attachment->file_size ?: 0);
            $sizeFormatted = $this->formatFileSize($size);

            $list[] = [
                'name' => $attachment->original_name ?: $attachment->file_name,
                'size' => $sizeFormatted,
            ];
        }

        return $list;
    }

    /**
     * Human readable file size.
     */
    protected function formatFileSize(int $bytes): string
    {
        if ($bytes <= 0) {
            return '';
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $power = $bytes > 0 ? (int) floor(log($bytes, 1024)) : 0;
        $val = round($bytes / pow(1024, $power), 1);

        return $val . ' ' . ($units[$power] ?? 'B');
    }
}
