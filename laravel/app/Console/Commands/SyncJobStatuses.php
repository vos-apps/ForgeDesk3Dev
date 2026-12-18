<?php

namespace App\Console\Commands;

use App\Models\BusinessJob;
use Illuminate\Console\Command;

/**
 * Re-runs BusinessJob::syncAutoStatus() for every job, for jobs left behind when their work finished on a
 * path that didn't re-check the job (before archiving re-checked it, or when a work order was completed
 * before its stages). Lists each change; --dry-run only lists them.
 */
class SyncJobStatuses extends Command
{
    protected $signature = 'jobs:sync-status {--dry-run : List the changes without saving them}';

    protected $description = 'Re-check every job\'s automatic status (active / completed) from its work orders and reservations';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $changed = 0;

        BusinessJob::whereNotIn('status', ['cancelled', 'on_hold', 'permanent'])->orderBy('id')
            ->each(function (BusinessJob $job) use ($dry, &$changed) {
                $before = $job->status;
                \DB::beginTransaction();
                $job->syncAutoStatus();
                $after = $job->status;
                $dry ? \DB::rollBack() : \DB::commit();
                if ($after !== $before) {
                    $changed++;
                    $this->line("{$job->job_number} {$job->job_name}: {$before} → {$after}");
                }
            });

        $this->info(($dry ? 'Would change ' : 'Changed ').$changed.' job(s).');

        return self::SUCCESS;
    }
}
