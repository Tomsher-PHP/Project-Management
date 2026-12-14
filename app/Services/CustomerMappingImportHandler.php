<?php

namespace App\Services;

use App\Services\Contracts\CustomerImportHandlerInterface;
use App\Services\DataSync\CustomerMappingImportService;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CustomerMappingImportHandler implements CustomerImportHandlerInterface
{
    public const CHUNK_SIZE = 100;

    public function __construct(
        protected CustomerMappingImportValidator $validator,
        protected CustomerMappingImportService $mappingImportService,
        protected ProjectImportTrackingManager $trackingManager
    ) {}

    /**
     * Process the queued Customer Mapping Import workbook in chunks.
     */
    public function process(string $importId): void
    {
        $meta = $this->trackingManager->getTracking($importId);
        if (! $meta) {
            throw new \RuntimeException("Import tracking record not found or expired for ID: {$importId}");
        }

        $filePath = $meta['file_path'] ?? '';
        if (! $filePath || ! Storage::disk(ProjectImportTrackingManager::DISK)->exists($filePath)) {
            throw new FileNotFoundException("Customer mapping import file not found: {$filePath}");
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

        // Idempotency guard: preserve already-finished rows on retry
        $existingResultsByRow = [];
        foreach ((array) ($meta['row_results'] ?? []) as $existingOutcome) {
            $rowNum = isset($existingOutcome['excel_row']) ? (int) $existingOutcome['excel_row'] : null;
            $status = strtolower((string) ($existingOutcome['status'] ?? ''));
            if ($rowNum !== null && in_array($status, [
                CustomerMappingImportService::STATUS_CREATED,
                CustomerMappingImportService::STATUS_UPDATED,
                CustomerMappingImportService::STATUS_SKIPPED,
                CustomerMappingImportService::STATUS_FAILED,
            ], true)) {
                $existingResultsByRow[$rowNum] = $existingOutcome;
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
                    if ($cachedStatus === CustomerMappingImportService::STATUS_CREATED) {
                        $createdCount++;
                    } elseif ($cachedStatus === CustomerMappingImportService::STATUS_UPDATED) {
                        $updatedCount++;
                    } elseif ($cachedStatus === CustomerMappingImportService::STATUS_SKIPPED) {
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
                        CustomerMappingImportService::STATUS_FAILED,
                        (string) ($rowItem['formula_error'] ?? 'Formula-based values are not allowed in identifier columns.')
                    );

                    continue;
                }

                try {
                    $result = $this->mappingImportService->processRow($rowItem['row']);
                } catch (QueryException $e) {
                    if ($this->isConnectionException($e)) {
                        $this->persistProgress($importId, $createdCount, $updatedCount, $skippedCount, $failedCount, $rowResults);
                        $this->trackingManager->markInterrupted($importId, 'Database connection was lost during processing.');
                        throw $e;
                    }

                    Log::error('Customer mapping import row DB error', [
                        'import_id' => $importId,
                        'excel_row' => $excelRow,
                        'error' => $e->getMessage(),
                    ]);

                    $failedCount++;
                    $rowResults[] = $this->buildRowResult(
                        $excelRow,
                        $rawValues,
                        CustomerMappingImportService::STATUS_FAILED,
                        'A database error occurred while processing this row.'
                    );

                    continue;
                } catch (Throwable $e) {
                    Log::error('Customer mapping import row unexpected error', [
                        'import_id' => $importId,
                        'excel_row' => $excelRow,
                        'error' => $e->getMessage(),
                    ]);

                    $failedCount++;
                    $rowResults[] = $this->buildRowResult(
                        $excelRow,
                        $rawValues,
                        CustomerMappingImportService::STATUS_FAILED,
                        'An unexpected error occurred while processing this row.'
                    );

                    continue;
                }

                $status = strtolower((string) ($result['status'] ?? CustomerMappingImportService::STATUS_FAILED));

                // Exclude completely empty rows from statistics
                if ($status === CustomerMappingImportService::STATUS_SKIPPED && ! empty($result['is_empty_row'])) {
                    continue;
                }

                if ($status === CustomerMappingImportService::STATUS_CREATED) {
                    $createdCount++;
                } elseif ($status === CustomerMappingImportService::STATUS_UPDATED) {
                    $updatedCount++;
                } elseif ($status === CustomerMappingImportService::STATUS_SKIPPED) {
                    $skippedCount++;
                } else {
                    $status = CustomerMappingImportService::STATUS_FAILED;
                    $failedCount++;
                }

                $rowResults[] = $this->buildRowResult(
                    $excelRow,
                    $rawValues,
                    $status,
                    (string) ($result['message'] ?? '')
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
     * @return array<string, mixed>
     */
    protected function buildRowResult(int $excelRow, array $rawValues, string $status, string $message): array
    {
        return [
            'excel_row' => $excelRow,
            'api_key_id' => $rawValues['api_key_id'] ?? '',
            'pms_customer_code' => $rawValues['pms_customer_code'] ?? '',
            'customer_name' => $rawValues['Customer Name'] ?? '',
            'external_code' => $rawValues['external_code'] ?? '',
            'external_id' => $rawValues['external_id'] ?? '',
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
