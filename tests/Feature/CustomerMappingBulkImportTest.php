<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Customer;
use App\Models\DataSyncEntityMapping;
use App\Models\User;
use App\Services\ProjectImportTrackingManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CustomerMappingBulkImportTest extends TestCase
{
    use RefreshDatabase;

    protected User $authorizedUser;

    protected User $unauthorizedUser;

    protected ApiClient $apiClient;

    protected Customer $customer1;

    protected Customer $customer2;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'customer.create', 'guard_name' => 'web']);

        $this->authorizedUser = User::factory()->create(['is_super_admin' => false]);
        $this->authorizedUser->givePermissionTo('customer.create');

        $this->unauthorizedUser = User::factory()->create(['is_super_admin' => false]);

        $this->apiClient = ApiClient::create([
            'name' => 'CRM Integration',
            'key_id' => 'key_crm_bulk_1',
            'secret_hash' => Hash::make('secret_bulk_1'),
            'scopes' => [ApiClient::SCOPE_PROJECTS_WRITE],
            'is_active' => true,
        ]);

        $this->customer1 = Customer::create([
            'customer_code' => 'CUS00001',
            'name' => 'Acme Corp',
            'is_active' => true,
        ]);

        $this->customer2 = Customer::create([
            'customer_code' => 'CUS00002',
            'name' => 'Beta Corp',
            'is_active' => true,
        ]);
    }

    public function test_permission_enforcement_on_upload_status_history_and_downloads(): void
    {
        $xlsxFile = $this->createTestWorkbook([
            ['key_crm_bulk_1', 'CUS00001', 'Acme Corp', '00101', '00201'],
        ]);

        $this->actingAs($this->unauthorizedUser)
            ->post(route('customers.import.process', 'customer_mapping_import'), ['file' => $xlsxFile])
            ->assertStatus(403);

        $this->actingAs($this->unauthorizedUser)
            ->getJson(route('customers.import.history'))
            ->assertStatus(403);

        $this->actingAs($this->unauthorizedUser)
            ->getJson(route('customers.import.status', ['module' => 'customer_mapping_import', 'import' => 'fake-id']))
            ->assertStatus(403);

        $this->actingAs($this->unauthorizedUser)
            ->get(route('customers.import.download.failed', ['module' => 'customer_mapping_import', 'import' => 'fake-id']))
            ->assertStatus(403);

        $this->actingAs($this->unauthorizedUser)
            ->get(route('customers.import.download.results', ['module' => 'customer_mapping_import', 'import' => 'fake-id']))
            ->assertStatus(403);
    }

    public function test_bulk_import_processes_valid_duplicate_formula_and_invalid_rows_preserving_leading_zeros(): void
    {
        // Pre-existing mapping for customer2 (to test identical skip)
        DataSyncEntityMapping::create([
            'api_client_id' => $this->apiClient->id,
            'entity_type' => DataSyncEntityMapping::ENTITY_TYPE_CUSTOMER,
            'external_code' => 'CRM-002',
            'external_id' => '902',
            'local_id' => $this->customer2->id,
        ]);

        $xlsxFile = $this->createTestWorkbook([
            // Row 2: Valid create with leading zeros
            ['key_crm_bulk_1', 'CUS00001', 'Acme Reference', '00123', '00456'],
            // Row 3: Duplicate identical (skipped)
            ['key_crm_bulk_1', 'CUS00002', 'Beta Reference', 'CRM-002', '902'],
            // Row 4: Formula in identifier column (failed)
            ['key_crm_bulk_1', 'CUS00001', 'Acme Formula', '=1+1', '777'],
            // Row 5: Non-existent customer (failed)
            ['key_crm_bulk_1', 'CUS99999', 'Ghost Corp', 'CRM-999', '999'],
            // Completely empty row (excluded from statistics)
            ['', '', '', '', ''],
        ]);

        $response = $this->actingAs($this->authorizedUser)
            ->postJson(route('customers.import.process', 'customer_mapping_import'), [
                'file' => $xlsxFile,
            ]);

        $response->assertStatus(202)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.module_key', 'customer_mapping_import');

        $importId = $response->json('data.id');

        // Verify status endpoint
        $statusResponse = $this->actingAs($this->authorizedUser)
            ->getJson(route('customers.import.status', ['module' => 'customer_mapping_import', 'import' => $importId]));

        $statusResponse->assertOk()
            ->assertJsonPath('data.status', ProjectImportTrackingManager::STATUS_COMPLETED_WITH_ERRORS)
            ->assertJsonPath('data.total_rows', 4)
            ->assertJsonPath('data.processed_rows', 4)
            ->assertJsonPath('data.created_rows', 1)
            ->assertJsonPath('data.updated_rows', 0)
            ->assertJsonPath('data.skipped_rows', 1)
            ->assertJsonPath('data.failed_rows', 2)
            ->assertJsonPath('data.is_finished', true);

        // Verify leading zeros preserved in database
        $createdMapping = DataSyncEntityMapping::where('local_id', $this->customer1->id)->firstOrFail();
        $this->assertSame('00123', $createdMapping->external_code);
        $this->assertSame('00456', $createdMapping->external_id);

        // Verify history endpoint includes this import
        $this->actingAs($this->authorizedUser)
            ->getJson(route('customers.import.history'))
            ->assertOk()
            ->assertJsonFragment(['id' => $importId]);

        // Verify Failed Rows download
        $failedDownload = $this->actingAs($this->authorizedUser)
            ->get(route('customers.import.download.failed', ['module' => 'customer_mapping_import', 'import' => $importId]));
        $failedDownload->assertOk();

        $failedSpreadsheet = IOFactory::load($failedDownload->getFile()->getPathname());
        $this->assertNotNull($failedSpreadsheet->getSheetByName('Customer Mapping Upload'));
        $detailsSheet = $failedSpreadsheet->getSheetByName('Failed Row Details');
        $this->assertNotNull($detailsSheet);
        $this->assertSame('Row', $detailsSheet->getCell('F1')->getValue());
        $this->assertSame('Error', $detailsSheet->getCell('G1')->getValue());
        $this->assertSame('4', (string) $detailsSheet->getCell('F2')->getValue());
        $this->assertStringContainsString('Formula', (string) $detailsSheet->getCell('G2')->getValue());

        // Verify All Results download
        $allDownload = $this->actingAs($this->authorizedUser)
            ->get(route('customers.import.download.results', ['module' => 'customer_mapping_import', 'import' => $importId]));
        $allDownload->assertOk();

        $allSpreadsheet = IOFactory::load($allDownload->getFile()->getPathname());
        $allSheet = $allSpreadsheet->getSheetByName('Import Results');
        $this->assertNotNull($allSheet);
        $this->assertSame('00123', (string) $allSheet->getCell('E2')->getValue());
        $this->assertSame('Created', (string) $allSheet->getCell('G2')->getValue());

        // Cleanup tracking directory created during test
        app(ProjectImportTrackingManager::class)->deleteTrackingDirectory($importId);
    }

    /**
     * Build a temporary .xlsx UploadedFile with the Customer Mapping Upload worksheet.
     *
     * @param  array<int, array<int, string>>  $rows
     */
    protected function createTestWorkbook(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Customer Mapping Upload');

        $headers = ['api_key_id', 'pms_customer_code', 'Customer Name', 'external_code', 'external_id'];
        foreach ($headers as $idx => $header) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValueExplicit($col . '1', $header, DataType::TYPE_STRING);
        }

        $rowNum = 2;
        foreach ($rows as $rowValues) {
            foreach ($rowValues as $idx => $val) {
                $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
                if (str_starts_with((string) $val, '=')) {
                    $sheet->setCellValue($col . $rowNum, $val);
                } else {
                    $sheet->setCellValueExplicit($col . $rowNum, (string) $val, DataType::TYPE_STRING);
                }
            }
            $rowNum++;
        }

        $tmpPath = sys_get_temp_dir() . '/test_customer_mapping_' . uniqid() . '.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tmpPath);

        return new UploadedFile(
            $tmpPath,
            'customer_mapping_test.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }
}
