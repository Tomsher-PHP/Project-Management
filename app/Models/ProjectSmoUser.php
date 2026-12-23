<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectSmoUser extends Model
{
    protected $fillable = ['project_smo_setting_id', 'user_id', 'role'];

    public function setting(): BelongsTo {
        return $this->belongsTo(ProjectSmoSetting::class, 'project_smo_setting_id');
    }

    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }
}
