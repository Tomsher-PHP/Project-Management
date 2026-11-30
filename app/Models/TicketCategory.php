<?php

namespace App\Models;

use App\Traits\Filterable;
use App\Traits\HasFormOptions;
use App\Traits\Sortable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TicketCategory extends Model
{
    use SoftDeletes, Filterable, Sortable, HasFormOptions;

    /**
     * Reserved 6-digit codes allocated to seeded ticket categories.
     *
     * @var array<int, string>
     */
    public const RESERVED_CODES = [
        '100001',
        '100002',
        '100003',
        '100004',
        '100005',
        '100006',
        '100007',
    ];

    protected $table = 'ticket_categories';

    protected $fillable = [
        'name',
        'code',
        'color',
        'sort_order',
        'is_default',
        'is_system',
        'is_active',
    ];

    protected $attributes = [
        'sort_order' => 1,
        'is_default' => false,
        'is_system' => false,
        'is_active' => true,
    ];

    protected $sortable = [
        'name',
        'code',
        'sort_order',
        'is_default',
        'is_active',
    ];

    protected $searchable = ['name', 'code'];

    protected static function booted(): void
    {
        static::creating(function (TicketCategory $category) {
            if (empty($category->code) || static::withTrashed()->where('code', $category->code)->exists()) {
                $category->code = static::generateUniqueCode();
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

    protected function casts(): array
    {
        return [
            'name' => 'string',
            'code' => 'string',
            'color' => 'string',
            'sort_order' => 'integer',
            'is_default' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class, 'category_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }
}
