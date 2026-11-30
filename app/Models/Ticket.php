<?php

namespace App\Models;

use App\Traits\Filterable;
use App\Traits\Sortable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ticket extends Model
{
    use HasFactory, SoftDeletes, Filterable, Sortable;

    public const PRIORITY_LOW = 'low';
    public const PRIORITY_MEDIUM = 'medium';
    public const PRIORITY_HIGH = 'high';
    public const PRIORITY_URGENT = 'urgent';

    public const DEFAULT_PRIORITY = self::PRIORITY_MEDIUM;

    /**
     * Supported ticket priorities with display labels and styling metadata
     * aligned with config/project_constants.php task_priorities.
     *
     * @var array<string, array<string, string>>
     */
    public const PRIORITIES = [
        self::PRIORITY_LOW => [
            'label' => 'Low',
            'color' => 'green',
            'bg_class' => 'bg-success-400',
            'bg_text' => 'text-white',
            'text_class' => 'text-success-400',
        ],
        self::PRIORITY_MEDIUM => [
            'label' => 'Medium',
            'color' => 'blue',
            'bg_class' => 'bg-primary',
            'bg_text' => 'text-white',
            'text_class' => 'text-blue-500',
        ],
        self::PRIORITY_HIGH => [
            'label' => 'High',
            'color' => 'orange',
            'bg_class' => 'bg-orange',
            'bg_text' => 'text-white',
            'text_class' => 'text-warning-300',
        ],
        self::PRIORITY_URGENT => [
            'label' => 'Urgent',
            'color' => 'red',
            'bg_class' => 'bg-error-300',
            'bg_text' => 'text-white',
            'text_class' => 'text-error-300',
        ],
    ];

    protected $table = 'tickets';

    /**
     * System-managed fields (ticket_number, customer_id, project_id, created_by_*,
     * is_read, read_at, and activity/lifecycle timestamps) are intentionally
     * excluded from mass assignment and controlled by the service layer.
     */
    protected $fillable = [
        'category_id',
        'status_id',
        'subject',
        'description',
        'priority',
        'assigned_to',
    ];

    protected $attributes = [
        'priority' => self::DEFAULT_PRIORITY,
        'is_read' => false,
    ];

    protected $searchable = [
        'ticket_number',
        'subject',
    ];

    protected $sortable = [
        'ticket_number',
        'subject',
        'priority',
        'created_at',
        'updated_at',
        'last_public_activity_at',
        'last_internal_activity_at',
    ];

    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'project_id' => 'integer',
            'category_id' => 'integer',
            'status_id' => 'integer',
            'assigned_to' => 'integer',
            'created_by_id' => 'integer',
            'is_read' => 'boolean',
            'read_at' => 'datetime',
            'first_staff_response_at' => 'datetime',
            'last_customer_reply_at' => 'datetime',
            'last_staff_reply_at' => 'datetime',
            'last_public_activity_at' => 'datetime',
            'last_internal_activity_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Retrieve all supported ticket priorities and their metadata.
     *
     * @return array<string, array<string, string>>
     */
    public static function priorities(): array
    {
        return self::PRIORITIES;
    }

    /**
     * Retrieve supported ticket priorities as value => label pairs.
     *
     * @return array<string, string>
     */
    public static function priorityLabels(): array
    {
        return array_map(
            static fn (array $meta): string => $meta['label'],
            self::PRIORITIES
        );
    }

    public function getPriorityLabelAttribute(): string
    {
        return self::PRIORITIES[$this->priority]['label'] ?? ucfirst((string) $this->priority);
    }

    /**
     * @return array<string, string>
     */
    public function getPriorityMetaAttribute(): array
    {
        return self::PRIORITIES[$this->priority] ?? self::PRIORITIES[self::DEFAULT_PRIORITY];
    }

    /*----------------Relationships----------------*/

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id')->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id')->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class, 'category_id')->withTrashed();
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(TicketStatus::class, 'status_id')->withTrashed();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'created_by_type', 'created_by_id')->withTrashed();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class, 'ticket_id');
    }

    public function publicMessages(): HasMany
    {
        return $this->hasMany(TicketMessage::class, 'ticket_id')->public();
    }

    public function internalNotes(): HasMany
    {
        return $this->hasMany(TicketMessage::class, 'ticket_id')->internal();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(TicketActivity::class, 'ticket_id');
    }

    public function publicActivities(): HasMany
    {
        return $this->hasMany(TicketActivity::class, 'ticket_id')->public();
    }

    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'ticket_tasks', 'ticket_id', 'task_id')
            ->using(TicketTask::class)
            ->withPivot(['id', 'linked_by', 'created_at'])
            ->withTrashed();
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'link', 'link_type', 'link_id');
    }

    /*----------------Query Scopes----------------*/

    public function scopeForCustomer(Builder $query, Customer|int $customer): Builder
    {
        $customerId = $customer instanceof Customer ? $customer->getKey() : $customer;

        return $query->where('tickets.customer_id', $customerId);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active || $user->delete_status || $user->trashed()) {
            return $query->whereRaw('1 = 0');
        }

        // Exclude system project tickets and soft-deleted projects from standard internal access.
        $query->whereHas('project', function (Builder $projectQuery) {
            $projectQuery->where('projects.is_system', false);
        });

        if ($user->is_super_admin) {
            return $query;
        }

        if (! $user->can('ticket.view')) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->can('project.view_all_projects')) {
            return $query;
        }

        return $query->where(function (Builder $accessQuery) use ($user) {
            $accessQuery
                ->whereHas('project.activeMembers', function (Builder $memberQuery) use ($user) {
                    $memberQuery->where('users.id', $user->id);
                })
                ->orWhere(function (Builder $assignedQuery) use ($user) {
                    $assignedQuery->where('tickets.assigned_to', $user->id)
                        ->whereHas('project.activeMembers', function (Builder $memberQuery) use ($user) {
                            $memberQuery->where('users.id', $user->id);
                        });
                });
        });
    }

    public function scopeForProject(Builder $query, Project|int $project): Builder
    {
        $projectId = $project instanceof Project ? $project->getKey() : $project;

        return $query->where('tickets.project_id', $projectId);
    }

    public function scopeAssignedTo(Builder $query, User|int $user): Builder
    {
        $userId = $user instanceof User ? $user->getKey() : $user;

        return $query->where('tickets.assigned_to', $userId);
    }

    public function scopeUnassigned(Builder $query): Builder
    {
        return $query->whereNull('tickets.assigned_to');
    }

    public function scopeOfPriority(Builder $query, string $priority): Builder
    {
        return $query->where('tickets.priority', $priority);
    }

    public function scopeOfStatusType(Builder $query, string $type): Builder
    {
        return $query->whereHas('status', function (Builder $statusQuery) use ($type) {
            $statusQuery->withTrashed()->where('type', $type);
        });
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->where('tickets.is_read', false);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->ofStatusType(TicketStatus::TYPE_OPEN);
    }

    public function scopeResolved(Builder $query): Builder
    {
        return $query->ofStatusType(TicketStatus::TYPE_RESOLVED);
    }

    public function scopeClosed(Builder $query): Builder
    {
        return $query->ofStatusType(TicketStatus::TYPE_CLOSED);
    }

    public function scopeCancelled(Builder $query): Builder
    {
        return $query->ofStatusType(TicketStatus::TYPE_CANCELLED);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereHas('status', function (Builder $statusQuery) {
            $statusQuery->withTrashed()->whereIn('type', [
                TicketStatus::TYPE_OPEN,
                TicketStatus::TYPE_IN_PROGRESS,
                TicketStatus::TYPE_AWAITING_CUSTOMER,
                TicketStatus::TYPE_ON_HOLD,
            ]);
        });
    }
}
