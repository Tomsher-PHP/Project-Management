<?php

namespace App\Services;

use App\Exports\CustomerExport;
use App\Models\Customer;
use App\Models\CustomerProfileGrade;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CustomerServices
{
    public function loadForDetail(Customer $customer): Customer
    {
        return $customer->load([
            'industry',
            'country',
            'salesPerson',
            'profileGrade',
            'profileDescriptions',
            'addedBy',
            'contacts' => fn ($query) => $query
                ->orderByDesc('is_primary')
                ->orderBy('name'),
        ]);
    }

    public function updateProfileGrade(Customer $customer, array $data): Customer
    {
        return DB::transaction(function () use ($customer, $data) {
            $grade = CustomerProfileGrade::query()
                ->where(function ($query) use ($customer) {
                    $query->active();

                    if ($customer->customer_profile_grade_id) {
                        $query->orWhere('id', $customer->customer_profile_grade_id);
                    }
                })
                ->lockForUpdate()
                ->findOrFail($data['customer_profile_grade_id']);

            $customer->update(['customer_profile_grade_id' => $grade->id]);

            $descriptions = collect($data['descriptions'] ?? [])
                ->filter(fn ($description) => filled($description))
                ->map(fn ($description) => trim($description))
                ->values();

            $customer->profileDescriptions()->delete();

            $customer->profileDescriptions()->createMany(
                $descriptions->map(fn ($description, $index) => [
                    'description' => $description,
                    'sort_order' => $index + 1,
                ])->all(),
            );

            return $customer->fresh()->load(['profileGrade', 'profileDescriptions']);
        });
    }

    public function create(array $data)
    {
        try {
            return DB::transaction(function () use ($data) {

                // 1. Create Customer
                $customer = Customer::create(array_merge([
                    'customer_code' => Customer::generateCustomerCode(),
                    'name' => $data['name'],
                    'email' => $data['email'] ?? null,
                    'industry_id' => $data['industry_id'] ?? null,
                    'website' => $data['website'] ?? null,
                    'registered_country_id' => $data['registered_country_id'] ?? null,
                    'emirate' => $data['emirate'] ?? null,
                    'google_map_link' => $data['google_map_link'] ?? null,
                    'company_address' => $data['company_address'] ?? null,
                    'sales_person_id' => $data['sales_person_id'],
                    'new_to_company' => $data['new_to_company'] ?? 0,
                ], $this->buildAuthAttributes($data)));

                // 2. Store Contacts
                $this->syncContactsInfo($customer, $data);

                return $customer;
            });
        } catch (QueryException $e) {
            $this->rethrowUsernameConflict($e);
        }
    }

    public function update(Customer $customer, array $data)
    {
        try {
            return DB::transaction(function () use ($customer, $data) {
                $previousUsername = $customer->username;
                $previousEmail = strtolower(trim((string) $customer->email));
                $previousLoginEnabled = (bool) $customer->login_enabled;

                // 1. Update Customer
                $customer->update(array_merge([
                    'name' => $data['name'],
                    'email' => $data['email'] ?? null,
                    'industry_id' => $data['industry_id'] ?? null,
                    'website' => $data['website'] ?? null,
                    'registered_country_id' => $data['registered_country_id'] ?? null,
                    'emirate' => $data['emirate'] ?? null,
                    'google_map_link' => $data['google_map_link'] ?? null,
                    'company_address' => $data['company_address'] ?? null,
                    'sales_person_id' => $data['sales_person_id'],
                    'new_to_company' => $data['new_to_company'] ?? 0,
                ], $this->buildAuthAttributes($data, $customer)));

                $usernameChanged = $customer->username !== $previousUsername;
                $passwordChanged = filled($data['password'] ?? null);
                $loginDisabled = $previousLoginEnabled && ! $customer->login_enabled;
                $emailChanged = strtolower(trim((string) $customer->email)) !== $previousEmail;

                if ($usernameChanged || $passwordChanged || $loginDisabled) {
                    app(\App\Services\CustomerPortal\Auth\CustomerAuthService::class)
                        ->revokeCustomerSessions($customer->id);
                    app(\App\Services\CustomerPortal\Auth\CustomerOtpService::class)
                        ->invalidateOutstandingForCustomer($customer->id);
                } elseif ($emailChanged) {
                    app(\App\Services\CustomerPortal\Auth\CustomerOtpService::class)
                        ->invalidateOutstandingForCustomer($customer->id);
                }

                // 2. Sync contacts
                $this->syncContactsInfo($customer, $data);

                return $customer;
            });
        } catch (QueryException $e) {
            $this->rethrowUsernameConflict($e);
        }
    }

    /**
     * Build authentication attributes for creating or updating a customer.
     *
     * @return array<string, mixed>
     */
    private function buildAuthAttributes(array $data, ?Customer $existingCustomer = null): array
    {
        $loginEnabled = (bool) ($data['login_enabled'] ?? false);

        if (! $loginEnabled) {
            if ($existingCustomer === null) {
                return [
                    'login_enabled' => false,
                    'username' => null,
                    'password' => null,
                    'password_set_at' => null,
                ];
            }

            // Preserve existing username, password, and password_set_at when disabling login access.
            return [
                'login_enabled' => false,
            ];
        }

        $attributes = [
            'login_enabled' => true,
            'username' => isset($data['username']) && trim((string) $data['username']) !== ''
                ? mb_strtolower(trim((string) $data['username']))
                : null,
        ];

        // The Customer model's hashed cast hashes the password automatically.
        if (filled($data['password'] ?? null)) {
            $attributes['password'] = $data['password'];
            $attributes['password_set_at'] = now();
        }

        return $attributes;
    }

    private function rethrowUsernameConflict(QueryException $e): never
    {
        if (str_contains($e->getMessage(), 'customers_username_unique')) {
            throw ValidationException::withMessages([
                'username' => ['This username is already taken.'],
            ]);
        }

        throw $e;
    }

    private function syncContactsInfo($customer, $data)
    {
        $existingIds = [];

        // Primary Contact
        $primaryData = [
            'name' => $data['primary_name'],
            'email' => $data['primary_email'] ?? null,
            'designation' => $data['primary_designation'] ?? null,
            'mobile' => $data['primary_mobile'] ?? null,
            'landline' => $data['primary_landline'] ?? null,
            'whatsapp' => $data['primary_whatsapp'] ?? null,
            'is_primary' => 1,
        ];

        $primary = $customer->contacts()->updateOrCreate(
            ['is_primary' => 1],
            $primaryData
        );

        $existingIds[] = $primary->id;

        // Additional Contacts
        if (! empty($data['contacts'])) {
            foreach ($data['contacts'] as $contact) {
                $contactData = [
                    'name' => $contact['name'],
                    'email' => $contact['email'] ?? null,
                    'designation' => $contact['designation'] ?? null,
                    'mobile' => $contact['mobile'] ?? null,
                    'landline' => $contact['landline'] ?? null,
                    'whatsapp' => $contact['whatsapp'] ?? null,
                    'is_primary' => 0,
                ];

                $record = $customer->contacts()->updateOrCreate(
                    ['id' => $contact['id'] ?? null],
                    $contactData
                );

                $existingIds[] = $record->id;
            }
        }

        // Delete removed contacts
        $customer->contacts()
            ->whereNotIn('id', $existingIds)
            ->delete();
    }

    /**
     * @return array<string, array{heading: string, group: string, mandatory: bool, is_text: bool}>
     */
    public function getExportColumnDefinitions(): array
    {
        return [
            'customer_code' => [
                'heading' => 'Customer Code',
                'group' => 'customer_details',
                'mandatory' => true,
                'is_text' => true,
            ],
            'name' => [
                'heading' => 'Customer Name',
                'group' => 'customer_details',
                'mandatory' => true,
                'is_text' => false,
            ],
            'email' => [
                'heading' => 'Customer Email',
                'group' => 'customer_details',
                'mandatory' => false,
                'is_text' => false,
            ],
            'industry' => [
                'heading' => 'Industry',
                'group' => 'customer_details',
                'mandatory' => false,
                'is_text' => false,
            ],
            'profile_grade' => [
                'heading' => 'Profile Grade',
                'group' => 'customer_details',
                'mandatory' => false,
                'is_text' => false,
            ],
            'website' => [
                'heading' => 'Website',
                'group' => 'customer_details',
                'mandatory' => false,
                'is_text' => false,
            ],
            'registered_country' => [
                'heading' => 'Registered Country',
                'group' => 'customer_details',
                'mandatory' => false,
                'is_text' => false,
            ],
            'emirate' => [
                'heading' => 'Emirate',
                'group' => 'customer_details',
                'mandatory' => false,
                'is_text' => false,
            ],
            'google_map_link' => [
                'heading' => 'Google Map Link',
                'group' => 'customer_details',
                'mandatory' => false,
                'is_text' => false,
            ],
            'company_address' => [
                'heading' => 'Company Address',
                'group' => 'customer_details',
                'mandatory' => false,
                'is_text' => false,
            ],
            'sales_person_email' => [
                'heading' => 'Sales Person Email',
                'group' => 'customer_details',
                'mandatory' => false,
                'is_text' => false,
            ],
            'login_enabled' => [
                'heading' => 'Login Enabled',
                'group' => 'customer_details',
                'mandatory' => false,
                'is_text' => false,
            ],
            'username' => [
                'heading' => 'Username',
                'group' => 'customer_details',
                'mandatory' => false,
                'is_text' => false,
            ],
            'primary_contact_name' => [
                'heading' => 'Primary Contact Name',
                'group' => 'primary_contact_details',
                'mandatory' => false,
                'is_text' => false,
            ],
            'primary_contact_email' => [
                'heading' => 'Primary Contact Email',
                'group' => 'primary_contact_details',
                'mandatory' => false,
                'is_text' => false,
            ],
            'primary_contact_designation' => [
                'heading' => 'Primary Contact Designation',
                'group' => 'primary_contact_details',
                'mandatory' => false,
                'is_text' => false,
            ],
            'primary_contact_landline' => [
                'heading' => 'Primary Contact Landline',
                'group' => 'primary_contact_details',
                'mandatory' => false,
                'is_text' => true,
            ],
            'primary_contact_mobile' => [
                'heading' => 'Primary Contact Mobile',
                'group' => 'primary_contact_details',
                'mandatory' => false,
                'is_text' => true,
            ],
            'primary_contact_whatsapp' => [
                'heading' => 'Primary Contact WhatsApp',
                'group' => 'primary_contact_details',
                'mandatory' => false,
                'is_text' => true,
            ],
        ];
    }

    /**
     * @return array<string, array{label: string, columns: array<string, array{heading: string, group: string, mandatory: bool, is_text: bool}>}>
     */
    public function getExportColumnGroups(): array
    {
        $definitions = $this->getExportColumnDefinitions();

        return [
            'customer_details' => [
                'label' => 'Customer Details',
                'columns' => array_filter(
                    $definitions,
                    fn (array $definition): bool => $definition['group'] === 'customer_details'
                ),
            ],
            'primary_contact_details' => [
                'label' => 'Primary Contact Details',
                'columns' => array_filter(
                    $definitions,
                    fn (array $definition): bool => $definition['group'] === 'primary_contact_details'
                ),
            ],
        ];
    }

    /**
     * @param  array<int, mixed>  $requestedColumns
     * @return array<int, string>
     */
    public function resolveExportColumns(array $requestedColumns): array
    {
        $definitions = $this->getExportColumnDefinitions();
        $allowedKeys = array_keys($definitions);
        $mandatoryKeys = array_keys(array_filter(
            $definitions,
            fn (array $definition): bool => $definition['mandatory'] === true
        ));

        foreach ($requestedColumns as $column) {
            if (! is_string($column) || ! in_array($column, $allowedKeys, true)) {
                throw ValidationException::withMessages([
                    'columns' => ['One or more selected export columns are invalid.'],
                ]);
            }
        }

        $selectedSet = array_fill_keys($requestedColumns, true);
        foreach ($mandatoryKeys as $mandatoryKey) {
            $selectedSet[$mandatoryKey] = true;
        }

        $orderedColumns = $mandatoryKeys;
        foreach ($allowedKeys as $key) {
            if (! in_array($key, $mandatoryKeys, true) && isset($selectedSet[$key])) {
                $orderedColumns[] = $key;
            }
        }

        return $orderedColumns;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, mixed>  $selectedColumns
     */
    public function exportCustomersToExcel(array $filters = [], array $selectedColumns = []): BinaryFileResponse
    {
        $definitions = $this->getExportColumnDefinitions();
        $columns = $this->resolveExportColumns($selectedColumns);

        $query = Customer::query()
            ->select([
                'customers.id',
                'customers.customer_code',
                'customers.name',
                'customers.email',
                'customers.industry_id',
                'customers.customer_profile_grade_id',
                'customers.website',
                'customers.registered_country_id',
                'customers.emirate',
                'customers.google_map_link',
                'customers.company_address',
                'customers.sales_person_id',
                'customers.login_enabled',
                'customers.username',
            ])
            ->with([
                'industry:id,name',
                'profileGrade:id,name',
                'country:id,name',
                'salesPerson:id,email',
                'primaryContact:id,customer_id,name,email,designation,landline,mobile,whatsapp',
            ])
            ->filter($filters)
            ->sort($filters)
            ->orderBy('customers.id', 'desc');

        $timestamp = now((string) config('constants.timezone', config('app.timezone')))
            ->format('Y-m-d_H-i-s');
        $fileName = 'customers_export_' . $timestamp . '.xlsx';

        return Excel::download(
            new CustomerExport($query, $columns, $definitions),
            $fileName
        );
    }
}
