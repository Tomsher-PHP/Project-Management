<?php

namespace App\Jobs;

use App\Services\CustomerImportService;
use App\Services\ProjectImportTrackingManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessCustomerImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function backoff(): array
    {
        return [30, 60, 120];
    }

    public function __construct(public readonly string $importId) {}

    public function middleware(): array
    {
        return [
            new WithoutOverlapping('customer-import-' . $this->importId),
        ];
    }

    /**
     * Execute the customer import job.
     */
    public function handle(
        CustomerImportService $importService,
        ProjectImportTrackingManager $trackingManager
    ): void {
        $tracking = $trackingManager->getTracking($this->importId);

        if (! $tracking) {
            Log::warning('ProcessCustomerImportJob skipped: tracking record not found.', ['import_id' => $this->importId]);

            return;
        }

        if (in_array($tracking['status'], [
            ProjectImportTrackingManager::STATUS_COMPLETED,
            ProjectImportTrackingManager::STATUS_COMPLETED_WITH_ERRORS,
            ProjectImportTrackingManager::STATUS_FAILED,
        ], true)) {
            Log::info('ProcessCustomerImportJob skipped: tracked import already finished.', ['import_id' => $this->importId]);

            return;
        }

        try {
            $handler = $importService->resolveImportHandler((string) $tracking['module_key']);
        } catch (Throwable $e) {
            Log::error('ProcessCustomerImportJob failed to resolve handler', [
                'import_id' => $this->importId,
                'module_key' => $tracking['module_key'] ?? null,
                'error' => $e->getMessage(),
            ]);
            $trackingManager->updateTracking($this->importId, [
                'status' => ProjectImportTrackingManager::STATUS_FAILED,
                'error_message' => $e->getMessage(),
                'completed_at' => now()->toIso8601String(),
            ]);
            $trackingManager->deleteSourceFile($this->importId);

            return;
        }

        try {
            $handler->process($this->importId);
        } catch (Throwable $e) {
            Log::error('ProcessCustomerImportJob handler exception', [
                'import_id' => $this->importId,
                'module_key' => $tracking['module_key'] ?? null,
                'error' => $e->getMessage(),
            ]);
            $trackingManager->markInterrupted($this->importId, 'Import processing was interrupted unexpectedly.');
            throw $e;
        } finally {
            $trackingManager->deleteSourceFile($this->importId);
        }
    }

    /**
     * Handle permanent job failure.
     */
    public function failed(?Throwable $exception): void
    {
        Log::error('ProcessCustomerImportJob failed permanently.', [
            'import_id' => $this->importId,
            'error' => $exception?->getMessage(),
        ]);

        $trackingManager = app(ProjectImportTrackingManager::class);
        $tracking = $trackingManager->getTracking($this->importId);

        if ($tracking) {
            $trackingManager->markInterrupted($this->importId, 'Import failed unexpectedly.');
            $trackingManager->deleteSourceFile($this->importId);
        }
    }
}
