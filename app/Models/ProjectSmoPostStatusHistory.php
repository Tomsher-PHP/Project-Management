<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectSmoPostStatusHistory extends Model
{
    protected $fillable = ['project_id','project_timeline_id','post_id','post_reference','post_title','platform_name',
        'content_type_name','allocated_date','from_code','from_name','to_code','to_name','action','remarks','actor_id','actor_name'];
    protected $casts = ['allocated_date'=>'date'];
}
