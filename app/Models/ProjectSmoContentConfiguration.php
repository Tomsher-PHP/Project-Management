<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class ProjectSmoContentConfiguration extends Model
{
    protected $fillable = ['project_id', 'smo_content_type_id', 'smo_platform_id', 'monthly_target', 'schedule_type', 'schedule_rules', 'is_active'];
    protected $casts = ['monthly_target' => 'integer', 'schedule_rules' => 'array', 'is_active' => 'boolean'];
    public function posts(): HasMany { return $this->hasMany(ProjectSmoPost::class); }
    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function contentType(): BelongsTo { return $this->belongsTo(SmoContentType::class, 'smo_content_type_id'); }
    public function platform(): BelongsTo { return $this->belongsTo(SmoPlatform::class, 'smo_platform_id'); }
}
