<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class TicketTask extends Pivot
{
    public const UPDATED_AT = null;

    protected $table = 'ticket_tasks';

    public $incrementing = true;

    protected $fillable = [
        'ticket_id',
        'task_id',
        'linked_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'ticket_id' => 'integer',
            'task_id' => 'integer',
            'linked_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /*----------------Relationships----------------*/

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id')->withTrashed();
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id')->withTrashed();
    }

    public function linkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by')->withTrashed();
    }
}
