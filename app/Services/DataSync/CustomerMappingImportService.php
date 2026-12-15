<?php

namespace App\Services\DataSync;

use App\Models\ApiClient;
use App\Models\Customer;
use App\Models\DataSyncEntityMapping;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class CustomerMappingImportService
{
    public const STATUS_CREATED = 'created';

    public const STATUS_UPDATED = 'updated';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_FAILED = 'failed';

    public const MAX_IDENTIFIER_LENGTH = 255;

    public function __construct(
        protected ExternalEntityMappingService $mappingService
    ) {}

    /**
     * Process an individual Excel row for customer mapping import.
     *
     * @param  array<string, mixed>  $row
     * @return array{status: string, message: string, mapping_id: int|null, is_empty_row?: bool}
     */
    public function processRow(array $row): array
    {
        $validation = $this->validateRow($row);

        if (! $validation['valid']) {
            return $this->failedResult($validation['message']);
        }

        if ($validation['empty']) {
            return [
                'status' => self::STATUS_SKIPPED,
                'is_empty_row' => true,
                'message' => 'Empty row skipped.',
                'mapping_id' => null,
            ];
        }

        $data = $validation['data'];

        $apiClientResult = $this->resolveApiClient($data['api_key_id']);
        if ($apiClientResult['api_client'] === null) {
            return $this->failedResult($apiClientResult['error']);
        }

        $customerResult = $this->resolveCustomer($data['pms_customer_code']);
        if ($customerResult['customer'] === null) {
            return $this->failedResult($customerResult['error']);
        }

        try {
            return $this->syncMapping(
                $apiClientResult['api_client'],
                $customerResult['customer'],
                $data['external_code'],
                $data['external_id']
            );
        } catch (ConflictHttpException $e) {
            return $this->failedResult($e->getMessage());
        } catch (QueryException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Customer mapping import row processing failed.', [
                'api_client_id' => $apiClientResult['api_client']->id,
                'pms_customer_code' => $data['pms_customer_code'],
                'error' => $e->getMessage(),
            ]);

            return $this->failedResult('An unexpected error occurred while processing the customer mapping.');
        }
    }

    /**
     * Validate and normalise an individual Excel row.
     *
     * @param  array<string, mixed>  $row
     * @return array{valid: bool, empty: bool, message: string|null, data: array{api_key_id: string, pms_customer_code: string, external_code: string|null, external_id: string|null}|null}
     */
    public function validateRow(array $row): array
    {
        $apiKeyId = $this->normalizeCell($row['api_key_id'] ?? null);
        $pmsCustomerCode = $this->normalizeCell($row['pms_customer_code'] ?? null);
        $customerName = $this->normalizeCell($row['Customer Name'] ?? ($row['customer_name'] ?? null));
        $externalCode = $this->normalizeCell($row['external_code'] ?? null);
        $externalId = $this->normalizeCell($row['external_id'] ?? null);

        if ($apiKeyId === null && $pmsCustomerCode === null && $customerName === null && $externalCode === null && $externalId === null) {
            return [
                'valid' => true,
                'empty' => true,
                'message' => null,
                'data' => null,
            ];
        }

        if ($apiKeyId === null) {
            return $this->invalidRow('The api_key_id field is required.');
        }

        if (mb_strlen($apiKeyId) > self::MAX_IDENTIFIER_LENGTH) {
            return $this->invalidRow('The api_key_id must not exceed 255 characters.');
        }

        if ($pmsCustomerCode === null) {
            return $this->invalidRow('The pms_customer_code field is required.');
        }

        if (mb_strlen($pmsCustomerCode) > self::MAX_IDENTIFIER_LENGTH) {
            return $this->invalidRow('The pms_customer_code must not exceed 255 characters.');
        }

        if ($externalCode === null && $externalId === null) {
            return $this->invalidRow('Either external_code or external_id is required.');
        }

        if ($externalCode !== null && mb_strlen($externalCode) > self::MAX_IDENTIFIER_LENGTH) {
            return $this->invalidRow('The external_code must not exceed 255 characters.');
        }

        if ($externalId !== null && mb_strlen($externalId) > self::MAX_IDENTIFIER_LENGTH) {
            return $this->invalidRow('The external_id must not exceed 255 characters.');
        }

        return [
            'valid' => true,
            'empty' => false,
            'message' => null,
            'data' => [
                'api_key_id' => $apiKeyId,
                'pms_customer_code' => $pmsCustomerCode,
                'external_code' => $externalCode,
                'external_id' => $externalId,
            ],
        ];
    }

    /**
     * Resolve and validate the external application API client by key_id.
     *
     * @return array{api_client: ApiClient|null, error: string|null}
     */
    public function resolveApiClient(string $apiKeyId): array
    {
        $apiClient = ApiClient::withTrashed()
            ->where('key_id', $apiKeyId)
            ->first();

        if (! $apiClient) {
            return ['api_client' => null, 'error' => "API client '{$apiKeyId}' does not exist."];
        }

        if ($apiClient->trashed()) {
            return ['api_client' => null, 'error' => "API client '{$apiKeyId}' has been deleted."];
        }

        if (! $apiClient->is_active) {
            return ['api_client' => null, 'error' => "API client '{$apiKeyId}' is inactive."];
        }

        if ($apiClient->expires_at !== null && $apiClient->expires_at->isPast()) {
            return ['api_client' => null, 'error' => "API client '{$apiKeyId}' has expired."];
        }

        if (! $apiClient->hasScope(ApiClient::SCOPE_PROJECTS_WRITE)) {
            return ['api_client' => null, 'error' => "API client '{$apiKeyId}' does not have the required sync scope."];
        }

        return ['api_client' => $apiClient, 'error' => null];
    }

    /**
     * Resolve an existing non-deleted PMS customer by customer_code.
     *
     * @return array{customer: Customer|null, error: string|null}
     */
    public function resolveCustomer(string $pmsCustomerCode): array
    {
        $customer = Customer::query()
            ->where('customer_code', $pmsCustomerCode)
            ->first();

        if (! $customer) {
            return ['customer' => null, 'error' => "PMS customer code '{$pmsCustomerCode}' does not exist."];
        }

        return ['customer' => $customer, 'error' => null];
    }

    /**
     * Coordinate mapping creation, enrichment, and conflict detection atomically.
     *
     * @return array{status: string, message: string, mapping_id: int|null, is_empty_row?: bool}
     *
     * @throws ConflictHttpException
     */
    public function syncMapping(
        ApiClient $apiClient,
        Customer $customer,
        ?string $externalCode,
        ?string $externalId
    ): array {
        return DB::transaction(function () use ($apiClient, $customer, $externalCode, $externalId) {
            // Lock the parent customer row to serialize concurrent mapping writes for the same customer
            $lockedCustomer = Customer::query()->lockForUpdate()->find($customer->id);
            if (! $lockedCustomer) {
                return $this->failedResult("PMS customer code '{$customer->customer_code}' does not exist.");
            }

            $externalMapping = $this->mappingService->resolveCustomerMapping(
                $apiClient->id,
                $externalCode,
                $externalId
            );

            $localMappings = $this->mappingService->findMappingsByLocalId(
                $apiClient->id,
                DataSyncEntityMapping::ENTITY_TYPE_CUSTOMER,
                (int) $lockedCustomer->id
            );

            if ($localMappings->count() > 1) {
                return $this->failedResult('Multiple existing mappings found for this customer and API client.');
            }

            if ($externalMapping !== null) {
                if ((int) $externalMapping->local_id !== (int) $lockedCustomer->id) {
                    return $this->failedResult('External identifier already belongs to another PMS customer.');
                }

                $needsEnrichment = ($externalMapping->external_code === null && $externalCode !== null)
                    || ($externalMapping->external_id === null && $externalId !== null);

                if ($needsEnrichment) {
                    $updated = $this->mappingService->enrichMapping($externalMapping, $externalCode, $externalId);

                    return [
                        'status' => self::STATUS_UPDATED,
                        'message' => 'Customer mapping updated successfully.',
                        'mapping_id' => $updated->id,
                    ];
                }

                return [
                    'status' => self::STATUS_SKIPPED,
                    'is_empty_row' => false,
                    'message' => 'Customer mapping already exists.',
                    'mapping_id' => $externalMapping->id,
                ];
            }

            if ($localMappings->count() === 1) {
                /** @var DataSyncEntityMapping $localMapping */
                $localMapping = $localMappings->first();

                if ($localMapping->external_code !== null && $externalCode !== null && $localMapping->external_code !== $externalCode) {
                    return $this->failedResult('Customer already has a conflicting external_code mapped for this API client.');
                }

                if ($localMapping->external_id !== null && $externalId !== null && $localMapping->external_id !== $externalId) {
                    return $this->failedResult('Customer already has a conflicting external_id mapped for this API client.');
                }

                $needsEnrichment = ($localMapping->external_code === null && $externalCode !== null)
                    || ($localMapping->external_id === null && $externalId !== null);

                if ($needsEnrichment) {
                    $updated = $this->mappingService->enrichMapping($localMapping, $externalCode, $externalId);

                    return [
                        'status' => self::STATUS_UPDATED,
                        'message' => 'Customer mapping updated successfully.',
                        'mapping_id' => $updated->id,
                    ];
                }

                return [
                    'status' => self::STATUS_SKIPPED,
                    'is_empty_row' => false,
                    'message' => 'Customer mapping already exists.',
                    'mapping_id' => $localMapping->id,
                ];
            }

            $created = $this->mappingService->createMapping(
                $apiClient->id,
                DataSyncEntityMapping::ENTITY_TYPE_CUSTOMER,
                $externalCode,
                $externalId,
                (int) $lockedCustomer->id
            );

            return [
                'status' => self::STATUS_CREATED,
                'message' => 'Customer mapping created successfully.',
                'mapping_id' => $created->id,
            ];
        });
    }

    /**
     * Normalize an Excel cell value to a trimmed string or null, preserving leading zeros.
     */
    protected function normalizeCell(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return $this->mappingService->sanitizeIdentifier((string) $value);
    }

    /**
     * Build a validation-failure array for validateRow().
     *
     * @return array{valid: false, empty: false, message: string, data: null}
     */
    protected function invalidRow(string $message): array
    {
        return [
            'valid' => false,
            'empty' => false,
            'message' => $message,
            'data' => null,
        ];
    }

    /**
     * Build a failed row-processing response.
     *
     * @return array{status: string, message: string, mapping_id: null}
     */
    protected function failedResult(string $message): array
    {
        return [
            'status' => self::STATUS_FAILED,
            'message' => $message,
            'mapping_id' => null,
        ];
    }
}
