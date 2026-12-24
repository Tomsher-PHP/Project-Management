<?php

namespace App\Models;

use App\Traits\Filterable;
use App\Traits\HasFormOptions;
use App\Traits\LogsModelActivity;
use App\Traits\Sortable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

class Project extends Model
{
    use HasFactory, SoftDeletes, Filterable, Sortable, LogsModelActivity, HasFormOptions;

    public const CAT_SCOPEFILES = "scope_files";
    public const CAT_EXTERNAL_SCOPEFILES = "external_scope_files";
    public const CAT_PROJECTNOTE = "project_note";

    protected $fillable = [
        'parent_project_id',
        'project_code',
        'name',
        'customer_id',
        'project_flow',
        'priority',
        'status_id',
        'project_stage_id',
        'stage_template_id',
        'stage_template_name',
        'start_date',
        'end_date',
        'customer_end_date',
        'estimated_time_seconds',
        'customer_estimate_seconds',
        'default_task_estimate_seconds',
        'domain',
        'project_category_ids',
        'external_comment',
        'default_billable',
        'is_public',
        'is_active',
        'sales_person_id',
        'added_by',
        'updated_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'customer_end_date' => 'date',
        'estimated_time_seconds' => 'integer',
        'customer_estimate_seconds' => 'integer',
        'default_task_estimate_seconds' => 'integer',
        'project_category_ids' => 'array',
        'stage_template_id' => 'integer',
        'stage_template_name' => 'string',
        'default_billable' => 'boolean',
        'is_public' => 'boolean',
        'added_by' => 'integer',
        'updated_by' => 'integer',
        'is_active' => 'boolean',
    ];

    protected $sortable = [
        'name',
        'customer.name',
        'start_date',
        'end_date',
        'customer_end_date',
        'deleted_at',
    ];

    protected $searchable = ['name', 'project_code'];

    public static function booted()
    {
        static::creating(function ($model) {
            if (blank($model->added_by)) {
                $model->added_by = Auth::id();
            }
        });

        static::updating(function ($model) {
            if (! $model->isDirty('updated_by') && Auth::id() !== null) {
                $model->updated_by = Auth::id();
            }
        });
    }

    public static function generateProjectCode()
    {
        $lastProject = self::withTrashed()->orderBy('id', 'desc')->first();
        $lastProjectCode = $lastProject ? $lastProject->project_code : 'PRJ00000';
        $lastNumber = (int) substr($lastProjectCode, 3);
        $newNumber = $lastNumber + 1;

        do {
            $candidate = 'PRJ' . str_pad($newNumber, 5, '0', STR_PAD_LEFT);
            $exists = self::withTrashed()->where('project_code', $candidate)->exists();
            if ($exists) {
                $newNumber++;
            }
        } while ($exists);

        return $candidate;
    }

    public function scopeForCustomer(Builder $query, Customer|int $customer): Builder
    {
        $customerId = $customer instanceof Customer ? $customer->getKey() : $customer;

        return $query
            ->whereNotNull('projects.customer_id')
            ->where('projects.customer_id', $customerId)
            ->where('projects.is_system', false)
            ->where('projects.is_active', true)
            ->where('projects.is_public', true);
    }

    public function scopeAccessibleBy($query, $user, bool $includeSystem = false)
    {
        if (! $includeSystem) {
            // Skip misc projects
            $query->where('projects.is_system', false);
        }

        // Superadmin or view all projects permission
        if ($user->is_super_admin || $user->can('project.view_all_projects')) {
            return $query;
        }

        // Creator or member (plus system projects when explicitly included)
        return $query->where(function ($q) use ($user, $includeSystem) {
            if ($includeSystem) {
                $q->orWhere('projects.is_system', true);
            }

            $q->orWhere('added_by', $user->id)
                ->orWhereHas('members', function ($q) use ($user) {
                    $q->where('users.id', $user->id);
                });
        });
    }

    public function parentProject()
    {
        return $this->belongsTo(Project::class, 'parent_project_id')->withTrashed();
    }

