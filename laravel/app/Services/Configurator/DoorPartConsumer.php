<?php

namespace App\Services\Configurator;

use App\Models\DoorFrameConfiguration;
use App\Models\DoorPartConsumption;
use App\Models\FdWoElevation;
use App\Models\JobReservation;
use App\Models\Product;
use App\Services\InventoryDeductor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Takes a reserved opening's stocked parts (hardware, backers, fasteners, clips, gasket) out of inventory when the
 * opening is finished, and puts them back when it is reopened. Extrusions are left out: the cut station consumes those
 * (CutConsumptionService).
 *
 * An opening is usually several work order lines (frame, door, or one per leaf) and its hardware belongs to no single
 * one, so it counts as finished with its last line. Stock then follows the job's total for all its finished openings,
 * less what was already taken, so running this again changes nothing and roll stock is rounded once per job, as it was
 * reserved. Openings finished before this existed have no parts_consumed_at and are never counted.
 *
 * The job's reservation closes with its last door, reserved or not: whatever wasn't used (uncut extrusion, mostly) goes
 * back to available, nothing more is taken from stock. Reopening a door opens it again.
 */
class DoorPartConsumer
{
    public function __construct(private ConfigurationReservationBridge $bridge, private InventoryDeductor $inventory) {}

    /**
     * Call after lines were completed or reopened. The change to the line has to stand even if this fails.
     *
     * @param  iterable<int, ?int>  $configurationIds
     */
    public function linesChanged(iterable $configurationIds): void
    {
        foreach (collect($configurationIds)->filter()->unique() as $id) {
            try {
                DB::transaction(fn () => $this->sync((int) $id));
            } catch (\Throwable $e) {
                Log::error('Failed to update stock for a finished door', ['configuration_id' => $id, 'message' => $e->getMessage()]);
            }
        }
    }

    private function sync(int $configurationId): void
    {
        $config = DoorFrameConfiguration::find($configurationId);
        if (! $config) {
            return;
        }
        // Locked first, so two lines finished at the same moment take turns.
        $reservation = JobReservation::where('business_job_id', $config->business_job_id)->where('source', 'configurator')->lockForUpdate()->first();
        if (! $reservation || $reservation->status === 'cancelled') {
            return;
        }
        // Someone entered what a completed reservation really used; that count stands.
        if ($reservation->status === 'fulfilled' && ! $reservation->closed_with_doors) {
            return;
        }

        $allFinished = DoorFrameConfiguration::allFinishedForJob($config->business_job_id);
        if (! $allFinished) {
            self::reopen($reservation);
        }
        $this->syncParts($reservation, $config);
        if ($allFinished && $reservation->status !== 'fulfilled') {
            $reservation->forceFill(['status' => 'fulfilled', 'fulfilled_at' => now(), 'fulfilled_by_id' => auth()->id(), 'closed_with_doors' => true])->save();
        }
    }

    /** Opens a reservation that closed with its last door; one completed by hand is left alone. */
    public static function reopen(JobReservation $reservation): void
    {
        if ($reservation->status === 'fulfilled' && $reservation->closed_with_doors) {
            $reservation->forceFill(['status' => 'in_progress', 'fulfilled_at' => null, 'fulfilled_by_id' => null, 'closed_with_doors' => false])->save();
        }
    }

    private function syncParts(JobReservation $reservation, DoorFrameConfiguration $config): void
    {
        $finished = $this->isFinished($config->id);
        $counted = $config->fresh()->parts_consumed_at !== null;
        if ($finished === $counted || ($finished && ! $config->inventory_reserved)) {
            return;
        }
        $config->forceFill(['parts_consumed_at' => $finished ? now() : null])->saveQuietly();

        $this->moveStock($reservation, $config);
    }

    /** Every line is complete, and at least one was built here now rather than delivered earlier. */
    private function isFinished(int $configurationId): bool
    {
        $lines = FdWoElevation::where('door_frame_configuration_id', $configurationId)->get(['id', 'date_completed', 'previously_delivered_on']);

        return $lines->contains(fn ($l) => ! $l->previously_delivered_on) && $lines->every(fn ($l) => $l->date_completed !== null);
    }

    private function moveStock(JobReservation $reservation, DoorFrameConfiguration $cause): void
    {
        $finished = DoorFrameConfiguration::with(['frameConfig.parts.product', 'doorConfigs.parts.product', 'hardwareParts.product'])
            ->where('business_job_id', $reservation->business_job_id)->where('inventory_reserved', true)->whereNotNull('parts_consumed_at')->get();
        $warnings = [];
        $target = $this->bridge->desiredQuantities($finished, $warnings, includeCuts: false);
        $taken = DoorPartConsumption::where('reservation_id', $reservation->id)->get()->keyBy('product_id');
        $items = $reservation->items()->get()->keyBy('product_id');
        $products = Product::whereIn('id', $target->keys()->merge($taken->keys()))->get()->keyBy('id');
        $tag = $cause->doors()->value('door_tag') ?: "#{$cause->id}";

        foreach ($products as $productId => $product) {
            $item = $items->get($productId);
            $delta = round((float) ($target[$productId] ?? 0) - (float) ($taken->get($productId)?->quantity ?? 0), 1);
            if ($delta == 0 || ! $item) {
                continue; // only what the job reserved is consumed
            }

            $this->inventory->adjust($product, -$delta, $delta > 0 ? 'fulfillment' : 'return', $reservation->job_number,
                $delta > 0 ? "Door finished: {$tag}" : "Door reopened: {$tag}", auth()->id());

            DoorPartConsumption::updateOrCreate(['reservation_id' => $reservation->id, 'product_id' => $productId], ['quantity' => (float) ($target[$productId] ?? 0)]);

            $item->consumed_qty = max(0, round((float) $item->consumed_qty + $delta, 1));
            if ((float) $item->consumed_qty > (float) $item->committed_qty) {
                $item->committed_qty = $item->consumed_qty;
                $item->requested_qty = max((float) $item->requested_qty, (float) $item->consumed_qty);
            }
            $item->save();
        }

        if ($reservation->status === 'active' && $finished->isNotEmpty()) {
            $reservation->update(['status' => 'in_progress']);
        }
    }
}
