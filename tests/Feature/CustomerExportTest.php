<?php

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerProfileGrade;
use App\Models\Industry;
use App\Models\User;
use App\Services\CustomerServices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CustomerExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $authorizedUser;

    protected User $unauthorizedUser;

    protected function setUp(): void
    {
        parent::setUp();

        Configuration::create([
            'company_name' => 'Test Company',
            'email' => 'admin@example.com',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('customer.view', 'web');
        Permission::findOrCreate('customer.export', 'web');

        $this->authorizedUser = User::factory()->create([
            'is_active' => true,
            'delete_status' => false,
        ]);
        $this->authorizedUser->givePermissionTo(['customer.view', 'customer.export']);

        $this->unauthorizedUser = User::factory()->create([
            'is_active' => true,
            'delete_status' => false,
        ]);
        $this->unauthorizedUser->givePermissionTo(['customer.view']);
    }

    public function test_export_permission_is_enforced_on_ui_and_endpoint(): void
    {
        $this->actingAs($this->unauthorizedUser)
            ->get(route('customers.index'))
            ->assertOk()
            ->assertDontSee('data-customer-export-open', false);

        $this->actingAs($this->unauthorizedUser)
            ->get(route('customers.export'))
            ->assertRedirect();

        $this->actingAs($this->unauthorizedUser)
            ->getJson(route('customers.export'))
            ->assertForbidden();

        $this->actingAs($this->authorizedUser)
            ->get(route('customers.index'))
            ->assertOk()
            ->assertSee('data-customer-export-open', false)
            ->assertSee('Export Customers');
    }

    public function test_export_with_all_columns_selected_exports_expected_data_and_formatting(): void
    {
        $industry = Industry::create(['name' => 'Technology', 'sort_order' => 1, 'is_active' => true]);
        $grade = CustomerProfileGrade::create(['name' => 'Enterprise', 'code' => 'ENT', 'sort_order' => 1, 'is_active' => true]);
        $country = Country::create(['name' => 'United Arab Emirates', 'code' => 'AE']);
        $salesPerson = User::factory()->create([
            'email' => 'sales@example.com',
            'is_active' => true,
            'delete_status' => false,
        ]);

        $customer = Customer::create([
            'customer_code' => '00123',
            'name' => '=CMD|calc',
            'email' => 'info@acme.test',
            'industry_id' => $industry->id,
            'customer_profile_grade_id' => $grade->id,
            'website' => 'https://acme.test',
            'registered_country_id' => $country->id,
            'emirate' => 'dubai',
            'google_map_link' => 'https://maps.example.com/acme',
            'company_address' => '123 Business Bay, Dubai',
            'sales_person_id' => $salesPerson->id,
            'login_enabled' => true,
            'username' => 'acme_user',
            'password' => 'SuperSecret123!',
            'is_active' => true,
        ]);

        CustomerContact::create([
            'customer_id' => $customer->id,
            'name' => 'Alice Primary',
            'email' => 'alice@acme.test',
            'designation' => 'CTO',
            'landline' => '041234567',
            'mobile' => '+971501234567',
            'whatsapp' => '00971501234567',
            'is_primary' => true,
            'is_active' => true,
        ]);

        CustomerContact::create([
            'customer_id' => $customer->id,
            'name' => 'Bob Secondary',
            'email' => 'bob@acme.test',
            'designation' => 'Manager',
            'is_primary' => false,
            'is_active' => true,
        ]);

        $allColumns = array_keys(app(CustomerServices::class)->getExportColumnDefinitions());

        $response = $this->actingAs($this->authorizedUser)
            ->get(route('customers.export', ['columns' => $allColumns]));

        $response->assertOk();
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertMatchesRegularExpression('/customers_export_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.xlsx/', $disposition);

        $spreadsheet = IOFactory::load($response->getFile()->getPathname());
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertSame(2, $sheet->getHighestRow());
        $this->assertTrue($sheet->getStyle('A1')->getFont()->getBold());

        // Headings
        $this->assertSame('Customer Code', $sheet->getCell('A1')->getValue());
        $this->assertSame('Customer Name', $sheet->getCell('B1')->getValue());
        $this->assertSame('Primary Contact WhatsApp', $sheet->getCell('S1')->getValue());

        // Data row (Customer Code, Formula sanitization, Readable relations, Yes/No, Primary Contact only)
        $this->assertSame('00123', $sheet->getCell('A2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
        $this->assertSame("'=CMD|calc", $sheet->getCell('B2')->getValue());
        $this->assertSame('info@acme.test', $sheet->getCell('C2')->getValue());
        $this->assertSame('Technology', $sheet->getCell('D2')->getValue());
        $this->assertSame('Enterprise', $sheet->getCell('E2')->getValue());
        $this->assertSame('https://acme.test', $sheet->getCell('F2')->getValue());
        $this->assertSame('United Arab Emirates', $sheet->getCell('G2')->getValue());
        $this->assertSame('Dubai', $sheet->getCell('H2')->getValue());
        $this->assertSame('https://maps.example.com/acme', $sheet->getCell('I2')->getValue());
        $this->assertSame('123 Business Bay, Dubai', $sheet->getCell('J2')->getValue());
        $this->assertSame('sales@example.com', $sheet->getCell('K2')->getValue());
        $this->assertSame('Yes', $sheet->getCell('L2')->getValue());
        $this->assertSame('acme_user', $sheet->getCell('M2')->getValue());
        $this->assertSame('Alice Primary', $sheet->getCell('N2')->getValue());
        $this->assertSame('alice@acme.test', $sheet->getCell('O2')->getValue());
        $this->assertSame('CTO', $sheet->getCell('P2')->getValue());
        $this->assertSame('041234567', $sheet->getCell('Q2')->getValue());
        $this->assertSame('+971501234567', $sheet->getCell('R2')->getValue());
        $this->assertSame('00971501234567', $sheet->getCell('S2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('Q2')->getDataType());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('R2')->getDataType());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('S2')->getDataType());
    }

    public function test_export_with_customised_columns_and_backend_mandatory_enforcement(): void
    {
        $salesPerson = User::factory()->create(['is_active' => true, 'delete_status' => false]);

        Customer::create([
            'customer_code' => 'CUS00010',
            'name' => 'Custom Export Co',
            'email' => 'custom@example.com',
            'sales_person_id' => $salesPerson->id,
            'login_enabled' => false,
            'is_active' => true,
        ]);

        // Submit only optional columns in reverse order; mandatory columns must still be first two.
        $response = $this->actingAs($this->authorizedUser)
            ->get(route('customers.export', [
                'columns' => ['login_enabled', 'email'],
            ]));

        $response->assertOk();
        $sheet = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();

        $this->assertSame('Customer Code', $sheet->getCell('A1')->getValue());
        $this->assertSame('Customer Name', $sheet->getCell('B1')->getValue());
        $this->assertSame('Customer Email', $sheet->getCell('C1')->getValue());
        $this->assertSame('Login Enabled', $sheet->getCell('D1')->getValue());
        $this->assertSame('D', $sheet->getHighestColumn());

        $this->assertSame('CUS00010', $sheet->getCell('A2')->getValue());
        $this->assertSame('Custom Export Co', $sheet->getCell('B2')->getValue());
        $this->assertSame('custom@example.com', $sheet->getCell('C2')->getValue());
        $this->assertSame('No', $sheet->getCell('D2')->getValue());

        // Submit empty columns array: mandatory columns must still be exported.
        $mandatoryOnlyResponse = $this->actingAs($this->authorizedUser)
            ->get(route('customers.export', ['columns' => []]));

        $mandatoryOnlyResponse->assertOk();
        $mandatorySheet = IOFactory::load($mandatoryOnlyResponse->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('B', $mandatorySheet->getHighestColumn());
        $this->assertSame('Customer Code', $mandatorySheet->getCell('A1')->getValue());
        $this->assertSame('Customer Name', $mandatorySheet->getCell('B1')->getValue());
    }

    public function test_export_handles_customers_without_primary_contacts_and_respects_filters(): void
    {
        $salesPerson = User::factory()->create(['is_active' => true, 'delete_status' => false]);

        Customer::create([
            'customer_code' => 'CUS00021',
            'name' => 'Alpha Without Contact',
            'sales_person_id' => $salesPerson->id,
            'is_active' => true,
        ]);

        Customer::create([
            'customer_code' => 'CUS00022',
            'name' => 'Beta Filtered Out',
            'sales_person_id' => $salesPerson->id,
            'is_active' => false,
        ]);

        $response = $this->actingAs($this->authorizedUser)
            ->get(route('customers.export', [
                'is_active' => '1',
                'columns' => ['primary_contact_name', 'primary_contact_email'],
            ]));

        $response->assertOk();
        $sheet = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();

        $this->assertSame(2, $sheet->getHighestRow());
        $this->assertSame('CUS00021', $sheet->getCell('A2')->getValue());
        $this->assertSame('Alpha Without Contact', $sheet->getCell('B2')->getValue());
        $this->assertSame('', (string) $sheet->getCell('C2')->getValue());
        $this->assertSame('', (string) $sheet->getCell('D2')->getValue());
    }

    public function test_export_rejects_invalid_or_unsupported_columns(): void
    {
        $response = $this->actingAs($this->authorizedUser)
            ->getJson(route('customers.export', [
                'columns' => ['customer_code', 'password'],
            ]));

        $response->assertStatus(422)
            ->assertJsonValidationErrors('columns');
    }
}
