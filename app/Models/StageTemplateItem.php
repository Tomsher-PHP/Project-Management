<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StageTemplateItem extends Model
{
    protected $fillable = [
        'stage_template_id',
        'project_stage_id',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'stage_template_id' => 'integer',
            'project_stage_id' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function stageTemplate(): BelongsTo
    {
        return $this->belongsTo(StageTemplate::class, 'stage_template_id');
    }

    public function projectStage(): BelongsTo
    {
        return $this->belongsTo(ProjectStage::class, 'project_stage_id')->withTrashed();
    }
}
