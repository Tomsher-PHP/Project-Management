<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class TicketActivity extends Model
{
    use HasFactory;

    public const ACTION_CREATED = 'created';
    public const ACTION_UPDATED = 'updated';
    public const ACTION_ASSIGNED = 'assigned';
    public const ACTION_REASSIGNED = 'reassigned';
    public const ACTION_UNASSIGNED = 'unassigned';
    public const ACTION_STATUS_CHANGED = 'status_changed';
    public const ACTION_PRIORITY_CHANGED = 'priority_changed';
    public const ACTION_CATEGORY_CHANGED = 'category_changed';
    public const ACTION_CUSTOMER_REPLIED = 'customer_replied';
    public const ACTION_STAFF_REPLIED = 'staff_replied';
    public const ACTION_INTERNAL_NOTE_ADDED = 'internal_note_added';
    public const ACTION_TASK_LINKED = 'task_linked';
    public const ACTION_TASK_UNLINKED = 'task_unlinked';
    public const ACTION_TASK_CREATED = 'task_created';
    public const ACTION_RESOLVED = 'resolved';
    public const ACTION_REOPENED = 'reopened';
    public const ACTION_CLOSED = 'closed';
    public const ACTION_CANCELLED = 'cancelled';

    /**
     * Supported ticket activity actions and their display labels.
     *
     * @var array<string, string>
     */
    public const ACTIONS = [
        self::ACTION_CREATED => 'Created',
        self::ACTION_UPDATED => 'Updated',
        self::ACTION_ASSIGNED => 'Assigned',
        self::ACTION_REASSIGNED => 'Reassigned',
        self::ACTION_UNASSIGNED => 'Unassigned',
        self::ACTION_STATUS_CHANGED => 'Status Changed',
        self::ACTION_PRIORITY_CHANGED => 'Priority Changed',
        self::ACTION_CATEGORY_CHANGED => 'Category Changed',
        self::ACTION_CUSTOMER_REPLIED => 'Customer Replied',
        self::ACTION_STAFF_REPLIED => 'Staff Replied',
        self::ACTION_INTERNAL_NOTE_ADDED => 'Internal Note Added',
        self::ACTION_TASK_LINKED => 'Task Linked',
        self::ACTION_TASK_UNLINKED => 'Task Unlinked',
        self::ACTION_TASK_CREATED => 'Task Created',
        self::ACTION_RESOLVED => 'Resolved',
        self::ACTION_REOPENED => 'Reopened',
        self::ACTION_CLOSED => 'Closed',
        self::ACTION_CANCELLED => 'Cancelled',
    ];

    public const UPDATED_AT = null;

    protected $table = 'ticket_activities';

    protected $fillable = [
        'ticket_id',
        'actor_type',
        'actor_id',
        'action',
        'description',
        'old_values',
        'new_values',
        'meta',
        'is_internal',
        'created_at',
    ];

    protected $attributes = [
        'is_internal' => true,
    ];

    protected function casts(): array
    {
        return [
            'ticket_id' => 'integer',
            'actor_id' => 'integer',
            'old_values' => 'array',
            'new_values' => 'array',
            'meta' => 'array',
            'is_internal' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Retrieve all supported activity actions and their display labels.
     *
     * @return array<string, string>
     */
    public static function actions(): array
    {
        return self::ACTIONS;
    }

    /*----------------Relationships----------------*/

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id')->withTrashed();
    }

    public function actor(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'actor_type', 'actor_id')->withTrashed();
    }

    /*----------------Query Scopes----------------*/

    public function scopePublic(Builder $query): Builder
    {
        return $query->where('ticket_activities.is_internal', false);
    }

    public function scopeInternal(Builder $query): Builder
    {
        return $query->where('ticket_activities.is_internal', true);
    }

    public function scopeOfAction(Builder $query, string $action): Builder
    {
        return $query->where('ticket_activities.action', $action);
    }

    public function scopeChronological(Builder $query): Builder
    {
        return $query->orderBy('ticket_activities.created_at', 'asc')
            ->orderBy('ticket_activities.id', 'asc');
    }
}
