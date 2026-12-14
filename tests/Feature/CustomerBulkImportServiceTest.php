<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerProfileGrade;
use App\Models\Industry;
use App\Models\User;
use App\Services\CustomerBulkImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CustomerBulkImportServiceTest extends TestCase
{
    use RefreshDatabase;

    protected CustomerBulkImportService $service;

    protected User $adminUser;

    protected User $createOnlyUser;

    protected User $editOnlyUser;

    protected User $salesPerson;

    protected Industry $industry;

    protected CustomerProfileGrade $grade;

    protected Country $country;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(CustomerBulkImportService::class);

        Permission::firstOrCreate(['name' => 'customer.create', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'customer.edit', 'guard_name' => 'web']);

        $this->adminUser = User::factory()->create(['is_super_admin' => true, 'is_active' => true]);

        $this->createOnlyUser = User::factory()->create(['is_super_admin' => false, 'is_active' => true]);
        $this->createOnlyUser->givePermissionTo('customer.create');

        $this->editOnlyUser = User::factory()->create(['is_super_admin' => false, 'is_active' => true]);
        $this->editOnlyUser->givePermissionTo('customer.edit');

        $this->salesPerson = User::factory()->create([
            'email' => 'sales@company.test',
            'is_active' => true,
        ]);

        $this->industry = Industry::create([
            'name' => 'Software',
            'code' => 'IND100',
            'is_active' => true,
        ]);

        $this->grade = CustomerProfileGrade::create([
            'name' => 'Enterprise',
            'code' => 'ENT',
            'is_active' => true,
        ]);

        $this->country = Country::create([
            'name' => 'United Arab Emirates',
            'code' => 'AE',
        ]);
    }

    public function test_creates_valid_new_customer_and_primary_contact_with_defaults(): void
    {
        $result = $this->service->processRow([
            'customer_code' => '',
            'name' => 'Acme Tech LLC',
            'email' => 'INFO@ACME.TEST',
            'industry' => 'IND100',
            'customer_profile_grade' => 'Enterprise',
            'website' => 'https://acme.test',
            'registered_country' => 'AE',
            'emirate' => 'Dubai',
            'google_map_link' => 'https://maps.google.com/?q=dubai',
            'company_address' => 'Business Bay, Dubai',
            'sales_person_email' => 'SALES@COMPANY.TEST',
            'new_to_company' => '',
            'is_active' => '',
            'primary_contact_name' => 'Jane Doe',
            'primary_contact_email' => 'JANE@ACME.TEST',
            'primary_contact_designation' => 'Director',
            'primary_contact_landline' => '041234567',
            'primary_contact_mobile' => '0501234567',
            'primary_contact_whatsapp' => '+971501234567',
        ], $this->createOnlyUser);

        $this->assertSame(CustomerBulkImportService::STATUS_CREATED, $result['status']);
        $this->assertNotEmpty($result['customer_code']);

        $customer = Customer::findOrFail($result['customer_id']);
        $this->assertSame('Acme Tech LLC', $customer->name);
        $this->assertSame('info@acme.test', $customer->email);
        $this->assertSame($this->industry->id, $customer->industry_id);
        $this->assertSame($this->grade->id, $customer->customer_profile_grade_id);
        $this->assertSame($this->country->id, $customer->registered_country_id);
        $this->assertSame('dubai', $customer->emirate);
        $this->assertSame($this->salesPerson->id, $customer->sales_person_id);
        $this->assertTrue($customer->new_to_company);
        $this->assertTrue($customer->is_active);
        $this->assertFalse($customer->login_enabled);
        $this->assertNull($customer->username);
        $this->assertSame($this->createOnlyUser->id, $customer->added_by);

        $contact = $customer->primaryContact;
        $this->assertNotNull($contact);
        $this->assertSame('Jane Doe', $contact->name);
        $this->assertSame('041234567', $contact->landline);
        $this->assertSame('0501234567', $contact->mobile);
        $this->assertSame('+971501234567', $contact->whatsapp);
        $this->assertTrue($contact->is_primary);
        $this->assertTrue($contact->is_active);
        $this->assertSame($this->createOnlyUser->id, $contact->added_by);
    }

    public function test_partially_updates_existing_customer_and_primary_contact_without_touching_secondary_contacts(): void
    {
        $customer = Customer::create([
            'customer_code' => 'CUS00025',
            'name' => 'ABC Trading LLC',
            'email' => 'info@abc.test',
            'website' => 'https://abc.test',
            'sales_person_id' => $this->salesPerson->id,
            'new_to_company' => true,
            'is_active' => true,
        ]);

        $primary = CustomerContact::create([
            'customer_id' => $customer->id,
            'name' => 'Original Primary',
            'email' => 'primary@abc.test',
            'mobile' => '0500000001',
            'is_primary' => true,
            'is_active' => true,
        ]);

        $secondary = CustomerContact::create([
            'customer_id' => $customer->id,
            'name' => 'Secondary Contact',
            'email' => 'secondary@abc.test',
            'is_primary' => false,
            'is_active' => true,
        ]);

        $result = $this->service->processRow([
            'customer_code' => 'CUS00025',
            'name' => '',
            'email' => 'sales@abc.test',
            'website' => '',
            'new_to_company' => 'No',
            'is_active' => '',
            'primary_contact_name' => '',
            'primary_contact_designation' => 'Operations Manager',
        ], $this->editOnlyUser);

        $this->assertSame(CustomerBulkImportService::STATUS_UPDATED, $result['status']);

        $customer->refresh();
        $this->assertSame('ABC Trading LLC', $customer->name);
        $this->assertSame('sales@abc.test', $customer->email);
        $this->assertSame('https://abc.test', $customer->website);
        $this->assertFalse($customer->new_to_company);
        $this->assertTrue($customer->is_active);
        $this->assertSame($this->editOnlyUser->id, $customer->updated_by);

        $primary->refresh();
        $this->assertSame('Original Primary', $primary->name);
        $this->assertSame('Operations Manager', $primary->designation);
        $this->assertSame('0500000001', $primary->mobile);

        $this->assertDatabaseHas('customer_contacts', [
            'id' => $secondary->id,
            'name' => 'Secondary Contact',
            'deleted_at' => null,
        ]);
    }

    public function test_creates_primary_contact_on_existing_customer_without_one_and_skips_unchanged_rows(): void
    {
        $customer = Customer::create([
            'customer_code' => 'CUS00030',
            'name' => 'No Contact Corp',
            'email' => 'hello@nocontact.test',
            'sales_person_id' => $this->salesPerson->id,
            'new_to_company' => true,
            'is_active' => true,
        ]);

        $createContactResult = $this->service->processRow([
            'customer_code' => 'CUS00030',
            'primary_contact_name' => 'Sam Lee',
            'primary_contact_mobile' => '0509998888',
        ], $this->editOnlyUser);

        $this->assertSame(CustomerBulkImportService::STATUS_UPDATED, $createContactResult['status']);
        $this->assertDatabaseHas('customer_contacts', [
            'customer_id' => $customer->id,
            'name' => 'Sam Lee',
            'is_primary' => 1,
        ]);

        $skipResult = $this->service->processRow([
            'customer_code' => 'CUS00030',
            'name' => 'No Contact Corp',
            'email' => 'hello@nocontact.test',
            'primary_contact_name' => 'Sam Lee',
        ], $this->editOnlyUser);

        $this->assertSame(CustomerBulkImportService::STATUS_SKIPPED, $skipResult['status']);
    }

    public function test_rejects_invalid_deleted_duplicate_and_unauthorized_rows(): void
    {
        $deletedCustomer = Customer::create([
            'customer_code' => 'CUS00040',
            'name' => 'Deleted Corp',
            'sales_person_id' => $this->salesPerson->id,
        ]);
        $deletedCustomer->delete();

        $activeCustomer = Customer::create([
            'customer_code' => 'CUS00041',
            'name' => 'Existing Corp',
            'email' => 'existing@corp.test',
            'sales_person_id' => $this->salesPerson->id,
        ]);

        // 1. Non-existent code
        $missing = $this->service->processRow(['customer_code' => 'CUS99999', 'name' => 'X'], $this->adminUser);
        $this->assertSame(CustomerBulkImportService::STATUS_FAILED, $missing['status']);

        // 2. Soft-deleted code
        $deleted = $this->service->processRow(['customer_code' => 'CUS00040', 'name' => 'X'], $this->adminUser);
        $this->assertSame(CustomerBulkImportService::STATUS_FAILED, $deleted['status']);

        // 3. Invalid master data
        $badMaster = $this->service->processRow([
            'name' => 'New Co',
            'sales_person_email' => 'missing@company.test',
            'primary_contact_name' => 'Bob',
            'primary_contact_email' => 'bob@newco.test',
        ], $this->adminUser);
        $this->assertSame(CustomerBulkImportService::STATUS_FAILED, $badMaster['status']);

        // 4. Missing required contact method
        $missingMethod = $this->service->processRow([
            'name' => 'New Co',
            'sales_person_email' => 'sales@company.test',
            'primary_contact_name' => 'Bob',
        ], $this->adminUser);
        $this->assertSame(CustomerBulkImportService::STATUS_FAILED, $missingMethod['status']);

        // 5. Create-only user attempting update
        $createOnlyUpdate = $this->service->processRow(['customer_code' => 'CUS00041', 'name' => 'Hacked'], $this->createOnlyUser);
        $this->assertSame(CustomerBulkImportService::STATUS_FAILED, $createOnlyUpdate['status']);

        // 6. Edit-only user attempting create
        $editOnlyCreate = $this->service->processRow([
            'name' => 'New Co',
            'sales_person_email' => 'sales@company.test',
            'primary_contact_name' => 'Bob',
            'primary_contact_email' => 'bob@newco.test',
        ], $this->editOnlyUser);
        $this->assertSame(CustomerBulkImportService::STATUS_FAILED, $editOnlyCreate['status']);

        // 7. Potential duplicate new customer by email
        $dup = $this->service->processRow([
            'name' => 'Another Name',
            'email' => 'EXISTING@CORP.TEST',
            'sales_person_email' => 'sales@company.test',
            'primary_contact_name' => 'Bob',
            'primary_contact_email' => 'bob@newco.test',
        ], $this->adminUser);
        $this->assertSame(CustomerBulkImportService::STATUS_FAILED, $dup['status']);

        $activeCustomer->refresh();
        $this->assertSame('Existing Corp', $activeCustomer->name);
    }

    public function test_rolls_back_customer_update_when_primary_contact_fails_due_to_multiple_primaries(): void
    {
        $customer = Customer::create([
            'customer_code' => 'CUS00050',
            'name' => 'Multi Primary Corp',
            'sales_person_id' => $this->salesPerson->id,
        ]);

        CustomerContact::create([
            'customer_id' => $customer->id,
            'name' => 'Primary 1',
            'email' => 'p1@multi.test',
            'is_primary' => true,
        ]);
        CustomerContact::create([
            'customer_id' => $customer->id,
            'name' => 'Primary 2',
            'email' => 'p2@multi.test',
            'is_primary' => true,
        ]);

        $result = $this->service->processRow([
            'customer_code' => 'CUS00050',
            'name' => 'Should Roll Back',
            'primary_contact_name' => 'Updated Primary',
        ], $this->adminUser);

        $this->assertSame(CustomerBulkImportService::STATUS_FAILED, $result['status']);
        $customer->refresh();
        $this->assertSame('Multi Primary Corp', $customer->name);
    }

    public function test_updates_inactive_primary_contact_preserving_status_and_creates_new_when_only_deleted_exists(): void
    {
        $customerWithInactive = Customer::create([
            'customer_code' => 'CUS00060',
            'name' => 'Inactive Primary Corp',
            'sales_person_id' => $this->salesPerson->id,
        ]);

        $inactivePrimary = CustomerContact::create([
            'customer_id' => $customerWithInactive->id,
            'name' => 'Inactive Contact',
            'email' => 'inactive@corp.test',
            'is_primary' => true,
            'is_active' => false,
        ]);

        $res1 = $this->service->processRow([
            'customer_code' => 'CUS00060',
            'primary_contact_designation' => 'Advisor',
        ], $this->editOnlyUser);

        $this->assertSame(CustomerBulkImportService::STATUS_UPDATED, $res1['status']);
        $this->assertSame(1, $customerWithInactive->contacts()->where('is_primary', true)->count());
        $inactivePrimary->refresh();
        $this->assertSame('Advisor', $inactivePrimary->designation);
        $this->assertFalse($inactivePrimary->is_active);

        $customerWithDeleted = Customer::create([
            'customer_code' => 'CUS00061',
            'name' => 'Deleted Primary Corp',
            'sales_person_id' => $this->salesPerson->id,
        ]);

        $deletedPrimary = CustomerContact::create([
            'customer_id' => $customerWithDeleted->id,
            'name' => 'Old Deleted Primary',
            'email' => 'deleted@corp.test',
            'is_primary' => true,
            'is_active' => true,
        ]);
        $deletedPrimary->delete();

        $res2 = $this->service->processRow([
            'customer_code' => 'CUS00061',
            'primary_contact_name' => 'Replacement Primary',
            'primary_contact_mobile' => '0507776666',
        ], $this->editOnlyUser);

        $this->assertSame(CustomerBulkImportService::STATUS_UPDATED, $res2['status']);
        $this->assertSame(1, $customerWithDeleted->contacts()->where('is_primary', true)->count());
        $this->assertSoftDeleted('customer_contacts', ['id' => $deletedPrimary->id]);
    }
}
