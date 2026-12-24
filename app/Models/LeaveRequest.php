<?php

namespace App\Models;

use App\Models\LeaveChangeRequest;
use App\Traits\Filterable;
use App\Traits\HasFormOptions;
use App\Traits\LogsModelActivity;
use App\Traits\Sortable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Builder;

class LeaveRequest extends Model
{
    use HasFactory, SoftDeletes, Filterable, Sortable, LogsModelActivity, HasFormOptions;
    const STATUS_PENDING = 'pending';

    protected $fillable = [
        'user_id',
        'leave_type_id',
        'assigned_to',
        'type',
        'half_day_type',
        'requested_from_date',
        'requested_to_date',
        'duration',
        'return_to_work_date',
        'reason',
        'status',
        'approver_comment',
        'approved_by',
        'notified_by',
        'approved_from_date',
        'approved_to_date',
        'approved_duration',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
        'submitted_at',
        'sort_order',
        'is_system',
        'is_active',
        'paid_days',
        'unpaid_days',
        'added_by',
    ];

    protected $casts = [
        'assigned_to' => 'array',
        'requested_from_date' => 'date',
        'requested_to_date' => 'date',
        'approved_from_date' => 'date',
        'approved_to_date' => 'date',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'duration' => 'decimal:2',
        'approved_duration' => 'decimal:2',
        'return_to_work_date' => 'date',
        'paid_days' => 'decimal:2',
        'unpaid_days' => 'decimal:2',
        'is_system' => 'boolean',
        'is_active' => 'boolean',
        'half_day_type' => 'string',
        'added_by' => 'integer',
        'notified_by' => 'array',
    ];


