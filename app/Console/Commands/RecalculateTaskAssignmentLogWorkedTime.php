<?php

namespace App\Console\Commands;

use App\Models\TaskAssignmentLog;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class RecalculateTaskAssignmentLogWorkedTime extends Command
{
    private const CHUNK_SIZE = 500;
    private const DRY_RUN_SAMPLE_LIMIT = 10;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'task-assignment-logs:recalculate-worked-time {--dry-run : Preview changes without modifying the database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Recalculate worked_time_seconds on task_assignment_logs from approved task_time_logs.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $startedAt = microtime(true);
        $isDryRun = (bool) $this->option('dry-run');

        if ($isDryRun) {
            $this->warn('Running in dry-run mode. No database records will be modified.');
        }

        $totalCount = TaskAssignmentLog::query()->count();

        if ($totalCount === 0) {
            $this->info('No task assignment logs found.');

            return self::SUCCESS;
        }

        $processedCount = 0;
        $updatedCount = 0;
        $alreadyCorrectCount = 0;
        $setToZeroCount = 0;
        $samples = [];

        $progressBar = $this->output->createProgressBar($totalCount);
        $progressBar->start();

        TaskAssignmentLog::query()
            ->select(['id', 'task_id', 'user_id', 'worked_time_seconds'])
            ->withSum(
                ['timeLogs as calculated_worked_time_seconds' => fn (Builder $query) => $query->where('is_approved', true)],
                'duration_seconds'
            )
            ->orderBy('id')
            ->chunkById(self::CHUNK_SIZE, function ($assignmentLogs) use (
                $isDryRun,
                &$processedCount,
                &$updatedCount,
                &$alreadyCorrectCount,
                &$setToZeroCount,
                &$samples,
                $progressBar
            ) {
                foreach ($assignmentLogs as $assignmentLog) {
                    $processedCount++;

                    $currentSeconds = (int) ($assignmentLog->worked_time_seconds ?? 0);
                    $calculatedSeconds = (int) ($assignmentLog->calculated_worked_time_seconds ?? 0);

                    if ($currentSeconds === $calculatedSeconds) {
                        $alreadyCorrectCount++;
                        $progressBar->advance();
                        continue;
                    }

                    $updatedCount++;

                    if ($calculatedSeconds === 0) {
                        $setToZeroCount++;
                    }

                    if ($isDryRun) {
                        if (count($samples) < self::DRY_RUN_SAMPLE_LIMIT) {
                            $samples[] = [
                                $assignmentLog->id,
                                $assignmentLog->task_id,
                                $assignmentLog->user_id,
                                $currentSeconds,
                                $calculatedSeconds,
                            ];
                        }
                    } else {
                        $assignmentLog->updateQuietly([
                            'worked_time_seconds' => $calculatedSeconds,
                        ]);
                    }

                    $progressBar->advance();
                }
            });

        $progressBar->finish();
        $this->newLine(2);

        if ($isDryRun && $samples !== []) {
            $this->info('Sample records that would be updated:');
            $this->table(
                ['Assignment Log ID', 'Task ID', 'User ID', 'Current (s)', 'Calculated (s)'],
                $samples
            );
            $this->newLine();
        }

        $durationSeconds = round(microtime(true) - $startedAt, 2);

        $this->info($isDryRun ? 'Dry-run summary:' : 'Recalculation summary:');
        $this->table(
            ['Metric', 'Value'],
            [
                ['Total assignment logs processed', (string) $processedCount],
                [$isDryRun ? 'Records that would be updated' : 'Records updated', (string) $updatedCount],
                ['Records already correct', (string) $alreadyCorrectCount],
                ['Records set to zero', (string) $setToZeroCount],
                ['Execution duration', "{$durationSeconds}s"],
            ]
        );

        return self::SUCCESS;
    }
}