    public function reworkProjects()
    {
        return $this->hasMany(Project::class, 'parent_project_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function projectStatus()
    {
        return $this->belongsTo(ProjectStatus::class, 'status_id')->withTrashed();
    }

    public function projectStage()
    {
        return $this->belongsTo(ProjectStage::class)->withTrashed();
    }

    public function stageTemplate()
    {
        return $this->belongsTo(StageTemplate::class, 'stage_template_id')->withTrashed();
    }

    public function stageRoadmaps()
    {
        return $this->hasMany(ProjectStageRoadmap::class, 'project_id')
            ->orderBy('sort_order');
    }

    public function salesPerson()
    {
        return $this->belongsTo(User::class, 'sales_person_id');
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function technologies()
    {
        return $this->belongsToMany(Technology::class, 'project_technology')->withTrashed();
    }

    public function serviceTypes()
    {
        return $this->belongsToMany(
            ServiceType::class,
            'project_service_types'
        )->withTimestamps()->withTrashed();
    }

    public function hasSmoService(): bool
    {
        return $this->serviceTypes()
            ->whereHas('serviceGroup', function (Builder $query) {
                $query->where('name', 'SMO');
            })
            ->exists();
    }

    /**
     * Get service types available for editing this project.
     * Returns all active service types, plus any soft-deleted or inactive service types
     * that are currently assigned to this project.
     *
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getAvailableServiceTypes()
    {
        $chosenIds = $this->relationLoaded('serviceTypes')
            ? $this->serviceTypes->pluck('id')
            : $this->serviceTypes()->pluck('service_types.id');

        return ServiceType::forForm($chosenIds, ['order_by' => 'sort_order'])->with('serviceGroup')->get();
    }

    public function statusHistories()
    {
        return $this->hasMany(ProjectStatusHistory::class)->orderBy('added_at', 'desc');
    }

    public function stageHistories()
    {
        return $this->hasMany(ProjectStageHistory::class)->orderBy('added_at', 'desc');
    }

    public function projectPayments()
    {
        return $this->hasMany(ProjectPayment::class)->orderByDesc('id');
    }

    public function comments()
    {
        return $this->hasMany(ProjectComment::class)->orderBy('created_at', 'desc');
    }

    public function projectNotes()
    {
        return $this->hasMany(ProjectNote::class)->orderBy('created_at', 'desc');
    }

    public function projectMilestones()
    {
        return $this->hasMany(ProjectMilestone::class)->orderForDisplay();
    }

    public function projectSprints()
    {
        return $this->hasMany(ProjectSprint::class)->orderForDisplay();
    }

    public function tasks()
    {
        return $this->hasMany(Task::class)->orderBy('sort_order');
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class, 'project_id');
    }

    public function projectChecklists()
    {
        return $this->hasMany(ProjectChecklist::class)->orderBy('id');
    }

    public function latestStatusHistory()
    {
        return $this->hasOne(ProjectStatusHistory::class)->latestOfMany();
    }

    public function getEstimatedTimeHoursAttribute()
    {
        return $this->estimated_time_seconds ? $this->estimated_time_seconds / 3600 : null;
    }

    public function setEstimatedTimeHoursAttribute($value)
    {
        $this->attributes['estimated_time_seconds'] = $value ? (int) ($value * 3600) : null;
    }

    public function getCustomerEstimateHoursAttribute()
    {
        return $this->customer_estimate_seconds ? $this->customer_estimate_seconds / 3600 : null;
    }

    public function setCustomerEstimateHoursAttribute($value)
    {
        $this->attributes['customer_estimate_seconds'] = $value ? (int) ($value * 3600) : null;
    }

    public function getIsAgileAttribute()
    {
        return $this->project_flow === 'agile';
    }

    public function getIsLinearAttribute()
    {
        return $this->project_flow === 'linear';
    }

    public function getIsSimpleAttribute()
    {
        return $this->is_linear;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeCompleted($query)
    {
        return $query->whereHas('projectStatus', function ($q) {
            $q->where('is_completed', true)
                ->where('type', ProjectStatus::TYPE_COMPLETED);
        });
    }

    public function scopeEligibleParentOptions($query, ?int $excludeProjectId = null, ?int $selectedParentProjectId = null)
    {
        return $query
            ->withTrashed()
            ->when($excludeProjectId, fn($q) => $q->whereKeyNot($excludeProjectId))
            ->where(function ($q) use ($selectedParentProjectId) {
                $q->where(function ($eligibleQuery) {
                    $eligibleQuery->completed()
                        ->whereNull('deleted_at');
                });

                if ($selectedParentProjectId) {
                    $q->orWhere('id', $selectedParentProjectId);
                }
            })
            ->orderBy('name')
            ->orderBy('project_code');
    }

    public function scopeArchived($query)
    {
        return $query->whereHas('projectStatus', function ($q) {
            $q->where('type', ProjectStatus::TYPE_ARCHIVED);
        });
    }

    public function scopeInProgress($query)
    {
        return $query->whereHas('projectStatus', function ($q) {
            $q->where('is_completed', false)
                ->where('type', ProjectStatus::TYPE_IN_PROGRESS);
        });
    }

    public function scopeOpen($query)
    {
        return $query->whereHas('projectStatus', function ($q) {
            $q->where('is_completed', false)
                ->where('type', ProjectStatus::TYPE_OPEN);
        });
    }


    /*----------------Attachments----------------*/

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'link', 'link_type', 'link_id');
    }

    public function scopeFiles()
    {
        return $this->attachments()->where('category', self::CAT_SCOPEFILES);
    }

    public function externalScopeFiles()
    {
        return $this->attachments()->where('category', self::CAT_EXTERNAL_SCOPEFILES);
    }

    /*----------------Members relationship----------------*/


    // All members, including removed
    public function membersAll()
    {
        return $this->belongsToMany(User::class, 'project_members')
            ->withPivot(['project_role', 'is_active', 'removed_at', 'removed_by']);
    }

    // Only active members (default)
    public function members()
    {
        return $this->membersAll()
            ->whereNull('removed_at');
    }

    public function activeMembers()
    {
        return $this->membersAll()
            ->whereNull('removed_at')
            ->wherePivot('is_active', true);
    }

    public function inactiveMembers()
    {
        return $this->membersAll()
            ->whereNull('removed_at')
            ->wherePivot('is_active', false);
    }

    public function removedMembers()
    {
        return $this->membersAll()
            ->whereNotNull('removed_at');
    }

    public function hasActiveMember($user): bool
    {
        if (! $user) {
            return false;
        }

        $userId = $user instanceof User ? $user->id : (int) $user;

        if ($this->relationLoaded('activeMembers')) {
            return $this->activeMembers->contains(function (User $member) use ($userId) {
                return (int) $member->id === $userId && (bool) $member->is_active;
            });
        }

        return $this->activeMembers()
            ->where('users.id', $userId)
            ->where('users.is_active', true)
            ->exists();
    }

    public function teamLeader()
    {
        return $this->hasOneThrough(
            User::class,
            ProjectMember::class,
            'project_id',
            'id',
            'id',
            'user_id'
        )
            ->where('project_members.project_role', 'team_leader')
            ->where('project_members.is_active', true)
            ->whereNull('project_members.removed_at');
    }

    public function getProjectCategoriesAttribute()
    {
        if (empty($this->project_category_ids)) {
            return collect();
        }

        return ProjectCategory::whereIn('id', $this->project_category_ids)->get();
    }

    public function getCategoriesAttribute()
    {
        return $this->project_categories;
    }

    public function meetings()
    {
        return $this->hasMany(Meeting::class, 'project_id');
    }

    public function trackings()
    {
        return $this->hasMany(ProjectTracking::class);
    }

    public function hostingRecords()
    {
        return $this->hasMany(ProjectHostingRecord::class);
    }

    public function notificationPreferences()
    {
        return $this->hasMany(ProjectNotificationPreference::class);
    }

    public function projectTimelines()
    {
        return $this->hasMany(ProjectTimeline::class)->orderBy('sort_order');
    }

    public function timelineHistories()
    {
        return $this->hasManyThrough(
            ProjectTimelineStatusHistory::class,
            ProjectTimeline::class,
            'project_id',
            'project_timeline_id',
            'id',
            'id'
        )->orderBy('project_timeline_status_histories.added_at', 'desc');
    }

    public function getDisplayTimelineAttribute()
    {
        $timelines = $this->projectTimelines;

        if ($timelines->isEmpty()) {
            return null;
        }

        if ($timelines->count() === 1) {
            return $timelines->first();
        }

        $active = $timelines->firstWhere('status', ProjectTimeline::STATUS_ACTIVE);
        if ($active) {
            return $active;
        }

        $lastCompleted = $timelines->where('status', ProjectTimeline::STATUS_COMPLETED)->last();
        if ($lastCompleted) {
            return $lastCompleted;
        }

        $lastNonCancelled = $timelines->where('status', '!=', ProjectTimeline::STATUS_CANCELLED)->last();
        if ($lastNonCancelled) {
            return $lastNonCancelled;
        }

        return null;
    }

    /*----------------Activity Log Customization----------------*/

    // Never show these fields in activity log details.
    protected array $activityLogExceptAttributes = [
        'added_by',
        'updated_by',
        'actual_time_seconds',
    ];

    // For activity log attribute labels
    public function getActivityAttributeLabels(): array
    {
        return [
            'customer_id' => 'Customer',
            'project_flow' => 'Project Flow',
            'status_id' => 'Status',
            'project_stage_id' => 'Project Stage',
            'project_category_ids' => 'Project Categories',
            'sales_person_id' => 'Sales Person',
            'default_task_estimate_seconds' => 'Default Task Estimate',
            'estimated_time_seconds' => 'Estimated Time',
            'customer_estimate_seconds' => 'Customer Estimate Time',
            'default_billable' => 'Default Billable',
            'is_public' => 'Public Visibility',
            'is_active' => 'Active',
        ];
    }

    // For activity log attribute value display
    public function getActivityAttributeDisplayValue(string $attribute, mixed $value): mixed
    {
        return match ($attribute) {
            'status_id' => ProjectStatus::find($value)?->name ?? $value,
            'project_stage_id' => ProjectStage::find($value)?->name ?? $value,
            'project_category_ids' => is_array($value) && ! empty($value)
                ? ProjectCategory::whereIn('id', $value)->pluck('name')->implode(', ')
                : 'None',
            'sales_person_id' => User::find($value)?->name ?? $value,
            'customer_id' => Customer::find($value)?->name ?? $value,
            'default_billable' => $value ? 'Yes' : 'No',
            'is_public' => $value ? 'Yes' : 'No',
            'is_active' => $value ? 'Active' : 'Inactive',
            'estimated_time_seconds' => $this->secondsToReadable($value),
            'customer_estimate_seconds' => $this->secondsToReadable($value),
            'default_task_estimate_seconds' => $this->secondsToReadable($value),
            default => $value,
        };
    }

    public function smoSetting()
    {
        return $this->hasOne(ProjectSmoSetting::class);
    }

    public function smoContentConfigurations()
    {
        return $this->hasMany(ProjectSmoContentConfiguration::class);
    }
}
