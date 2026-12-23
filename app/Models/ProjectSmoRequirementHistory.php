<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectSmoRequirementHistory extends Model
{
    protected $fillable = ['project_id','project_timeline_id','subject_type','subject_id','action',
        'before_values','after_values','reason','actor_id','actor_name'];
    protected $casts = ['before_values'=>'array','after_values'=>'array'];
}
