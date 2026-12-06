<?php

namespace App\Console\Commands;

use App\Services\CustomerPortal\CustomerNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class PruneCustomerNotifications extends Command
{
    protected $signature = 'customer-notifications:prune
        {--dry-run : Preview the number of expired read notifications eligible for deletion without deleting them}
        {--chunk=1000 : Number of notifications to delete per batch (1-10000)}';

    protected $description = 'Prune read Customer Portal notifications older than the configured retention period';

    public function handle(CustomerNotificationService $notificationService): int
    {
        try {
            $retentionDays = $notificationService->resolveRetentionDays();
            $chunkSize = $notificationService->validateCleanupChunkSize($this->option('chunk'));
            $cutoff = now()->subDays($retentionDays);

            if ($this->option('dry-run')) {
                $eligible = $notificationService->countExpiredReadNotifications($retentionDays, $cutoff);

                $this->info('Customer Portal notification cleanup dry run completed.');
                $this->line("Retention period: {$retentionDays} days");
                $this->line("Retention cutoff: {$cutoff->toIso8601String()}");
                $this->line("Expired read notifications eligible for deletion: {$eligible}");

                return self::SUCCESS;
            }

            $deleted = $notificationService->pruneExpiredReadNotifications($retentionDays, $chunkSize, $cutoff);

            $this->info('Customer Portal notification cleanup completed.');
            $this->line("Retention period: {$retentionDays} days");
            $this->line("Retention cutoff: {$cutoff->toIso8601String()}");
            $this->line("Expired read notifications deleted: {$deleted}");

            return self::SUCCESS;
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (\Throwable $exception) {
            Log::error('Customer portal notification cleanup failed.', [
                'exception_class' => $exception::class,
            ]);

            $this->error('Failed to prune Customer Portal notifications.');

            return self::FAILURE;
        }
    }
}
