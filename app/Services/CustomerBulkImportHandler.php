<?php

namespace App\Services;

use App\Models\User;
use App\Services\Contracts\CustomerImportHandlerInterface;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CustomerBulkImportHandler implements CustomerImportHandlerInterface
{
    public const CHUNK_SIZE = 100;

    public function __construct(
        protected CustomerBulkImportValidator $validator,
        protected CustomerBulkImportService $bulkImportService,
        protected CustomerImportService $customerImportService,
        protected ProjectImportTrackingManager $trackingManager
    ) {}

    /**
     * Process the queued Customers Bulk Import workbook in chunks.
     */
    public function process(string $importId): void
    {
        $meta = $this->trackingManager->getTracking($importId);
        if (! $meta) {
            throw new \RuntimeException("Import tracking record not found or expired for ID: {$importId}");
        }

        $filePath = $meta['file_path'] ?? '';
        if (! $filePath || ! Storage::disk(ProjectImportTrackingManager::DISK)->exists($filePath)) {
            throw new FileNotFoundException("Customer bulk import file not found: {$filePath}");
        }

        $importUser = User::withTrashed()->find((int) ($meta['user_id'] ?? 0));
        $moduleConfig = config('customer_constants.customer_import_modules.customers', []);

        if (
            ! $importUser
            || $importUser->trashed()
            || ! $importUser->is_active
            || ! $this->customerImportService->userHasModulePermission($importUser, $moduleConfig)
        ) {
            $this->trackingManager->updateTracking($importId, [
                'status' => ProjectImportTrackingManager::STATUS_FAILED,
                'error_message' => 'The importing user is inactive, deleted, or no longer authorized for Customers Import.',
                'completed_at' => now()->toIso8601String(),
            ]);

            return;
        }

        $fullPath = Storage::disk(ProjectImportTrackingManager::DISK)->path($filePath);

        $this->trackingManager->updateTracking($importId, [
            'status' => ProjectImportTrackingManager::STATUS_PROCESSING,
            'started_at' => now()->toIso8601String(),
        ]);

        $validation = $this->validator->validateWorkbook($fullPath);
        if (! $validation['is_valid_structure']) {
            $this->trackingManager->updateTracking($importId, [
                'status' => ProjectImportTrackingManager::STATUS_FAILED,
                'error_message' => $validation['structure_error'] ?? 'Invalid workbook structure.',
                'completed_at' => now()->toIso8601String(),
            ]);

            return;
        }

        $totalRows = (int) $validation['total_rows'];
        $highestRow = (int) $validation['highest_row'];

        $this->trackingManager->updateTracking($importId, [
            'total_rows' => $totalRows,
        ]);

        // Idempotency guard & duplicate customer_code memory across resumed/chunked runs
        $existingResultsByRow = [];
        $seenCustomerCodes = [];

        foreach ((array) ($meta['row_results'] ?? []) as $existingOutcome) {
            $rowNum = isset($existingOutcome['excel_row']) ? (int) $existingOutcome['excel_row'] : null;
            $status = strtolower((string) ($existingOutcome['status'] ?? ''));

            if ($rowNum !== null && in_array($status, [
                CustomerBulkImportService::STATUS_CREATED,
                CustomerBulkImportService::STATUS_UPDATED,
                CustomerBulkImportService::STATUS_SKIPPED,
                CustomerBulkImportService::STATUS_FAILED,
            ], true)) {
                $existingResultsByRow[$rowNum] = $existingOutcome;

                $rawCode = trim((string) ($existingOutcome['raw_values']['customer_code'] ?? ''));
                if ($rawCode !== '') {
                    $normCode = mb_strtoupper($rawCode);
                    if (! isset($seenCustomerCodes[$normCode])) {
                        $seenCustomerCodes[$normCode] = $rowNum;
                    }
                }
            }
        }

        $createdCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;
        $failedCount = 0;
        $rowResults = [];

        $sheet = $this->validator->loadWorksheet($fullPath);

        for ($startRow = 2; $startRow <= $highestRow; $startRow += self::CHUNK_SIZE) {
            $endRow = min($highestRow, $startRow + self::CHUNK_SIZE - 1);
            $chunkRows = $this->validator->readRowRange($sheet, $startRow, $endRow);

            foreach ($chunkRows as $rowItem) {
                $excelRow = (int) $rowItem['excel_row'];
                $rawValues = $rowItem['raw_values'];

                if (isset($existingResultsByRow[$excelRow])) {
                    $cached = $existingResultsByRow[$excelRow];
                    $rowResults[] = $cached;
                    $cachedStatus = strtolower((string) ($cached['status'] ?? ''));
                    if ($cachedStatus === CustomerBulkImportService::STATUS_CREATED) {
                        $createdCount++;
                    } elseif ($cachedStatus === CustomerBulkImportService::STATUS_UPDATED) {
                        $updatedCount++;
                    } elseif ($cachedStatus === CustomerBulkImportService::STATUS_SKIPPED) {
                        $skippedCount++;
                    } else {
                        $failedCount++;
                    }

                    continue;
                }

                if ($rowItem['has_formula']) {
                    $failedCount++;
                    $rowResults[] = $this->buildRowResult(
                        $excelRow,
                        $rawValues,
                        CustomerBulkImportService::STATUS_FAILED,
                        (string) ($rowItem['formula_error'] ?? 'Formula-based values are not allowed in import columns.')
                    );

                    continue;
                }

                $rawCustomerCode = trim((string) ($rawValues['customer_code'] ?? ''));
                if ($rawCustomerCode !== '') {
                    $normalizedCode = mb_strtoupper($rawCustomerCode);
                    if (isset($seenCustomerCodes[$normalizedCode])) {
                        $firstRow = $seenCustomerCodes[$normalizedCode];
                        $failedCount++;
                        $rowResults[] = $this->buildRowResult(
                            $excelRow,
                            $rawValues,
                            CustomerBulkImportService::STATUS_FAILED,
                            "Duplicate customer_code '{$rawCustomerCode}' in workbook (first seen in Row {$firstRow})."
                        );

                        continue;
                    }

                    $seenCustomerCodes[$normalizedCode] = $excelRow;
                }

                try {
                    $result = $this->bulkImportService->processRow($rowItem['row'], $importUser);
                } catch (QueryException $e) {
                    if ($this->isConnectionException($e)) {
                        $this->persistProgress($importId, $createdCount, $updatedCount, $skippedCount, $failedCount, $rowResults);
                        $this->trackingManager->markInterrupted($importId, 'Database connection was lost during processing.');
                        throw $e;
                    }

                    Log::error('Customer bulk import row DB error', [
                        'import_id' => $importId,
                        'excel_row' => $excelRow,
                        'error' => $e->getMessage(),
                    ]);

                    $failedCount++;
                    $rowResults[] = $this->buildRowResult(
                        $excelRow,
                        $rawValues,
                        CustomerBulkImportService::STATUS_FAILED,
                        'A database error occurred while processing this row.'
                    );

                    continue;
                } catch (Throwable $e) {
                    Log::error('Customer bulk import row unexpected error', [
                        'import_id' => $importId,
                        'excel_row' => $excelRow,
                        'error' => $e->getMessage(),
                    ]);

                    $failedCount++;
                    $rowResults[] = $this->buildRowResult(
                        $excelRow,
                        $rawValues,
                        CustomerBulkImportService::STATUS_FAILED,
                        'An unexpected error occurred while processing this row.'
                    );

                    continue;
                }

                $status = strtolower((string) ($result['status'] ?? CustomerBulkImportService::STATUS_FAILED));

                if ($status === CustomerBulkImportService::STATUS_SKIPPED && ! empty($result['is_empty_row'])) {
                    continue;
                }

                if ($status === CustomerBulkImportService::STATUS_CREATED) {
                    $createdCount++;
                } elseif ($status === CustomerBulkImportService::STATUS_UPDATED) {
                    $updatedCount++;
                } elseif ($status === CustomerBulkImportService::STATUS_SKIPPED) {
                    $skippedCount++;
                } else {
                    $status = CustomerBulkImportService::STATUS_FAILED;
                    $failedCount++;
                }

                $rowResults[] = $this->buildRowResult(
                    $excelRow,
                    $rawValues,
                    $status,
                    (string) ($result['message'] ?? ''),
                    $result
                );
            }

            $this->persistProgress($importId, $createdCount, $updatedCount, $skippedCount, $failedCount, $rowResults);
        }

        $processedTotal = $createdCount + $updatedCount + $skippedCount + $failedCount;
        $successTotal = $createdCount + $updatedCount + $skippedCount;

        $finalStatus = $failedCount === 0
            ? ProjectImportTrackingManager::STATUS_COMPLETED
            : ($successTotal > 0
                ? ProjectImportTrackingManager::STATUS_COMPLETED_WITH_ERRORS
                : ProjectImportTrackingManager::STATUS_FAILED);

        $this->trackingManager->updateTracking($importId, [
            'status' => $finalStatus,
            'total_rows' => $totalRows,
            'processed_rows' => $processedTotal,
            'successful_rows' => $createdCount + $updatedCount,
            'created_rows' => $createdCount,
            'updated_rows' => $updatedCount,
            'skipped_rows' => $skippedCount,
            'failed_rows' => $failedCount,
            'row_results' => $rowResults,
            'completed_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * @param  array<string, string>  $rawValues
     * @param  array<string, mixed>  $serviceResult
     * @return array<string, mixed>
     */
    protected function buildRowResult(
        int $excelRow,
        array $rawValues,
        string $status,
        string $message,
        array $serviceResult = []
    ): array {
        return [
            'excel_row' => $excelRow,
            'customer_id' => $serviceResult['customer_id'] ?? null,
            'customer_code' => (string) ($serviceResult['customer_code'] ?? ($rawValues['customer_code'] ?? '')),
            'customer_name' => (string) ($serviceResult['customer_name'] ?? ($rawValues['name'] ?? '')),
            'email' => (string) ($serviceResult['email'] ?? ($rawValues['email'] ?? '')),
            'primary_contact_name' => (string) ($serviceResult['primary_contact_name'] ?? ($rawValues['primary_contact_name'] ?? '')),
            'status' => $status,
            'message' => $message,
            'raw_values' => $rawValues,
        ];
    }

    protected function persistProgress(
        string $importId,
        int $createdCount,
        int $updatedCount,
        int $skippedCount,
        int $failedCount,
        array $rowResults
    ): void {
        $this->trackingManager->updateTracking($importId, [
            'processed_rows' => $createdCount + $updatedCount + $skippedCount + $failedCount,
            'successful_rows' => $createdCount + $updatedCount,
            'created_rows' => $createdCount,
            'updated_rows' => $updatedCount,
            'skipped_rows' => $skippedCount,
            'failed_rows' => $failedCount,
            'row_results' => $rowResults,
        ]);
    }

    protected function isConnectionException(QueryException $e): bool
    {
        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'server has gone away')
            || str_contains($msg, 'lost connection')
            || str_contains($msg, 'connection refused')
            || str_contains($msg, 'no connection to the server');
    }
}
