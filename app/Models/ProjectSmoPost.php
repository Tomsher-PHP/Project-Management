<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectSmoPost extends Model
{
    protected $fillable = [
        'project_smo_content_configuration_id', 'project_timeline_id',
        'allocated_content_type_id', 'actual_content_type_id', 'allocated_date', 'scheduled_date',
        'title', 'description', 'is_active', 'prepared_at', 'created_by', 'updated_by',
        'additional_requirement_id', 'smo_status_id', 'allocation_type', 'billing_type', 'workflow_version', 'published_at',
    ];

    protected $casts = [
        'allocated_date' => 'date',
        'scheduled_date' => 'date',
        'is_active' => 'boolean',
        'prepared_at' => 'datetime',
        'published_at' => 'datetime',
        'workflow_version' => 'integer',
    ];

    public function configuration(): BelongsTo
    {
        return $this->belongsTo(ProjectSmoContentConfiguration::class, 'project_smo_content_configuration_id');
    }

    public function additionalRequirement(): BelongsTo
    {
        return $this->belongsTo(ProjectSmoAdditionalRequirement::class, 'additional_requirement_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(SmoStatus::class, 'smo_status_id');
    }

    public function source(): ProjectSmoContentConfiguration|ProjectSmoAdditionalRequirement|null
    {
        return $this->additional_requirement_id ? $this->additionalRequirement : $this->configuration;
    }

    public function statusCode(): string
    {
        return $this->status?->code ?? 'planned';
    }

    public function timeline(): BelongsTo
    {
        return $this->belongsTo(ProjectTimeline::class, 'project_timeline_id');
    }

    public function allocatedContentType(): BelongsTo
    {
        return $this->belongsTo(SmoContentType::class, 'allocated_content_type_id');
    }

    public function actualContentType(): BelongsTo
    {
        return $this->belongsTo(SmoContentType::class, 'actual_content_type_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ProjectSmoPostAttachment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
