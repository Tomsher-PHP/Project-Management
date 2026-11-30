<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TicketMessage extends Model
{
    use HasFactory, SoftDeletes;

    public const TYPE_CUSTOMER_REPLY = 'customer_reply';
    public const TYPE_STAFF_REPLY = 'staff_reply';
    public const TYPE_INTERNAL_NOTE = 'internal_note';

    /**
     * Supported ticket message types and their display labels.
     *
     * @var array<string, string>
     */
    public const TYPES = [
        self::TYPE_CUSTOMER_REPLY => 'Customer Reply',
        self::TYPE_STAFF_REPLY => 'Staff Reply',
        self::TYPE_INTERNAL_NOTE => 'Internal Note',
    ];

    protected $table = 'ticket_messages';

    /**
     * Read-tracking columns (is_read, read_at) are controlled explicitly by the service layer.
     */
    protected $fillable = [
        'ticket_id',
        'author_type',
        'author_id',
        'message_type',
        'body',
        'is_internal',
    ];

    protected $attributes = [
        'is_internal' => false,
        'is_read' => false,
    ];

    protected function casts(): array
    {
        return [
            'ticket_id' => 'integer',
            'author_id' => 'integer',
            'is_internal' => 'boolean',
            'is_read' => 'boolean',
            'read_at' => 'datetime',
        ];
    }

    /**
     * Retrieve all supported message types and their display labels.
     *
     * @return array<string, string>
     */
    public static function types(): array
    {
        return self::TYPES;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->message_type] ?? ucfirst(str_replace('_', ' ', (string) $this->message_type));
    }

    /*----------------Relationships----------------*/

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id')->withTrashed();
    }

    public function author(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'author_type', 'author_id')->withTrashed();
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'link', 'link_type', 'link_id');
    }

    /*----------------Query Scopes----------------*/

    public function scopePublic(Builder $query): Builder
    {
        return $query->where('ticket_messages.is_internal', false);
    }

    public function scopeInternal(Builder $query): Builder
    {
        return $query->where('ticket_messages.is_internal', true);
    }

    public function scopeCustomerReplies(Builder $query): Builder
    {
        return $query->where('ticket_messages.message_type', self::TYPE_CUSTOMER_REPLY);
    }

    public function scopeStaffReplies(Builder $query): Builder
    {
        return $query->where('ticket_messages.message_type', self::TYPE_STAFF_REPLY)
            ->where('ticket_messages.is_internal', false);
    }

    public function scopeInternalNotes(Builder $query): Builder
    {
        return $query->where('ticket_messages.message_type', self::TYPE_INTERNAL_NOTE)
            ->where('ticket_messages.is_internal', true);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->where('ticket_messages.is_internal', false)
            ->where('ticket_messages.is_read', false);
    }

    public function scopeRead(Builder $query): Builder
    {
        return $query->where('ticket_messages.is_internal', false)
            ->where('ticket_messages.is_read', true);
    }

    public function scopeChronological(Builder $query): Builder
    {
        return $query->orderBy('ticket_messages.created_at', 'asc')
            ->orderBy('ticket_messages.id', 'asc');
    }
}
