<?php

namespace App\Console\Commands;

use App\Services\Quality\InspectionSampler;
use Illuminate\Console\Command;

/**
 * Draws the QC inspection sample for lines on work orders that were already open when inspections started.
 * Safe to re-run: a line is only ever drawn once. Also run once by a migration on deploy.
 */
class BackfillInspectionSamples extends Command
{
    protected $signature = 'quality:inspections-backfill {--dry-run : Count the lines that would be drawn without drawing them}';

    protected $description = 'Draw the QC inspection sample for elevations on open work orders that have none';

    public function handle(InspectionSampler $sampler): int
    {
        $r = $sampler->backfillOpenWorkOrders((bool) $this->option('dry-run'));
        if ($this->option('dry-run')) {
            $this->info("{$r['eligible']} line(s) on open work orders would be drawn.");

            return self::SUCCESS;
        }
        $this->info("Drew {$r['drawn']} of {$r['eligible']} line(s): {$r['selected']} picked for QC, {$r['selected_complete']} of them already complete (due now).");

        return self::SUCCESS;
    }
}
