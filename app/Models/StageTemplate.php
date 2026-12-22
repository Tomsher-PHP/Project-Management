<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

class StageTemplate extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'is_default',
        'is_active',
        'added_by',
        'updated_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (StageTemplate $template) {
            if (blank($template->added_by) && Auth::id() !== null) {
                $template->added_by = Auth::id();
            }
        });

        static::updating(function (StageTemplate $template) {
            if (! $template->isDirty('updated_by') && Auth::id() !== null) {
                $template->updated_by = Auth::id();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'name' => 'string',
            'description' => 'string',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'added_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(StageTemplateItem::class, 'stage_template_id')
            ->orderBy('sort_order');
    }

    public function projectStages(): BelongsToMany
    {
        return $this->belongsToMany(
            ProjectStage::class,
            'stage_template_items',
            'stage_template_id',
            'project_stage_id'
        )
            ->withPivot('sort_order')
            ->withTimestamps()
            ->orderBy('stage_template_items.sort_order');
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
