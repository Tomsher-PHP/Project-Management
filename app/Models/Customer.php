<?php

namespace App\Models;

use App\Traits\Filterable;
use App\Traits\HasFormOptions;
use App\Traits\LogsModelActivity;
use App\Traits\Sortable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\RoutesNotifications;
use Illuminate\Support\Facades\Auth;

class Customer extends Authenticatable
{
    use HasFactory, SoftDeletes, Filterable, Sortable, LogsModelActivity, HasFormOptions, RoutesNotifications;

    protected $fillable = [
        'customer_code',
        'name',
        'email',
        'industry_id',
        'customer_profile_grade_id',
        'website',
        'registered_country_id',
        'emirate',
        'google_map_link',
        'company_address',
        'sales_person_id',
        'new_to_company',
        'is_active',
        'login_enabled',
        'username',
        'password',
        'password_set_at',
        'last_login_at',
        'added_by',
        'updated_by',
    ];

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'new_to_company' => 'boolean',
        'is_active' => 'boolean',
        'login_enabled' => 'boolean',
        'password' => 'hashed',
        'password_set_at' => 'datetime',
        'last_login_at' => 'datetime',
    ];

    protected $sortable = [
        'name',
    ];

    protected $searchable = ['name', 'email'];

    public static function booted()
    {
        static::creating(function ($model) {
            $model->added_by = Auth::id() ?? null;
        });

        static::updating(function ($model) {
            $model->updated_by = Auth::id() ?? null;
        });

        static::updated(function (Customer $customer) {
            $revokingChange = $customer->wasChanged(['username', 'password'])
                || ($customer->wasChanged('login_enabled') && ! $customer->login_enabled)
                || ($customer->wasChanged('is_active') && ! $customer->is_active);

            if ($revokingChange) {
                app(\App\Services\CustomerPortal\Auth\CustomerAuthService::class)
                    ->revokeCustomerSessions($customer->getKey());
                app(\App\Services\CustomerPortal\Auth\CustomerOtpService::class)
                    ->invalidateOutstandingForCustomer($customer->getKey());
            } elseif ($customer->wasChanged('email')) {
                app(\App\Services\CustomerPortal\Auth\CustomerOtpService::class)
                    ->invalidateOutstandingForCustomer($customer->getKey());
            }
        });

        static::deleted(function (Customer $customer) {
            app(\App\Services\CustomerPortal\Auth\CustomerAuthService::class)
                ->revokeCustomerSessions($customer->getKey());
            app(\App\Services\CustomerPortal\Auth\CustomerOtpService::class)
                ->invalidateOutstandingForCustomer($customer->getKey());
        });
    }

    public static function generateCustomerCode()
    {
        $lastCustomer = self::withTrashed()->orderBy('id', 'desc')->first();
        $lastCustomerCode = $lastCustomer ? $lastCustomer->customer_code : 'CUS00000';
        $lastNumber = (int) substr($lastCustomerCode, 3);
        $newNumber = $lastNumber + 1;
        return 'CUS' . str_pad($newNumber, 5, '0', STR_PAD_LEFT);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function industry()
    {
        return $this->belongsTo(Industry::class)->withTrashed();
    }

    public function profileGrade()
    {
        return $this->belongsTo(CustomerProfileGrade::class, 'customer_profile_grade_id');
    }

    public function profileDescriptions()
    {
        return $this->hasMany(CustomerProfileDescription::class)->orderBy('sort_order');
    }

    public function country()
    {
        return $this->belongsTo(Country::class, 'registered_country_id');
    }

    public function salesPerson()
    {
        return $this->belongsTo(User::class, 'sales_person_id');
    }

    public function contacts()
    {
        return $this->hasMany(CustomerContact::class);
    }

    public function primaryContact()
    {
        return $this->hasOne(CustomerContact::class)->where('is_primary', true);
    }

    public function extraContacts()
    {
        return $this->hasMany(CustomerContact::class)->where('is_primary', false);
    }

    public function passwordResets()
    {
        return $this->hasMany(CustomerPasswordReset::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class, 'customer_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'customer_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(CustomerNotification::class, 'customer_id');
    }

    public function unreadNotifications(): HasMany
    {
        return $this->notifications()->whereNull('read_at');
    }

    /**
     * Prevent Laravel's default database notification channel from routing to
     * the internal PMS notifications table or misusing customer_notifications.
     */
    public function routeNotificationForDatabase(): never
    {
        throw new \LogicException('Customer notifications must use CustomerDatabaseChannel rather than the default database channel.');
    }

    /**
     * Route mail notifications exclusively to the customer's validated email address.
     * Never falls back to username or contact records.
     */
    public function routeNotificationForMail(mixed $notification = null): ?string
    {
        $email = trim((string) $this->email);

        return filter_var($email, FILTER_VALIDATE_EMAIL)
            ? $email
            : null;
    }


    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /*----------------Activity Log Customization----------------*/

    // Never show these fields in activity log details.
    protected array $activityLogExceptAttributes = [
        'password',
        'password_set_at',
        'last_login_at',
        'added_by',
        'updated_by',
    ];

    // For activity log attribute labels
    public function getActivityAttributeLabels(): array
    {
        return [
            'industry_id' => 'Industry',
            'customer_profile_grade_id' => 'Profile grade',
            'registered_country_id' => 'Registered country',
            'sales_person_id' => 'Sales person',
            'login_enabled' => 'Login access',
            'username' => 'Username',
        ];
    }

    // For activity log attribute value display
    public function getActivityAttributeDisplayValue(string $attribute, mixed $value): mixed
    {
        return match ($attribute) {
            'industry_id' => Industry::find($value)?->name ?? $value,
            'customer_profile_grade_id' => CustomerProfileGrade::find($value)?->name ?? $value,
            'registered_country_id' => Country::find($value)?->name ?? $value,
            'sales_person_id' => User::find($value)?->name ?? $value,
            'login_enabled' => $value ? 'Yes' : 'No',
            default => is_array($value) ? json_encode($value) : $value,
        };
    }
}
