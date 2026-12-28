<?php

namespace App\Services\Quality;

use App\Models\ElevationInspectionSample;
use App\Models\FdElevationType;
use App\Models\FdWoElevation;
use App\Models\InspectionSamplingBlock;
use Illuminate\Support\Facades\DB;

/**
 * Picks finished elevations for a QC inspection, at the rate set on each elevation type (fd_elevation_types.
 * inspection_rate, set in Admin > Elevation Types).
 *
 * Block randomization rather than a coin flip per line: each type works through small blocks of lines, and the
 * rate's share of each block is picked at random (25% = 1 of 4, 75% = 3 of 4). Over any run of blocks the share is
 * exactly the rate, which a coin flip only reaches on average, yet the floor cannot tell which line will be picked.
 * A rate of 0 turns this off for the type. The digital door inspections (packet sign-off) are separate and unaffected.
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
        ElevationInspectionSample::open()->where('elevation_id', $elevation->id)->whereNull('revealed_at')
            ->update(['revealed_at' => now()]);
    }

    /**
     * Lines were reopened: a pick nobody has inspected yet is hidden again until its line is complete.
     *
     * @param  iterable<int>  $elevationIds
     */
    public function hide(iterable $elevationIds): void
    {
        ElevationInspectionSample::whereIn('elevation_id', collect($elevationIds))->where('selected', true)->where('status', 'required')
            ->whereDoesntHave('inspections')->update(['revealed_at' => null]);
    }

    /**
     * Lines were marked as delivered before ForgeDesk tracked them, so their QC is no longer owed; taking the mark off
     * owes it again, unless the type's sampling is off. A failed inspection stays open.
     *
     * @param  iterable<int>  $elevationIds
     */
    public function previouslyDelivered(iterable $elevationIds, bool $delivered): void
    {
        ElevationInspectionSample::whereIn('elevation_id', collect($elevationIds))->where('selected', true)
            ->where('status', $delivered ? 'required' : 'voided')
            ->when(! $delivered, fn ($q) => $q->whereHas('elevationType', fn ($t) => $t->where('inspection_rate', '>', 0)))
            ->update(['status' => $delivered ? 'voided' : 'required']);
    }

    /** The line is being deleted: keep the draw for the audit, but nothing is owed any more. */
    public function void(FdWoElevation $elevation): void
    {
        ElevationInspectionSample::where('elevation_id', $elevation->id)->whereIn('status', ['not_selected', ...ElevationInspectionSample::OPEN])
            ->update(['status' => 'voided']);
    }

    /**
     * The type's sampling was turned off: drop the picks not inspected yet, kept as voided for the audit. A failed
     * inspection stays open, since a known defect still has to be dealt with.
     */
    public function clearPending(FdElevationType $type): int
    {
        return ElevationInspectionSample::where('elevation_type_id', $type->id)->where('selected', true)->where('status', 'required')
            ->update(['status' => 'voided']);
    }

    /** The fewest lines in which the rate comes out exact: 25% = 1 of 4, 75% = 3 of 4, 40% = 2 of 5, 33% = 33 of 100. */
    public static function blockSize(int $rate): int
    {
        $a = max(1, min(100, $rate));
        $b = 100;
        while ($b) {
            [$a, $b] = [$b, $a % $b];
        }

        return intdiv(100, $a);
    }

    /**
     * Draws the next line of the type's current block: picked with the chance picks left / lines left, which always
     * ends the block on exactly its share. The row lock keeps two lines imported at the same moment from sharing a
     * draw. A changed rate starts a fresh block.
     *
     * @return array{0: bool, 1: string}
     */
    private function draw(int $typeId, int $rate): array
    {
        $rate = min(100, $rate);
        $size = self::blockSize($rate);
        $fresh = ['rate' => $rate, 'block_size' => $size, 'position' => 0, 'picks_left' => intdiv($size * $rate, 100)];
        $block = InspectionSamplingBlock::where('elevation_type_id', $typeId)->lockForUpdate()->first();
        if (! $block) {
            $block = InspectionSamplingBlock::create($fresh + ['elevation_type_id' => $typeId, 'block_number' => 1]);
        } elseif ($block->rate !== $rate || $block->block_size !== $size || $block->position >= $size) {
            $block->fill($fresh + ['block_number' => $block->block_number + 1]);
        }

        $picked = random_int(1, $size - $block->position) <= $block->picks_left;
        $block->position++;
        $block->picks_left -= $picked ? 1 : 0;
        $key = "{$typeId}:{$block->block_number}:{$block->position}/{$size}";
        $block->save();

        return [$picked, $key];
    }
}
