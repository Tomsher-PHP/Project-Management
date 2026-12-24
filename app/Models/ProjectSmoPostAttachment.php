<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectSmoPostAttachment extends Model
{
    protected $fillable = ['disk', 'path', 'original_name', 'mime_type', 'size'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(ProjectSmoPost::class, 'project_smo_post_id');
    }
}
