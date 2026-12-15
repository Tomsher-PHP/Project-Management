<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\DataSyncEntityMapping;
use App\Services\DataSync\CustomerMappingImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CustomerMappingImportServiceTest extends TestCase
{
    use RefreshDatabase;

    protected CustomerMappingImportService $service;

    protected ApiClient $apiClient;

    protected ApiClient $secondApiClient;

    protected Customer $customer;

    protected Customer $secondCustomer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(CustomerMappingImportService::class);

        $this->apiClient = ApiClient::create([
            'name' => 'CRM App',
            'key_id' => 'key_crm_001',
            'secret_hash' => Hash::make('secret_1'),
            'scopes' => [ApiClient::SCOPE_PROJECTS_WRITE],
            'is_active' => true,
        ]);

        $this->secondApiClient = ApiClient::create([
            'name' => 'ERP App',
            'key_id' => 'key_erp_002',
            'secret_hash' => Hash::make('secret_2'),
            'scopes' => [ApiClient::SCOPE_PROJECTS_WRITE],
            'is_active' => true,
        ]);

        $this->customer = Customer::create([
            'customer_code' => 'CUS00001',
            'name' => 'Acme Corporation',
            'email' => 'acme@example.com',
            'is_active' => true,
        ]);

        CustomerContact::create([
            'customer_id' => $this->customer->id,
            'name' => 'Jane Doe',
            'email' => 'jane@acme.test',
            'is_primary' => true,
            'is_active' => true,
        ]);

        $this->secondCustomer = Customer::create([
            'customer_code' => 'CUS00002',
            'name' => 'Beta LLC',
            'email' => 'beta@example.com',
            'is_active' => true,
        ]);
    }

    public function test_creates_mapping_with_either_or_both_external_identifiers_preserving_leading_zeros(): void
    {
        $res1 = $this->service->processRow([
            'api_key_id' => '  key_crm_001  ',
            'pms_customer_code' => ' CUS00001 ',
            'Customer Name' => 'Different Reference Name',
            'external_code' => ' 00123 ',
            'external_id' => '',
        ]);

        $this->assertSame('created', $res1['status']);
        $this->assertNotNull($res1['mapping_id']);

        $mapping1 = DataSyncEntityMapping::findOrFail($res1['mapping_id']);
        $this->assertSame('00123', $mapping1->external_code);
        $this->assertNull($mapping1->external_id);
        $this->assertSame($this->customer->id, $mapping1->local_id);

        // Customer and contacts must remain unchanged
        $this->customer->refresh();
        $this->assertSame('Acme Corporation', $this->customer->name);
        $this->assertSame('Jane Doe', $this->customer->contacts()->first()->name);

        // Create second mapping with both identifiers
        $res2 = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS00002',
            'Customer Name' => '',
            'external_code' => 'CRM-00002',
            'external_id' => '00502',
        ]);

        $this->assertSame('created', $res2['status']);
        $mapping2 = DataSyncEntityMapping::findOrFail($res2['mapping_id']);
        $this->assertSame('CRM-00002', $mapping2->external_code);
        $this->assertSame('00502', $mapping2->external_id);
    }

    public function test_enriches_existing_mapping_in_both_directions_and_by_local_id(): void
    {
        $mapping = DataSyncEntityMapping::create([
            'api_client_id' => $this->apiClient->id,
            'entity_type' => DataSyncEntityMapping::ENTITY_TYPE_CUSTOMER,
            'external_code' => 'CRM-00001',
            'external_id' => null,
            'local_id' => $this->customer->id,
        ]);

        // Enrich missing external_id via matching external_code
        $res = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS00001',
            'external_code' => 'CRM-00001',
            'external_id' => '501',
        ]);

        $this->assertSame('updated', $res['status']);
        $this->assertSame($mapping->id, $res['mapping_id']);
        $mapping->refresh();
        $this->assertSame('501', $mapping->external_id);

        // Reverse: external_id exists, external_code is null, match by local_id too
        $mapping2 = DataSyncEntityMapping::create([
            'api_client_id' => $this->apiClient->id,
            'entity_type' => DataSyncEntityMapping::ENTITY_TYPE_CUSTOMER,
            'external_code' => null,
            'external_id' => '601',
            'local_id' => $this->secondCustomer->id,
        ]);

        $res2 = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS00002',
            'external_code' => 'CRM-00002',
            'external_id' => null,
        ]);

        $this->assertSame('updated', $res2['status']);
        $this->assertSame($mapping2->id, $res2['mapping_id']);
        $mapping2->refresh();
        $this->assertSame('CRM-00002', $mapping2->external_code);
        $this->assertSame('601', $mapping2->external_id);
    }

    public function test_identical_mapping_and_empty_row_are_skipped_with_empty_distinction(): void
    {
        $emptyRes = $this->service->processRow([
            'api_key_id' => '  ',
            'pms_customer_code' => '',
            'Customer Name' => null,
            'external_code' => '',
            'external_id' => null,
        ]);

        $this->assertSame('skipped', $emptyRes['status']);
        $this->assertTrue($emptyRes['is_empty_row']);
        $this->assertNull($emptyRes['mapping_id']);

        $mapping = DataSyncEntityMapping::create([
            'api_client_id' => $this->apiClient->id,
            'entity_type' => DataSyncEntityMapping::ENTITY_TYPE_CUSTOMER,
            'external_code' => 'CRM-00001',
            'external_id' => '501',
            'local_id' => $this->customer->id,
        ]);

        // Reimport identical
        $dupRes = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS00001',
            'external_code' => 'CRM-00001',
            'external_id' => '501',
        ]);

        $this->assertSame('skipped', $dupRes['status']);
        $this->assertFalse($dupRes['is_empty_row']);
        $this->assertSame($mapping->id, $dupRes['mapping_id']);

        // Empty incoming identifier must preserve existing value
        $partialRes = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS00001',
            'external_code' => 'CRM-00001',
            'external_id' => '',
        ]);

        $this->assertSame('skipped', $partialRes['status']);
        $this->assertFalse($partialRes['is_empty_row']);
        $mapping->refresh();
        $this->assertSame('501', $mapping->external_id);
    }

    public function test_rejects_missing_external_identifiers_and_invalid_api_clients_and_customers(): void
    {
        // Missing both external_code and external_id
        $noExt = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS00001',
            'external_code' => '',
            'external_id' => null,
        ]);
        $this->assertSame('failed', $noExt['status']);

        // Non-existent API client
        $badClient = $this->service->processRow([
            'api_key_id' => 'non_existent_key',
            'pms_customer_code' => 'CUS00001',
            'external_code' => 'CRM-1',
        ]);
        $this->assertSame('failed', $badClient['status']);

        // Inactive API client
        $this->apiClient->update(['is_active' => false]);
        $inactiveClient = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS00001',
            'external_code' => 'CRM-1',
        ]);
        $this->assertSame('failed', $inactiveClient['status']);
        $this->apiClient->update(['is_active' => true]);

        // Expired API client
        $this->apiClient->update(['expires_at' => now()->subDay()]);
        $expiredClient = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS00001',
            'external_code' => 'CRM-1',
        ]);
        $this->assertSame('failed', $expiredClient['status']);
        $this->apiClient->update(['expires_at' => null]);

        // Missing scope
        $this->apiClient->update(['scopes' => [ApiClient::SCOPE_SETTINGS_READ]]);
        $noScopeClient = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS00001',
            'external_code' => 'CRM-1',
        ]);
        $this->assertSame('failed', $noScopeClient['status']);
        $this->apiClient->update(['scopes' => [ApiClient::SCOPE_PROJECTS_WRITE]]);

        // Soft-deleted API client
        $this->apiClient->delete();
        $deletedClient = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS00001',
            'external_code' => 'CRM-1',
        ]);
        $this->assertSame('failed', $deletedClient['status']);
        $this->apiClient->restore();

        // Invalid PMS customer code
        $badCustomer = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS99999',
            'external_code' => 'CRM-1',
        ]);
        $this->assertSame('failed', $badCustomer['status']);

        // Soft-deleted PMS customer
        $this->customer->delete();
        $deletedCustomer = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS00001',
            'external_code' => 'CRM-1',
        ]);
        $this->assertSame('failed', $deletedCustomer['status']);
    }

    public function test_rejects_conflicting_mappings_and_allows_multiple_api_clients(): void
    {
        DataSyncEntityMapping::create([
            'api_client_id' => $this->apiClient->id,
            'entity_type' => DataSyncEntityMapping::ENTITY_TYPE_CUSTOMER,
            'external_code' => 'CRM-00001',
            'external_id' => '501',
            'local_id' => $this->customer->id,
        ]);

        // 7.4 External identifier belongs to another PMS customer
        $otherCust = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS00002',
            'external_code' => 'CRM-00001',
            'external_id' => '501',
        ]);
        $this->assertSame('failed', $otherCust['status']);

        // 7.5 Existing customer has conflicting external identifiers
        $conflictLocal = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS00001',
            'external_code' => 'CRM-00999',
            'external_id' => '999',
        ]);
        $this->assertSame('failed', $conflictLocal['status']);

        // 7.6 External code and external id resolve to different mappings
        DataSyncEntityMapping::create([
            'api_client_id' => $this->apiClient->id,
            'entity_type' => DataSyncEntityMapping::ENTITY_TYPE_CUSTOMER,
            'external_code' => 'CRM-00002',
            'external_id' => '502',
            'local_id' => $this->secondCustomer->id,
        ]);

        $crossConflict = $this->service->processRow([
            'api_key_id' => 'key_crm_001',
            'pms_customer_code' => 'CUS00001',
            'external_code' => 'CRM-00001',
            'external_id' => '502',
        ]);
        $this->assertSame('failed', $crossConflict['status']);

        // 7.7 Same customer mapped to a second API client (even with same external identifier)
        $multiClient = $this->service->processRow([
            'api_key_id' => 'key_erp_002',
            'pms_customer_code' => 'CUS00001',
            'external_code' => 'CRM-00001',
            'external_id' => '501',
        ]);
        $this->assertSame('created', $multiClient['status']);
    }
}
