<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectSmoSetting extends Model
{
    protected $fillable = ['project_id', 'is_enabled'];
    protected $casts = ['is_enabled' => 'boolean'];

    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function assignedUsers(): HasMany { return $this->hasMany(ProjectSmoUser::class); }
    public function postingUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_smo_users', 'project_smo_setting_id', 'user_id')
            ->withPivotValue('role', 'posting')->withTimestamps();
    }
    public function verificationUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_smo_users', 'project_smo_setting_id', 'user_id')
            ->withPivotValue('role', 'verification')->withTimestamps();
    }
}
