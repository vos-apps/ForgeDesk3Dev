<?php

namespace App\Console\Commands;

use App\Models\ElevationInspectionSample;
use App\Models\FdWoElevation;
use App\Services\Quality\InspectionSampler;
use Illuminate\Console\Command;

/**
 * Draws the QC sample for any line the create hook missed (it never blocks creating a line, so an error there
 * only logs). Looks only at lines created since sampling began, so older work is never drawn retroactively, nor are
 * lines created while their type's sampling was turned off.
 */
class ReconcileInspectionSamples extends Command
{
    protected $signature = 'quality:inspections-reconcile';

    protected $description = 'Draw the QC inspection sample for elevations that missed it';

    public function handle(InspectionSampler $sampler): int
    {
        $since = ElevationInspectionSample::min('created_at');
        if (! $since) {
            $this->info('Sampling has not started yet.');

            return self::SUCCESS;
        }

        $drawn = 0;
        FdWoElevation::where('created_at', '>=', $since)
            ->whereNotIn('id', ElevationInspectionSample::whereNotNull('elevation_id')->select('elevation_id'))
            ->whereNotExists(fn ($q) => $q->from('fd_elevation_types as t')->whereColumn('t.id', 'fd_wo_elevations.elevation_type_id')
                ->whereColumn('t.inspection_enabled_at', '>', 'fd_wo_elevations.created_at'))
            ->orderBy('id')
            ->each(function (FdWoElevation $e) use ($sampler, &$drawn) {
                if ($sampler->selectFor($e)) {
                    $drawn++;
                }
            });
        $this->info("Drew {$drawn} missed line(s).");

        return self::SUCCESS;
    }
}