    /**
     * Employee for whom the leave request was created.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'user_id'
        );
    }

    /**
     * Leave type.
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(
            LeaveType::class,
            'leave_type_id'
        );
    }

    /**
     * User who approved the leave request.
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'approved_by'
        );
    }

    /**
     * User who rejected the leave request.
     */
    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'rejected_by'
        );
    }

    /**
     * User who cancelled the leave request.
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'cancelled_by'
        );
    }

    /**
     * User who created/added the leave request.
     *
     * This is particularly important for requests created
     * through "Mark Attendance".
     *
     * Example:
     *
     * user_id  = employee
     * added_by = manager/admin who created it
     */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'added_by'
        );
    }

    /**
     * Multiple users who can approve this leave request.
     */
    public function approvers(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'leave_request_approvers',
            'leave_request_id',
            'approver_id'
        )
            ->withPivot([
                'sort_order',
                'status',
                'acted_at',
            ])
            ->withTimestamps();
    }

    /**
     * Attendance records associated with this leave request.
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(
            Attendance::class,
            'leave_request_id'
        );
    }

    /**
     * History records for this leave request.
     *
     * Used to track:
     *
     * - created
     * - updated
     * - approved
     * - rejected
     * - cancelled
     * - date changes
     * - other leave changes
     */
    public function histories(): HasMany
    {
        return $this->hasMany(
            LeaveRequestHistory::class,
            'leave_request_id'
        )->latest();
    }

    /**
     * Attachments associated with this leave request.
     *
     * AttachmentService will store:
     *
     * link_id   = leave_requests.id
     * link_type = LeaveRequest::class
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(
            Attachment::class,
            'link'
        );
    }

    /**
     * Leave change requests for this leave request.
     */
    public function changeRequests()
    {
        return $this->hasMany(LeaveChangeRequest::class);
    }

    /**
     * Leave cancellation requests for this leave request.
     */
    public function cancellationRequests()
    {
        return $this->hasMany(
            \App\Models\LeaveCancellationRequest::class,
            'leave_request_id'
        );
    }

    /**
     * Add a user to the leave acknowledgement list.
     *
     * @param int $userId
     * @return void
     */
    public function addNotifiedUser(int $userId): void
    {
        $notifiedBy = array_map(
            'intval',
            $this->notified_by ?? []
        );

        if (!in_array($userId, $notifiedBy, true)) {
            $notifiedBy[] = $userId;
        }

        $this->notified_by = array_values($notifiedBy);
    }

    /**
     * Filter leave requests assigned to the given user.
     */
    public function scopeAssignedToUser(Builder $query, int $userId): Builder
    {
        return $query->where(function (Builder $query) use ($userId) {
            $query->whereJsonContains('assigned_to', $userId)
                ->orWhereJsonContains('assigned_to', (string) $userId)

                // Support assigned users stored as objects.
                ->orWhereJsonContains('assigned_to', [
                    ['id' => $userId],
                ])
                ->orWhereJsonContains('assigned_to', [
                    ['id' => (string) $userId],
                ])
                ->orWhereJsonContains('assigned_to', [
                    ['user_id' => $userId],
                ])
                ->orWhereJsonContains('assigned_to', [
                    ['user_id' => (string) $userId],
                ]);
        });
    }

    /**
     * Get leave requests awaiting acknowledgement
     * from the specified user.
     */
    public function scopeAwaitingAcknowledgement(Builder $query, int $userId): Builder
    {
        return $query

            // Statuses requiring acknowledgement.
            ->whereIn('status', [
                'approved',
                'rejected',
                'cancelled',
            ])

            // Applicant does not need to acknowledge.
            ->where('user_id', '!=', $userId)

            // User must be an assigned approver.
            ->assignedToUser($userId)

            // Exclude the user who performed the decision.
            ->where(function (Builder $query) use ($userId) {

                // Approved by another user.
                $query->where(function (Builder $approvedQuery) use ($userId) {
                    $approvedQuery
                        ->where('status', 'approved')
                        ->where(function (Builder $actorQuery) use ($userId) {
                            $actorQuery
                                ->whereNull('approved_by')
                                ->orWhere('approved_by', '!=', $userId);
                        });
                });

                // Rejected by another user.
                $query->orWhere(function (Builder $rejectedQuery) use ($userId) {
                    $rejectedQuery
                        ->where('status', 'rejected')
                        ->where(function (Builder $actorQuery) use ($userId) {
                            $actorQuery
                                ->whereNull('rejected_by')
                                ->orWhere('rejected_by', '!=', $userId);
                        });
                });

                // Cancelled by another user.
                $query->orWhere(function (Builder $cancelledQuery) use ($userId) {
                    $cancelledQuery
                        ->where('status', 'cancelled')
                        ->where(function (Builder $actorQuery) use ($userId) {
                            $actorQuery
                                ->whereNull('cancelled_by')
                                ->orWhere('cancelled_by', '!=', $userId);
                        });
                });
            })

            // User has not acknowledged the current decision.
            ->where(function (Builder $query) use ($userId) {
                $query->whereNull('notified_by')
                    ->orWhere(function (Builder $query) use ($userId) {
                        $query
                            ->whereJsonDoesntContain('notified_by', $userId)
                            ->whereJsonDoesntContain('notified_by', (string) $userId);
                    });
            });
    }

    /**
     * Get pending leave requests and pending acknowledgements
     * for the specified user.
     */
    public function scopePendingForUser(Builder $query, User $user): Builder
    {
        $userId = (int) $user->id;

        return $query->where(function (Builder $query) use ($user, $userId) {

            /*
            |--------------------------------------------------------------------------
            | Pending Leave Requests
            |--------------------------------------------------------------------------
            */

            $query->where(function (Builder $pendingQuery) use ($user, $userId) {

                $pendingQuery->where(
                    'status',
                    self::STATUS_PENDING
                );

                if (! $user->is_super_admin) {
                    $pendingQuery->where(function (Builder $query) use ($userId) {

                        $query->where('user_id', $userId)
                            ->orWhere(function (Builder $assignedQuery) use ($userId) {
                                $assignedQuery->assignedToUser($userId);
                            });
                    });
                }
            });

            /*
            |--------------------------------------------------------------------------
            | Pending Acknowledgements
            |--------------------------------------------------------------------------
            */

            $query->orWhere(function (Builder $acknowledgementQuery) use ($userId) {

                $acknowledgementQuery
                    ->awaitingAcknowledgement($userId);
            });
        });
    }
}
