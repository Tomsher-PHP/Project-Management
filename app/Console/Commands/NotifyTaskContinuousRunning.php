<?php

namespace App\Console\Commands;

use App\Services\TaskContinuousNotificationService;
use Illuminate\Console\Command;

class NotifyTaskContinuousRunning extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tasks:continuous-running-alert';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Notify employees and reporting managers when an employee continuously works on tasks beyond the configured duration.';

    /**
     * Execute the console command.
     */
    public function handle(TaskContinuousNotificationService $service): int
    {
        $summary = $service->processContinuousRunningAlerts();

        if (! $summary['enabled']) {
            $this->info('Continuous task running alert is disabled (threshold <= 0).');

            return Command::SUCCESS;
        }

        $this->info(
            "Continuous task running alert completed. Checked {$summary['checked_count']} active employee(s), sent {$summary['sent_count']} notification(s), failed {$summary['failed_count']}."
        );

        return Command::SUCCESS;
    }
}
