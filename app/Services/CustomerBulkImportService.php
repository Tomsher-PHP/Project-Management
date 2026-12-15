<?php

namespace App\Services;

use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerProfileGrade;
use App\Models\Industry;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class CustomerBulkImportService
{
    public const STATUS_CREATED = 'created';

    public const STATUS_UPDATED = 'updated';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_FAILED = 'failed';

    public const MAX_CODE_GENERATION_ATTEMPTS = 3;

    /** @var array<string, int|string> */
    protected array $industryCache = [];

    /** @var array<string, int|string> */
    protected array $profileGradeCache = [];

    /** @var array<string, int|string> */
    protected array $countryCache = [];

    /** @var array<string, int|string> */
    protected array $salesPersonCache = [];

    /** @var array<string, string>|null */
    protected ?array $emirateLookup = null;

    /**
     * Process an individual Excel row for customer bulk import.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function processRow(array $row, User $importUser): array
    {
        if ((method_exists($importUser, 'trashed') && $importUser->trashed()) || ! $importUser->is_active) {
            return $this->failedResult(
                'The importing user account is inactive or deleted.',
                $this->normalizeCell($row['customer_code'] ?? null)
            );
        }

        $data = $this->normalizeRow($row);

        if ($this->isRowEmpty($data)) {
            return [
                'status' => self::STATUS_SKIPPED,
                'is_empty_row' => true,
                'message' => 'Empty row skipped.',
                'customer_id' => null,
                'customer_code' => null,
            ];
        }

        $isCreate = $data['customer_code'] === null;
        $requiredPermission = $isCreate ? 'customer.create' : 'customer.edit';

        if (! $this->userHasOperationPermission($importUser, $requiredPermission)) {
            $actionLabel = $isCreate ? 'create new customers' : 'update existing customers';

            return $this->failedResult(
                "You do not have permission ({$requiredPermission}) to {$actionLabel}.",
                $data['customer_code']
            );
        }

        $validationError = $this->validateRow($data, $isCreate);
        if ($validationError !== null) {
            return $this->failedResult($validationError, $data['customer_code']);
        }

        $masterDataResult = $this->resolveMasterData($data);
        if (! $masterDataResult['valid']) {
            return $this->failedResult($masterDataResult['message'], $data['customer_code']);
        }

        $resolvedRefs = $masterDataResult['refs'];

        $previousUser = Auth::guard('web')->user();
        $switchedUser = false;

        if (! $previousUser || (int) $previousUser->getAuthIdentifier() !== (int) $importUser->getAuthIdentifier()) {
            Auth::guard('web')->setUser($importUser);
            $switchedUser = true;
        }

        try {
            if ($isCreate) {
                return $this->createCustomer($data, $resolvedRefs);
            }

            return $this->updateCustomer($data, $resolvedRefs);
        } catch (ValidationException $e) {
            $firstMessage = collect($e->errors())->flatten()->first() ?: 'Validation failed for this row.';

            return $this->failedResult((string) $firstMessage, $data['customer_code']);
        } catch (QueryException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Customer bulk import row processing failed.', [
                'customer_code' => $data['customer_code'],
                'user_id' => $importUser->id,
                'error' => $e->getMessage(),
            ]);

            return $this->failedResult(
                'An unexpected error occurred while processing this customer row.',
                $data['customer_code']
            );
        } finally {
            if ($switchedUser) {
                if ($previousUser) {
                    Auth::guard('web')->setUser($previousUser);
                } else {
                    Auth::guard('web')->forgetUser();
                }
            }
        }
    }

    /**
     * Normalise all 19 Excel columns into trimmed strings or null.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, string|null>
     */
    public function normalizeRow(array $row): array
    {
        return [
            'customer_code' => $this->normalizeCell($row['customer_code'] ?? null),
            'name' => $this->normalizeCell($row['name'] ?? null),
            'email' => $this->normalizeEmail($row['email'] ?? null),
            'industry' => $this->normalizeCell($row['industry'] ?? null),
            'customer_profile_grade' => $this->normalizeCell($row['customer_profile_grade'] ?? null),
            'website' => $this->normalizeCell($row['website'] ?? null),
            'registered_country' => $this->normalizeCell($row['registered_country'] ?? null),
            'emirate' => $this->normalizeCell($row['emirate'] ?? null),
            'google_map_link' => $this->normalizeCell($row['google_map_link'] ?? null),
            'company_address' => $this->normalizeCell($row['company_address'] ?? null),
            'sales_person_email' => $this->normalizeEmail($row['sales_person_email'] ?? null),
            'new_to_company' => $this->normalizeCell($row['new_to_company'] ?? null),
            'is_active' => $this->normalizeCell($row['is_active'] ?? null),
            'primary_contact_name' => $this->normalizeCell($row['primary_contact_name'] ?? null),
            'primary_contact_email' => $this->normalizeEmail($row['primary_contact_email'] ?? null),
            'primary_contact_designation' => $this->normalizeCell($row['primary_contact_designation'] ?? null),
            'primary_contact_landline' => $this->normalizeCell($row['primary_contact_landline'] ?? null),
            'primary_contact_mobile' => $this->normalizeCell($row['primary_contact_mobile'] ?? null),
            'primary_contact_whatsapp' => $this->normalizeCell($row['primary_contact_whatsapp'] ?? null),
        ];
    }

    /**
     * Validate normalised row fields against CustomerRequest conventions.
     *
     * @param  array<string, string|null>  $data
     */
    public function validateRow(array $data, bool $isCreate): ?string
    {
        if ($isCreate) {
            if ($data['name'] === null) {
                return 'Company name is required when creating a new customer.';
            }

            if ($data['sales_person_email'] === null) {
                return 'Sales person email is required when creating a new customer.';
            }

            if ($data['primary_contact_name'] === null) {
                return 'Primary contact name is required when creating a new customer.';
            }

            if (! $this->hasPrimaryContactMethod($data)) {
                return 'Please provide at least one primary contact communication method (Email, Landline, Mobile, or WhatsApp).';
            }
        }

        if ($data['customer_code'] !== null && mb_strlen($data['customer_code']) > 255) {
            return 'Customer code may not be greater than 255 characters.';
        }

        if ($data['name'] !== null && mb_strlen($data['name']) > 255) {
            return 'Company name may not be greater than 255 characters.';
        }

        if ($data['email'] !== null) {
            if (mb_strlen($data['email']) > 150) {
                return 'Customer email may not be greater than 150 characters.';
            }
            if (! filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                return 'Please enter a valid customer email address.';
            }
        }

        if ($data['website'] !== null) {
            if (mb_strlen($data['website']) > 255 || ! $this->isValidWebsiteUrl($data['website'])) {
                return 'Please enter a valid website URL.';
            }
        }

        if ($data['google_map_link'] !== null) {
            if (mb_strlen($data['google_map_link']) > 255 || ! $this->isValidHttpUrl($data['google_map_link'])) {
                return 'Please enter a valid Google Map link.';
            }
        }

        if ($data['company_address'] !== null && mb_strlen($data['company_address']) > 65535) {
            return 'Company address may not exceed 65,535 characters.';
        }

        if ($data['sales_person_email'] !== null && ! filter_var($data['sales_person_email'], FILTER_VALIDATE_EMAIL)) {
            return 'Please enter a valid sales person email address.';
        }

        if ($data['new_to_company'] !== null && $this->parseYesNo($data['new_to_company']) === null) {
            return "Invalid value for 'new_to_company'. Accepted values are Yes or No.";
        }

        if ($data['is_active'] !== null && $this->parseYesNo($data['is_active']) === null) {
            return "Invalid value for 'is_active'. Accepted values are Yes or No.";
        }

        if ($data['primary_contact_name'] !== null && mb_strlen($data['primary_contact_name']) > 255) {
            return 'Primary contact name may not be greater than 255 characters.';
        }

        if ($data['primary_contact_email'] !== null) {
            if (mb_strlen($data['primary_contact_email']) > 150) {
                return 'Primary contact email may not be greater than 150 characters.';
            }
            if (! filter_var($data['primary_contact_email'], FILTER_VALIDATE_EMAIL)) {
                return 'Please enter a valid email address for primary contact.';
            }
        }

        foreach ([
            'primary_contact_designation' => 'Primary contact designation',
            'primary_contact_landline' => 'Primary contact landline',
            'primary_contact_mobile' => 'Primary contact mobile',
            'primary_contact_whatsapp' => 'Primary contact WhatsApp',
        ] as $key => $label) {
            if ($data[$key] !== null && mb_strlen($data[$key]) > 255) {
                return "{$label} may not be greater than 255 characters.";
            }
        }

        return null;
    }

    /**
     * Resolve all supplied master data references without creating missing records.
     *
     * @param  array<string, string|null>  $data
     * @return array{valid: bool, message: string|null, refs: array<string, mixed>}
     */
    public function resolveMasterData(array $data): array
    {
        $refs = [];

        if ($data['industry'] !== null) {
            $resolved = $this->resolveIndustry($data['industry']);
            if (is_string($resolved)) {
                return ['valid' => false, 'message' => $resolved, 'refs' => []];
            }
            $refs['industry_id'] = $resolved;
        }

        if ($data['customer_profile_grade'] !== null) {
            $resolved = $this->resolveProfileGrade($data['customer_profile_grade']);
            if (is_string($resolved)) {
                return ['valid' => false, 'message' => $resolved, 'refs' => []];
            }
            $refs['customer_profile_grade_id'] = $resolved;
        }

        if ($data['registered_country'] !== null) {
            $resolved = $this->resolveCountry($data['registered_country']);
            if (is_string($resolved)) {
                return ['valid' => false, 'message' => $resolved, 'refs' => []];
            }
            $refs['registered_country_id'] = $resolved;
        }

        if ($data['emirate'] !== null) {
            $resolved = $this->resolveEmirate($data['emirate']);
            if ($resolved === null) {
                return ['valid' => false, 'message' => "The supplied emirate '{$data['emirate']}' is invalid.", 'refs' => []];
            }
            $refs['emirate'] = $resolved;
        }

        if ($data['sales_person_email'] !== null) {
            $resolved = $this->resolveSalesPerson($data['sales_person_email']);
            if (is_string($resolved)) {
                return ['valid' => false, 'message' => $resolved, 'refs' => []];
            }
            $refs['sales_person_id'] = $resolved;
        }

        return ['valid' => true, 'message' => null, 'refs' => $refs];
    }

    /**
     * Create a new customer and its primary contact atomically with bounded code-collision retry.
     *
     * @param  array<string, string|null>  $data
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    protected function createCustomer(array $data, array $refs): array
    {
        if ($data['email'] !== null) {
            $duplicateByEmail = Customer::query()
                ->whereRaw('LOWER(TRIM(email)) = ?', [$data['email']])
                ->exists();

            if ($duplicateByEmail) {
                return $this->failedResult(
                    "A customer with email '{$data['email']}' already exists. Provide the existing customer_code to update it."
                );
            }
        } else {
            $normalizedName = mb_strtolower((string) $data['name']);
            $duplicateByName = Customer::query()
                ->whereRaw('LOWER(TRIM(name)) = ?', [$normalizedName])
                ->exists();

            if ($duplicateByName) {
                return $this->failedResult(
                    "A customer named '{$data['name']}' already exists. Provide the existing customer_code to update it."
                );
            }
        }

        $newToCompany = $data['new_to_company'] !== null
            ? $this->parseYesNo($data['new_to_company'])
            : true;

        $isActive = $data['is_active'] !== null
            ? $this->parseYesNo($data['is_active'])
            : true;

        for ($attempt = 1; $attempt <= self::MAX_CODE_GENERATION_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(function () use ($data, $refs, $newToCompany, $isActive) {
                    $customer = Customer::create([
                        'customer_code' => Customer::generateCustomerCode(),
                        'name' => $data['name'],
                        'email' => $data['email'],
                        'industry_id' => $refs['industry_id'] ?? null,
                        'customer_profile_grade_id' => $refs['customer_profile_grade_id'] ?? null,
                        'website' => $data['website'],
                        'registered_country_id' => $refs['registered_country_id'] ?? null,
                        'emirate' => $refs['emirate'] ?? null,
                        'google_map_link' => $data['google_map_link'],
                        'company_address' => $data['company_address'],
                        'sales_person_id' => $refs['sales_person_id'],
                        'new_to_company' => $newToCompany,
                        'is_active' => $isActive,
                        'login_enabled' => false,
                        'username' => null,
                        'password' => null,
                        'password_set_at' => null,
                    ]);

                    $primaryContact = CustomerContact::create([
                        'customer_id' => $customer->id,
                        'name' => $data['primary_contact_name'],
                        'email' => $data['primary_contact_email'],
                        'designation' => $data['primary_contact_designation'],
                        'landline' => $data['primary_contact_landline'],
                        'mobile' => $data['primary_contact_mobile'],
                        'whatsapp' => $data['primary_contact_whatsapp'],
                        'is_primary' => true,
                        'is_active' => true,
                    ]);

                    return [
                        'status' => self::STATUS_CREATED,
                        'message' => 'Customer and primary contact created successfully.',
                        'customer_id' => $customer->id,
                        'customer_code' => $customer->customer_code,
                        'customer_name' => $customer->name,
                        'email' => $customer->email,
                        'primary_contact_name' => $primaryContact->name,
                    ];
                });
            } catch (QueryException $e) {
                if ($this->isCustomerCodeCollision($e) && $attempt < self::MAX_CODE_GENERATION_ATTEMPTS) {
                    continue;
                }

                throw $e;
            }
        }

        return $this->failedResult('Unable to generate a unique customer code after multiple attempts.');
    }

    /**
     * Partially update an existing customer and its primary contact atomically.
     *
     * @param  array<string, string|null>  $data
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    protected function updateCustomer(array $data, array $refs): array
    {
        return DB::transaction(function () use ($data, $refs) {
            $customerCode = (string) $data['customer_code'];

            /** @var Customer|null $customer */
            $customer = Customer::withTrashed()
                ->where('customer_code', $customerCode)
                ->lockForUpdate()
                ->first();

            if (! $customer) {
                return $this->failedResult("Customer code '{$customerCode}' does not exist.", $customerCode);
            }

            if ($customer->trashed()) {
                return $this->failedResult(
                    "Customer code '{$customerCode}' belongs to a deleted customer and cannot be updated via import.",
                    $customerCode
                );
            }

            $updates = [];

            if ($data['name'] !== null && $customer->name !== $data['name']) {
                $updates['name'] = $data['name'];
            }
            if ($data['email'] !== null && mb_strtolower(trim((string) $customer->email)) !== $data['email']) {
                $updates['email'] = $data['email'];
            }
            if (array_key_exists('industry_id', $refs) && (int) ($customer->industry_id ?? 0) !== (int) $refs['industry_id']) {
                $updates['industry_id'] = $refs['industry_id'];
            }
            if (array_key_exists('customer_profile_grade_id', $refs) && (int) ($customer->customer_profile_grade_id ?? 0) !== (int) $refs['customer_profile_grade_id']) {
                $updates['customer_profile_grade_id'] = $refs['customer_profile_grade_id'];
            }
            if ($data['website'] !== null && $customer->website !== $data['website']) {
                $updates['website'] = $data['website'];
            }
            if (array_key_exists('registered_country_id', $refs) && (int) ($customer->registered_country_id ?? 0) !== (int) $refs['registered_country_id']) {
                $updates['registered_country_id'] = $refs['registered_country_id'];
            }
            if (array_key_exists('emirate', $refs) && $customer->emirate !== $refs['emirate']) {
                $updates['emirate'] = $refs['emirate'];
            }
            if ($data['google_map_link'] !== null && $customer->google_map_link !== $data['google_map_link']) {
                $updates['google_map_link'] = $data['google_map_link'];
            }
            if ($data['company_address'] !== null && $customer->company_address !== $data['company_address']) {
                $updates['company_address'] = $data['company_address'];
            }
            if (array_key_exists('sales_person_id', $refs) && (int) ($customer->sales_person_id ?? 0) !== (int) $refs['sales_person_id']) {
                $updates['sales_person_id'] = $refs['sales_person_id'];
            }
            if ($data['new_to_company'] !== null) {
                $newToCompany = $this->parseYesNo($data['new_to_company']);
                if ((bool) $customer->new_to_company !== $newToCompany) {
                    $updates['new_to_company'] = $newToCompany;
                }
            }
            if ($data['is_active'] !== null) {
                $isActive = $this->parseYesNo($data['is_active']);
                if ((bool) $customer->is_active !== $isActive) {
                    $updates['is_active'] = $isActive;
                }
            }

            $customerChanged = false;
            if (! empty($updates)) {
                $customer->fill($updates);
                if ($customer->isDirty()) {
                    $customer->save();
                    $customerChanged = true;
                }
            }

            $contactResult = $this->syncPrimaryContact($customer, $data);
            $contactChanged = $contactResult['changed'];
            $primaryContact = $contactResult['contact'];

            if (! $customerChanged && ! $contactChanged) {
                return [
                    'status' => self::STATUS_SKIPPED,
                    'message' => 'No changes detected; existing customer record skipped.',
                    'customer_id' => $customer->id,
                    'customer_code' => $customer->customer_code,
                    'customer_name' => $customer->name,
                    'email' => $customer->email,
                    'primary_contact_name' => $primaryContact?->name,
                ];
            }

            return [
                'status' => self::STATUS_UPDATED,
                'message' => 'Customer updated successfully.',
                'customer_id' => $customer->id,
                'customer_code' => $customer->customer_code,
                'customer_name' => $customer->name,
                'email' => $customer->email,
                'primary_contact_name' => $primaryContact?->name,
            ];
        });
    }

    /**
     * Create or partially update only the customer's primary contact.
     *
     * @param  array<string, string|null>  $data
     * @return array{changed: bool, contact: CustomerContact|null}
     */
    protected function syncPrimaryContact(Customer $customer, array $data): array
    {
        $hasContactInput = $data['primary_contact_name'] !== null
            || $data['primary_contact_email'] !== null
            || $data['primary_contact_designation'] !== null
            || $data['primary_contact_landline'] !== null
            || $data['primary_contact_mobile'] !== null
            || $data['primary_contact_whatsapp'] !== null;

        if (! $hasContactInput) {
            $existingPrimary = $customer->contacts()
                ->where('is_primary', true)
                ->first();

            return [
                'changed' => false,
                'contact' => $existingPrimary,
            ];
        }

        $primaryContacts = $customer->contacts()
            ->where('is_primary', true)
            ->lockForUpdate()
            ->get();

        if ($primaryContacts->count() > 1) {
            throw ValidationException::withMessages([
                'primary_contact' => ["Customer '{$customer->customer_code}' has multiple active primary contacts. Please resolve this data inconsistency first."],
            ]);
        }

        if ($primaryContacts->isEmpty()) {
            if ($data['primary_contact_name'] === null) {
                throw ValidationException::withMessages([
                    'primary_contact_name' => ['Primary contact name is required when adding a primary contact.'],
                ]);
            }

            if (! $this->hasPrimaryContactMethod($data)) {
                throw ValidationException::withMessages([
                    'primary_contact_email' => ['Please provide at least one primary contact communication method (Email, Landline, Mobile, or WhatsApp).'],
                ]);
            }

            $created = CustomerContact::create([
                'customer_id' => $customer->id,
                'name' => $data['primary_contact_name'],
                'email' => $data['primary_contact_email'],
                'designation' => $data['primary_contact_designation'],
                'landline' => $data['primary_contact_landline'],
                'mobile' => $data['primary_contact_mobile'],
                'whatsapp' => $data['primary_contact_whatsapp'],
                'is_primary' => true,
                'is_active' => true,
            ]);

            return [
                'changed' => true,
                'contact' => $created,
            ];
        }

        /** @var CustomerContact $primary */
        $primary = $primaryContacts->first();
        $contactUpdates = [];

        if ($data['primary_contact_name'] !== null && $primary->name !== $data['primary_contact_name']) {
            $contactUpdates['name'] = $data['primary_contact_name'];
        }
        if ($data['primary_contact_email'] !== null && mb_strtolower(trim((string) $primary->email)) !== $data['primary_contact_email']) {
            $contactUpdates['email'] = $data['primary_contact_email'];
        }
        if ($data['primary_contact_designation'] !== null && $primary->designation !== $data['primary_contact_designation']) {
            $contactUpdates['designation'] = $data['primary_contact_designation'];
        }
        if ($data['primary_contact_landline'] !== null && $primary->landline !== $data['primary_contact_landline']) {
            $contactUpdates['landline'] = $data['primary_contact_landline'];
        }
        if ($data['primary_contact_mobile'] !== null && $primary->mobile !== $data['primary_contact_mobile']) {
            $contactUpdates['mobile'] = $data['primary_contact_mobile'];
        }
        if ($data['primary_contact_whatsapp'] !== null && $primary->whatsapp !== $data['primary_contact_whatsapp']) {
            $contactUpdates['whatsapp'] = $data['primary_contact_whatsapp'];
        }

        $effectiveHasMethod = filled($contactUpdates['email'] ?? $primary->email)
            || filled($contactUpdates['landline'] ?? $primary->landline)
            || filled($contactUpdates['mobile'] ?? $primary->mobile)
            || filled($contactUpdates['whatsapp'] ?? $primary->whatsapp);

        if (! $effectiveHasMethod) {
            throw ValidationException::withMessages([
                'primary_contact_email' => ['Please provide at least one primary contact communication method (Email, Landline, Mobile, or WhatsApp).'],
            ]);
        }

        if (empty($contactUpdates)) {
            return [
                'changed' => false,
                'contact' => $primary,
            ];
        }

        $primary->fill($contactUpdates);
        if ($primary->isDirty()) {
            $primary->save();

            return [
                'changed' => true,
                'contact' => $primary,
            ];
        }

        return [
            'changed' => false,
            'contact' => $primary,
        ];
    }

    protected function resolveIndustry(string $value): int|string
    {
        $cacheKey = mb_strtolower($value);
        if (isset($this->industryCache[$cacheKey])) {
            return $this->industryCache[$cacheKey];
        }

        $byCode = Industry::query()
            ->active()
            ->where('code', $value)
            ->first();

        if ($byCode) {
            return $this->industryCache[$cacheKey] = (int) $byCode->id;
        }

        $byName = Industry::query()
            ->active()
            ->whereRaw('LOWER(TRIM(name)) = ?', [$cacheKey])
            ->get();

        if ($byName->count() > 1) {
            return $this->industryCache[$cacheKey] = "Multiple active industries match '{$value}'. Please provide the unique industry code.";
        }

        if ($byName->count() === 1) {
            return $this->industryCache[$cacheKey] = (int) $byName->first()->id;
        }

        return $this->industryCache[$cacheKey] = "The supplied industry '{$value}' does not exist or is inactive.";
    }

    protected function resolveProfileGrade(string $value): int|string
    {
        $cacheKey = mb_strtolower($value);
        if (isset($this->profileGradeCache[$cacheKey])) {
            return $this->profileGradeCache[$cacheKey];
        }

        $byCode = CustomerProfileGrade::query()
            ->active()
            ->whereRaw('LOWER(TRIM(code)) = ?', [$cacheKey])
            ->first();

        if ($byCode) {
            return $this->profileGradeCache[$cacheKey] = (int) $byCode->id;
        }

        $byName = CustomerProfileGrade::query()
            ->active()
            ->whereRaw('LOWER(TRIM(name)) = ?', [$cacheKey])
            ->get();

        if ($byName->count() > 1) {
            return $this->profileGradeCache[$cacheKey] = "Multiple active profile grades match '{$value}'. Please provide the unique grade code.";
        }

        if ($byName->count() === 1) {
            return $this->profileGradeCache[$cacheKey] = (int) $byName->first()->id;
        }

        return $this->profileGradeCache[$cacheKey] = "The supplied customer profile grade '{$value}' does not exist or is inactive.";
    }

    protected function resolveCountry(string $value): int|string
    {
        $cacheKey = mb_strtolower($value);
        if (isset($this->countryCache[$cacheKey])) {
            return $this->countryCache[$cacheKey];
        }

        $upperCode = mb_strtoupper($value);
        $byCode = Country::query()
            ->where('code', $upperCode)
            ->get();

        if ($byCode->count() > 1) {
            return $this->countryCache[$cacheKey] = "Multiple countries match code '{$value}'. Please provide the exact country name.";
        }

        if ($byCode->count() === 1) {
            return $this->countryCache[$cacheKey] = (int) $byCode->first()->id;
        }

        $byName = Country::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [$cacheKey])
            ->get();

        if ($byName->count() > 1) {
            return $this->countryCache[$cacheKey] = "Multiple countries match '{$value}'. Please provide the country code.";
        }

        if ($byName->count() === 1) {
            return $this->countryCache[$cacheKey] = (int) $byName->first()->id;
        }

        return $this->countryCache[$cacheKey] = "The supplied registered country '{$value}' does not exist.";
    }

    protected function resolveEmirate(string $value): ?string
    {
        if ($this->emirateLookup === null) {
            $this->emirateLookup = [];
            foreach ((array) config('constants.emirates', []) as $key => $label) {
                $this->emirateLookup[mb_strtolower((string) $key)] = (string) $key;
                $this->emirateLookup[mb_strtolower((string) $label)] = (string) $key;
            }
        }

        return $this->emirateLookup[mb_strtolower($value)] ?? null;
    }

    protected function resolveSalesPerson(string $email): int|string
    {
        $cacheKey = mb_strtolower($email);
        if (isset($this->salesPersonCache[$cacheKey])) {
            return $this->salesPersonCache[$cacheKey];
        }

        $user = User::query()
            ->active()
            ->whereRaw('LOWER(TRIM(email)) = ?', [$cacheKey])
            ->first();

        if (! $user) {
            return $this->salesPersonCache[$cacheKey] = "The supplied sales person email '{$email}' does not exist or is inactive.";
        }

        return $this->salesPersonCache[$cacheKey] = (int) $user->id;
    }

    protected function userHasOperationPermission(User $user, string $requiredPermission): bool
    {
        if (! empty($user->is_super_admin)) {
            return true;
        }

        $configured = config('customer_constants.customer_import_modules.customers.permission', []);
        $permissions = is_array($configured)
            ? $configured
            : explode('|', (string) $configured);
        $permissions = array_values(array_filter(array_map('trim', $permissions)));

        if (! in_array($requiredPermission, $permissions, true)) {
            return false;
        }

        return $user->can($requiredPermission);
    }

    /**
     * @param  array<string, string|null>  $data
     */
    protected function isRowEmpty(array $data): bool
    {
        foreach ($data as $value) {
            if ($value !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, string|null>  $data
     */
    protected function hasPrimaryContactMethod(array $data): bool
    {
        return $data['primary_contact_email'] !== null
            || $data['primary_contact_landline'] !== null
            || $data['primary_contact_mobile'] !== null
            || $data['primary_contact_whatsapp'] !== null;
    }

    protected function parseYesNo(?string $value): ?bool
    {
        if ($value === null) {
            return null;
        }

        return match (mb_strtolower($value)) {
            'yes' => true,
            'no' => false,
            default => null,
        };
    }

    protected function isValidWebsiteUrl(string $url): bool
    {
        $candidate = preg_match('/^https?:\/\//i', $url)
            ? $url
            : 'https://' . ltrim($url, '/');

        if (! filter_var($candidate, FILTER_VALIDATE_URL)) {
            return false;
        }

        $host = parse_url($candidate, PHP_URL_HOST);

        return is_string($host)
            && (bool) preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i', $host);
    }

    protected function isValidHttpUrl(string $url): bool
    {
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);

        return is_string($scheme) && in_array(mb_strtolower($scheme), ['http', 'https'], true);
    }

    protected function isCustomerCodeCollision(QueryException $e): bool
    {
        $msg = mb_strtolower($e->getMessage());

        return str_contains($msg, 'customers_customer_code_unique')
            || (str_contains($msg, 'duplicate entry') && str_contains($msg, 'customer_code'));
    }

    protected function normalizeCell(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    protected function normalizeEmail(mixed $value): ?string
    {
        $normalized = $this->normalizeCell($value);

        return $normalized !== null ? mb_strtolower($normalized) : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function failedResult(string $message, ?string $customerCode = null): array
    {
        return [
            'status' => self::STATUS_FAILED,
            'message' => $message,
            'customer_id' => null,
            'customer_code' => $customerCode,
        ];
    }
}
