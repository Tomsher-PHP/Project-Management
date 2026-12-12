<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerProfileGrade;
use App\Models\Industry;
use App\Models\User;
use App\Services\CustomerBulkImportHandler;
use App\Services\CustomerBulkImportValidator;
use App\Services\CustomerImportService;
use App\Services\ProjectImportTrackingManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CustomerBulkImportEndToEndTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> */
    protected array $createdImportIds = [];

    protected User $importUser;

    protected User $otherUser;

    protected User $salesPerson;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'customer.create', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'customer.edit', 'guard_name' => 'web']);

        $this->importUser = User::factory()->create(['is_super_admin' => false, 'is_active' => true]);
        $this->importUser->givePermissionTo(['customer.create', 'customer.edit']);

        $this->otherUser = User::factory()->create(['is_super_admin' => false, 'is_active' => true]);
        $this->otherUser->givePermissionTo(['customer.create', 'customer.edit']);

        $this->salesPerson = User::factory()->create([
            'email' => 'sales@company.test',
            'is_active' => true,
        ]);

        Industry::create(['name' => 'Technology', 'code' => 'TECH01', 'is_active' => true]);
        CustomerProfileGrade::create(['name' => 'Gold', 'code' => 'GLD', 'is_active' => true]);
        Country::create(['name' => 'United Arab Emirates', 'code' => 'AE']);
    }

    protected function tearDown(): void
    {
        $tracking = app(ProjectImportTrackingManager::class);
        foreach ($this->createdImportIds as $id) {
            $tracking->deleteTrackingDirectory($id);
        }

        parent::tearDown();
    }

    public function test_resolves_handler_and_validator_and_processes_end_to_end_import_with_exports(): void
    {
        $importService = app(CustomerImportService::class);
        $this->assertInstanceOf(CustomerBulkImportHandler::class, $importService->resolveImportHandler('customers'));
        $this->assertSame(
            CustomerBulkImportValidator::class,
            $importService->resolveModule('customers', $this->importUser)['validator_class'] ?? null
        );

        // Existing customer to partially update (with secondary contact that must stay untouched)
        $existingForUpdate = Customer::create([
            'customer_code' => 'CUS00010',
            'name' => 'Update Target LLC',
            'email' => 'old@update.test',
            'website' => 'https://update.test',
            'sales_person_id' => $this->salesPerson->id,
            'new_to_company' => true,
            'is_active' => true,
        ]);
        $secondaryContact = CustomerContact::create([
            'customer_id' => $existingForUpdate->id,
            'name' => 'Secondary Untouched',
            'email' => 'sec@update.test',
            'is_primary' => false,
            'is_active' => true,
        ]);

        // Existing customer with identical values -> Skipped
        Customer::create([
            'customer_code' => 'CUS00011',
            'name' => 'Unchanged Corp',
            'email' => 'same@unchanged.test',
            'sales_person_id' => $this->salesPerson->id,
            'new_to_company' => true,
            'is_active' => true,
        ]);

        $tempPath = sys_get_temp_dir() . '/test_customers_import_' . uniqid() . '.xlsx';
        $this->buildWorkbook($tempPath, [
            // Row 2: Valid new customer + primary contact (leading zero & + prefix)
            [
                'customer_code' => '',
                'name' => 'Fresh Import LLC',
                'email' => 'hello@fresh.test',
                'industry' => 'TECH01',
                'customer_profile_grade' => 'GLD',
                'registered_country' => 'AE',
                'emirate' => 'Dubai',
                'sales_person_email' => 'sales@company.test',
                'primary_contact_name' => 'Alice Smith',
                'primary_contact_landline' => '041112233',
                'primary_contact_mobile' => '0501112233',
                'primary_contact_whatsapp' => '+971501112233',
            ],
            // Row 3: Existing customer partial update
            [
                'customer_code' => 'CUS00010',
                'email' => 'new@update.test',
                'new_to_company' => 'No',
                'primary_contact_name' => 'Updated Primary',
                'primary_contact_mobile' => '0509990000',
            ],
            // Row 4: Existing customer unchanged -> Skipped
            [
                'customer_code' => 'CUS00011',
                'name' => 'Unchanged Corp',
                'email' => 'same@unchanged.test',
            ],
            // Row 5: Invalid customer code -> Failed
            [
                'customer_code' => 'CUS99999',
                'name' => 'Missing Customer',
            ],
            // Row 6: Duplicate customer code in workbook -> Failed
            [
                'customer_code' => 'CUS00010',
                'name' => 'Duplicate Code Row',
            ],
            // Row 7: Invalid master data -> Failed
            [
                'name' => 'Bad Industry Corp',
                'industry' => 'NO_SUCH_IND',
                'sales_person_email' => 'sales@company.test',
                'primary_contact_name' => 'Bob',
                'primary_contact_email' => 'bob@bad.test',
            ],
            // Row 8: Formula cell -> Failed
            [
                'name' => '=SUM(1,2)',
                'sales_person_email' => 'sales@company.test',
                'primary_contact_name' => 'Formula Bob',
                'primary_contact_email' => 'f@bad.test',
            ],
            // Row 9: Completely empty row -> Ignored
            [],
        ]);

        $uploadedFile = new UploadedFile(
            $tempPath,
            'customers-test.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($this->importUser)
            ->postJson(route('customers.import.process', 'customers'), ['file' => $uploadedFile]);

        @unlink($tempPath);

        $response->assertStatus(202)->assertJsonPath('status', true);
        $importId = $response->json('data.id');
        $this->createdImportIds[] = $importId;

        // Ownership check: other user cannot access status or downloads
        $this->actingAs($this->otherUser)
            ->getJson(route('customers.import.status', ['module' => 'customers', 'import' => $importId]))
            ->assertStatus(403);

        // Status endpoint reflects accurate statistics
        $statusRes = $this->actingAs($this->importUser)
            ->getJson(route('customers.import.status', ['module' => 'customers', 'import' => $importId]))
            ->assertOk();

        $data = $statusRes->json('data');
        $this->assertSame(ProjectImportTrackingManager::STATUS_COMPLETED_WITH_ERRORS, $data['status']);
        $this->assertSame(7, $data['total_rows']);
        $this->assertSame(7, $data['processed_rows']);
        $this->assertSame(1, $data['created_rows']);
        $this->assertSame(1, $data['updated_rows']);
        $this->assertSame(1, $data['skipped_rows']);
        $this->assertSame(4, $data['failed_rows']);

        $createdCustomer = Customer::where('email', 'hello@fresh.test')->firstOrFail();
        $this->assertSame($createdCustomer->customer_code, $data['row_results'][0]['customer_code']);
        $this->assertSame('0501112233', $createdCustomer->primaryContact->mobile);
        $this->assertSame('+971501112233', $createdCustomer->primaryContact->whatsapp);

        // Secondary contact remains untouched
        $this->assertDatabaseHas('customer_contacts', [
            'id' => $secondaryContact->id,
            'name' => 'Secondary Untouched',
            'deleted_at' => null,
        ]);

        // Verify All Results workbook
        $allResultsRes = $this->actingAs($this->importUser)
            ->get(route('customers.import.download.results', ['module' => 'customers', 'import' => $importId]))
            ->assertOk();

        $allResultsFile = $allResultsRes->getFile()->getPathname();
        $allSpreadsheet = IOFactory::load($allResultsFile);
        $this->assertSame(['Customer Upload', 'Import Results'], $allSpreadsheet->getSheetNames());
        $uploadSheet = $allSpreadsheet->getSheetByName('Customer Upload');
        $this->assertSame($createdCustomer->customer_code, $uploadSheet->getCell('A2')->getValue());
        $this->assertSame('0501112233', $uploadSheet->getCell('R2')->getValue());
        $resultsSheet = $allSpreadsheet->getSheetByName('Import Results');
        $this->assertSame($createdCustomer->customer_code, $resultsSheet->getCell('B2')->getValue());

        // Verify Failed Rows workbook is directly re-importable
        $failedRes = $this->actingAs($this->importUser)
            ->get(route('customers.import.download.failed', ['module' => 'customers', 'import' => $importId]))
            ->assertOk();

        $failedFile = $failedRes->getFile()->getPathname();
        $failedSpreadsheet = IOFactory::load($failedFile);
        $this->assertSame(['Customer Upload', 'Failed Row Details'], $failedSpreadsheet->getSheetNames());

        $validatorCheck = app(CustomerBulkImportValidator::class)->validateWorkbook($failedFile);
        $this->assertTrue($validatorCheck['is_valid_structure']);
        $this->assertSame(4, $validatorCheck['total_rows']);
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     */
    protected function buildWorkbook(string $path, array $rows): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(CustomerBulkImportValidator::WORKSHEET_NAME);

        foreach (CustomerBulkImportValidator::EXPECTED_HEADERS as $col => $header) {
            $sheet->setCellValueExplicit($col . '1', $header, DataType::TYPE_STRING);
        }

        $headerToCol = array_flip(CustomerBulkImportValidator::EXPECTED_HEADERS);
        $rowNum = 2;
        foreach ($rows as $rowData) {
            foreach ($rowData as $key => $value) {
                if (isset($headerToCol[$key])) {
                    $sheet->setCellValueExplicit($headerToCol[$key] . $rowNum, $value, DataType::TYPE_STRING);
                }
            }
            $rowNum++;
        }

        (new Xlsx($spreadsheet))->save($path);
    }
}
