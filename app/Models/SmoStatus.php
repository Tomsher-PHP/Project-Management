<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmoStatus extends Model
{
    protected $fillable = ['name', 'code', 'color', 'is_system', 'is_active', 'sort_order'];
    protected $casts = ['is_system' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];

    public const DEFAULTS = [
        'planned' => ['Planned', '#64748B'],
        'content_created' => ['Content Created', '#3B82F6'],
        'pending_approval' => ['Waiting for Approval', '#D97706'],
        'changes_requested' => ['Changes Requested', '#EA580C'],
        'approved' => ['Approved', '#16A34A'],
        'scheduled' => ['Scheduled', '#7C3AED'],
        'published' => ['Published', '#15803D'],
        'rejected' => ['Rejected', '#DC2626'],
        'cancelled' => ['Cancelled', '#6B7280'],
    ];

    public static function idFor(string $code): int
    {
        return (int) static::query()->where('code', $code)->where('is_active', true)->firstOrFail()->id;
    }
}
