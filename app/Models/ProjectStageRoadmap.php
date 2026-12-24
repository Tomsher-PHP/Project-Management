<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectStageRoadmap extends Model
{
    protected $table = 'project_stage_roadmaps';

    protected $fillable = [
        'project_id',
        'project_stage_id',
        'stage_name',
        'stage_color',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'project_stage_id' => 'integer',
            'stage_name' => 'string',
            'stage_color' => 'string',
            'sort_order' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function projectStage(): BelongsTo
    {
        return $this->belongsTo(ProjectStage::class, 'project_stage_id')->withTrashed();
    }
}
