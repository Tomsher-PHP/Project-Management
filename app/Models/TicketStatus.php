<?php

namespace App\Models;

use App\Traits\Filterable;
use App\Traits\HasFormOptions;
use App\Traits\Sortable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TicketStatus extends Model
{
    use SoftDeletes, Filterable, Sortable, HasFormOptions;

    public const TYPE_OPEN = 'open';
    public const TYPE_IN_PROGRESS = 'in_progress';
    public const TYPE_AWAITING_CUSTOMER = 'awaiting_customer';
    public const TYPE_ON_HOLD = 'on_hold';
    public const TYPE_RESOLVED = 'resolved';
    public const TYPE_CLOSED = 'closed';
    public const TYPE_CANCELLED = 'cancelled';

    /**
     * Reserved 6-digit codes allocated to seeded system ticket statuses.
     *
     * @var array<int, string>
     */
    public const RESERVED_CODES = [
        '200001',
        '200002',
        '200003',
        '200004',
        '200005',
        '200006',
        '200007',
    ];

    /**
     * Supported ticket status types and their display labels.
     *
     * @var array<string, string>
     */
    public const TYPES = [
        self::TYPE_OPEN => 'Open',
        self::TYPE_IN_PROGRESS => 'In Progress',
        self::TYPE_AWAITING_CUSTOMER => 'Awaiting Customer',
        self::TYPE_ON_HOLD => 'On Hold',
        self::TYPE_RESOLVED => 'Resolved',
        self::TYPE_CLOSED => 'Closed',
        self::TYPE_CANCELLED => 'Cancelled',
    ];

    protected $table = 'ticket_statuses';

    protected $fillable = [
        'name',
        'code',
        'type',
        'color',
        'sort_order',
        'is_default',
        'is_system',
        'is_active',
    ];

    protected $attributes = [
        'type' => self::TYPE_OPEN,
        'sort_order' => 1,
        'is_default' => false,
        'is_system' => false,
        'is_active' => true,
    ];

    protected $sortable = [
        'name',
        'code',
        'type',
        'sort_order',
        'is_default',
        'is_active',
    ];

    protected $searchable = ['name', 'code', 'type'];

    protected static function booted(): void
    {
        static::creating(function (TicketStatus $status) {
            if (empty($status->code) || static::withTrashed()->where('code', $status->code)->exists()) {
                $status->code = static::generateUniqueCode();
            }
        });
    }

    /**
     * Generate a unique 6-digit numeric code (e.g. 123456), excluding reserved codes.
     */
    public static function generateUniqueCode(): string
    {
        do {
            $code = (string) random_int(100000, 999999);
        } while (
            in_array($code, self::RESERVED_CODES, true)
            || static::withTrashed()->where('code', $code)->exists()
        );

        return $code;
    }

    /**
     * Retrieve all supported ticket status types and their display labels.
     *
     * @return array<string, string>
     */
    public static function types(): array
    {
        return self::TYPES;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst(str_replace('_', ' ', (string) $this->type));
    }

    protected function casts(): array
    {
        return [
            'name' => 'string',
            'code' => 'string',
            'type' => 'string',
            'color' => 'string',
            'sort_order' => 'integer',
            'is_default' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class, 'status_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }
}
