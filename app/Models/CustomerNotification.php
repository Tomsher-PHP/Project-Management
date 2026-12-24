<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CustomerNotification extends Model
{
    public const TYPE_TICKET_CREATED = 'ticket.created';
    public const TYPE_TICKET_REPLY = 'ticket.reply';
    public const TYPE_TICKET_STATUS_CHANGED = 'ticket.status_changed';
    public const TYPE_TICKET_REOPENED = 'ticket.reopened';
    public const TYPE_PROJECT_PUBLISHED = 'project.published';
    public const TYPE_PROJECT_STATUS_CHANGED = 'project.status_changed';
    public const TYPE_PROJECT_STAGE_CHANGED = 'project.stage_changed';

    public const TYPES = [
        self::TYPE_TICKET_CREATED,
        self::TYPE_TICKET_REPLY,
        self::TYPE_TICKET_STATUS_CHANGED,
        self::TYPE_TICKET_REOPENED,
        self::TYPE_PROJECT_PUBLISHED,
        self::TYPE_PROJECT_STATUS_CHANGED,
        self::TYPE_PROJECT_STAGE_CHANGED,
    ];

    protected $fillable = [
        'customer_id',
        'type',
        'title',
        'message',
        'data',
        'reference_type',
        'reference_id',
        'action_url',
        'dedupe_key',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'reference_id' => 'integer',
            'data' => 'array',
            'read_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'reference_type', 'reference_id');
    }

    public function scopeForCustomer(Builder $query, Customer|int $customer): Builder
    {
        $customerId = $customer instanceof Customer ? $customer->getKey() : $customer;

        return $query->where('customer_id', $customerId);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function scopeRead(Builder $query): Builder
    {
        return $query->whereNotNull('read_at');
    }
}
