<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectSmoAdditionalRequirement extends Model
{
    protected $fillable = ['project_id','project_timeline_id','smo_platform_id','smo_content_type_id',
        'allocation_type','monthly_target','scope','start_month','end_month','schedule_days','last_day','billing_type',
        'reason','is_active','created_by','updated_by'];
    protected $casts = ['start_month'=>'date','end_month'=>'date','schedule_days'=>'array','last_day'=>'boolean',
        'monthly_target'=>'integer','is_active'=>'boolean'];

    public function platform(): BelongsTo { return $this->belongsTo(SmoPlatform::class, 'smo_platform_id'); }
    public function contentType(): BelongsTo { return $this->belongsTo(SmoContentType::class, 'smo_content_type_id'); }
    public function timeline(): BelongsTo { return $this->belongsTo(ProjectTimeline::class, 'project_timeline_id'); }
    public function posts(): HasMany { return $this->hasMany(ProjectSmoPost::class, 'additional_requirement_id'); }
}
