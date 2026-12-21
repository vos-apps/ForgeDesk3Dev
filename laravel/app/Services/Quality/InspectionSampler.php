<?php

namespace App\Services\Quality;

use App\Models\ElevationInspectionSample;
use App\Models\FdElevationType;
use App\Models\FdWoElevation;
use App\Models\InspectionSamplingBlock;
use Illuminate\Support\Facades\DB;

/**
 * Picks finished elevations for a QC inspection, at the rate set on each elevation type (fd_elevation_types.
 * inspection_rate: storefront 25%, curtain wall 100%, door and frame 25% each).
 *
 * Block randomization rather than a coin flip per line: each type works through blocks of round(100 / rate)
 * lines and one random slot in each block is picked. Over any run of blocks the share is exactly the rate,
 * which a coin flip only reaches on average, yet the floor still cannot tell which line will be picked.
 * The draw happens once, when the line is created (the work order upload), and is never re-rolled.
 */
class InspectionSampler
{
    public function selectFor(FdWoElevation $elevation): ?ElevationInspectionSample
    {
        if ($elevation->previously_delivered_on || ElevationInspectionSample::where('elevation_id', $elevation->id)->exists()) {
            return null;
        }
        $type = $elevation->elevation_type_id ? FdElevationType::find($elevation->elevation_type_id) : null;
        $rate = (int) ($type?->inspection_rate ?? 0);
        if (! $type || $rate <= 0) {
            return null;
        }

        return DB::transaction(function () use ($elevation, $type, $rate) {
            [$picked, $key] = $this->draw($type->id, $rate);
            $wo = $elevation->workOrder()->with('businessJob')->first();

            return ElevationInspectionSample::create([
                'elevation_id' => $elevation->id,
                'elevation_label' => mb_substr(trim(($wo ? ($wo->businessJob?->job_number ? $wo->businessJob->job_number.'-' : '').$wo->release_token.' ' : '').$elevation->elevation_tag), 0, 120),
                'elevation_type_id' => $type->id,
                'work_order_id' => $elevation->work_order_id,
                'business_job_id' => $wo?->business_job_id,
                'rate' => $rate,
                'block_key' => $key,
                'selected' => $picked,
                'status' => $picked ? 'required' : 'not_selected',
                'revealed_at' => $picked && $elevation->date_completed ? now() : null,
            ]);
        });
    }

    /**
     * One-time catch-up for work that was already open when inspections started: draws every line of an open
     * work order (not archived, not complete) that has no draw yet, was not previously delivered and has not
     * already shipped in full. Drawn in due-date order so each type's blocks fill as the work will finish.
     * A line that is already complete is shown for inspection straight away.
     *
     * @return array{eligible: int, drawn: int, selected: int, selected_complete: int}
     */
    public function backfillOpenWorkOrders(bool $dryRun = false): array
    {
        $shippedInFull = DB::table('shipment_elevations as se')->join('shipments as sh', 'sh.id', '=', 'se.shipment_id')
            ->where('se.partial', false)->whereNull('sh.deleted_at')
            ->whereIn('sh.status', ['shipped', 'awaiting_verification', 'delivered', 'delivered_issues', 'picked_up'])
            ->select('se.elevation_id');

        $lines = FdWoElevation::query()
            ->join('fd_work_orders as w', 'w.id', '=', 'fd_wo_elevations.work_order_id')
            ->join('fd_elevation_types as t', 't.id', '=', 'fd_wo_elevations.elevation_type_id')
            ->where('w.archived', false)->where(fn ($q) => $q->where('w.status', '!=', 'complete')->orWhereNull('w.status'))
            ->where('t.inspection_rate', '>', 0)
            ->whereNull('fd_wo_elevations.previously_delivered_on')
            ->whereNotIn('fd_wo_elevations.id', ElevationInspectionSample::whereNotNull('elevation_id')->select('elevation_id'))
            ->whereNotIn('fd_wo_elevations.id', $shippedInFull)
            ->orderByRaw('w.due_date IS NULL, w.due_date')->orderBy('w.id')->orderBy('fd_wo_elevations.id')
            ->select('fd_wo_elevations.*')
            ->get();

        $out = ['eligible' => $lines->count(), 'drawn' => 0, 'selected' => 0, 'selected_complete' => 0];
        if ($dryRun) {
            return $out;
        }
        foreach ($lines as $line) {
            $sample = $this->selectFor($line);
            if (! $sample) {
                continue;
            }
            $out['drawn']++;
            if ($sample->selected) {
                $out['selected']++;
                $out['selected_complete'] += $sample->revealed_at ? 1 : 0;
            }
        }

        return $out;
    }

    /** The line was marked complete: a picked line now shows up for inspection. */
    public function reveal(FdWoElevation $elevation): void
    {
        ElevationInspectionSample::where('elevation_id', $elevation->id)->where('selected', true)->whereNull('revealed_at')
            ->update(['revealed_at' => now()]);
    }

    /** The line is being deleted: keep the draw for the audit, but nothing is owed any more. */
    public function void(FdWoElevation $elevation): void
    {
        ElevationInspectionSample::where('elevation_id', $elevation->id)->whereIn('status', ['not_selected', ...ElevationInspectionSample::OPEN])
            ->update(['status' => 'voided']);
    }

    public static function blockSize(int $rate): int
    {
        return max(1, (int) round(100 / max(1, min(100, $rate))));
    }

    /**
     * Takes the next slot of the type's current block. The row lock keeps two lines imported at the same moment
     * from taking the same slot. A changed rate starts a fresh block.
     *
     * @return array{0: bool, 1: string}
     */
    private function draw(int $typeId, int $rate): array
    {
        $size = self::blockSize($rate);
        $block = InspectionSamplingBlock::where('elevation_type_id', $typeId)->lockForUpdate()->first();
        if (! $block) {
            $block = InspectionSamplingBlock::create([
                'elevation_type_id' => $typeId, 'block_size' => $size, 'position' => 0, 'selected_slot' => random_int(0, $size - 1), 'block_number' => 1,
            ]);
        } elseif ($block->block_size !== $size || $block->position >= $block->block_size) {
            $block->fill(['block_size' => $size, 'position' => 0, 'selected_slot' => random_int(0, $size - 1), 'block_number' => $block->block_number + 1]);
        }

        $slot = $block->position;
        $picked = $slot === $block->selected_slot;
        $key = "{$typeId}:{$block->block_number}:".($slot + 1)."/{$size}";

        $block->position = $slot + 1;
        if ($block->position >= $block->block_size) {
            $block->fill(['position' => 0, 'selected_slot' => random_int(0, $size - 1), 'block_number' => $block->block_number + 1]);
        }
        $block->save();

        return [$picked, $key];
    }
}
