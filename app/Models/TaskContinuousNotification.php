<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskContinuousNotification extends Model
{
    public const TYPE_CONTINUOUS_RUNNING_ALERT = 'task_continuous_running_alert';

    protected $fillable = [
        'user_id',
        'notification_type',
        'session_key',
        'session_started_at',
        'task_id',
        'task_time_log_id',
        'continuous_seconds',
        'threshold_minutes',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'session_started_at' => 'datetime',
            'task_id' => 'integer',
            'task_time_log_id' => 'integer',
            'continuous_seconds' => 'integer',
            'threshold_minutes' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function taskTimeLog(): BelongsTo
    {
        return $this->belongsTo(TaskTimeLog::class);
    }
}
