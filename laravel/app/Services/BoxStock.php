<?php

namespace App\Services;

use App\Models\BoxLabel;
use App\Models\InventoryLocation;
use App\Models\InventoryTransaction;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * A box kept at a storage location is a second place its products are stocked. Each product in the box has one
 * inventory location row there, tagged with the box (inventory_locations.box_label_id), so the stock counts in
 * on-hand, shows on the product's locations, and can be committed and drawn from like any bin.
 *
 * Filling a box adds stock; it is not taken from the product's other bins. The two stay in step both ways:
 * saving a box sets its rows (sync), and a row changed elsewhere (picked, transferred, counted) changes the
 * box's lines (pullFromRow, from the InventoryLocation model events).
 */
class BoxStock
{
    /** True while sync() writes box rows, so the model events don't write the same change back to the box. */
    public static bool $syncing = false;

    /**
     * Make the box's rows match its lines: one row per product at the box's storage location, holding the sum of
     * that product's lines. A deleted box, or one with no storage location, holds none. Every change of quantity
     * is recorded as an adjustment, and a box moved to another location as a transfer. $reason is added to the note
     * when the box's stock comes off.
     */
    public function sync(BoxLabel $box, ?int $userId = null, string $reason = ''): void
    {
        DB::transaction(function () use ($box, $userId, $reason) {
            $box->load('items', 'storageLocation');
            $want = ($box->trashed() || ! $box->storage_location_id)
                ? collect()
                : $box->items->whereNotNull('product_id')->groupBy('product_id')->map(fn ($lines) => round((float) $lines->sum('quantity'), 1));

            $rows = InventoryLocation::where('box_label_id', $box->id)->with('storageLocation')->lockForUpdate()->get()->keyBy('product_id');
            $where = $box->storageLocation ? ($box->storageLocation->code ?: $box->storageLocation->name) : null;

            self::$syncing = true;
            try {
                foreach ($rows as $productId => $row) {
                    if (! $want->has($productId)) {
                        $onHand = $this->onHand($productId);
                        $before = (float) $row->quantity;
                        $from = $row->storageLocation?->code ?: $row->storageLocation?->name;
                        $row->quantity = 0;
                        $row->save();
                        $row->delete();
                        $this->record($productId, $onHand, -$before, $box, "Box {$box->box_number} at {$from}: {$before} → 0".($box->trashed() ? ' (box deleted)' : $reason), $userId);
                    }
                }

                foreach ($want as $productId => $qty) {
                    $row = $rows->get($productId);
                    if (! $row && $qty == 0) {
                        continue;
                    }
                    $before = $row ? (float) $row->quantity : 0.0;
                    $onHand = $this->onHand($productId);
                    if ($row && (int) $row->storage_location_id !== (int) $box->storage_location_id) {
                        $from = $row->storageLocation?->code ?: $row->storageLocation?->name;
                        $row->storage_location_id = $box->storage_location_id;
                        $row->save();
                        if ($before != 0) {
                            $this->record($productId, $onHand, $before, $box, "Box {$box->box_number} moved from {$from} to {$where}", $userId, 'transfer');
                        }
                    }
                    $row ??= new InventoryLocation([
                        'product_id' => $productId, 'storage_location_id' => $box->storage_location_id, 'box_label_id' => $box->id,
                        'quantity_committed' => 0, 'is_primary' => false,
                    ]);
                    $row->quantity = $qty;
                    $row->save();
                    if ($qty != $before) {
                        $this->record($productId, $onHand, $qty - $before, $box, "Box {$box->box_number} at {$where}: {$before} → {$qty}", $userId);
                    }
                }
            } finally {
                self::$syncing = false;
            }
        });
    }

    /**
     * A box row's quantity changed outside the box editor: change the box's lines for that product to the same
     * total. More goes on the first line; less comes off the last lines first, none going below zero.
     */
    public function pullFromRow(InventoryLocation $row, ?float $quantity = null): void
    {
        $lines = \App\Models\BoxLabelItem::where('box_label_id', $row->box_label_id)->where('product_id', $row->product_id)
            ->orderBy('sort_order')->orderBy('id')->get();
        if ($lines->isEmpty()) {
            return;
        }
        $diff = max(0.0, (float) ($quantity ?? $row->quantity)) - (float) $lines->sum('quantity');
        if ($diff > 0) {
            $lines->first()->update(['quantity' => (float) $lines->first()->quantity + $diff]);

            return;
        }
        foreach ($lines->reverse() as $line) {
            if ($diff >= 0) {
                break;
            }
            $take = min(-$diff, (float) $line->quantity);
            if ($take > 0) {
                $line->update(['quantity' => (float) $line->quantity - $take]);
                $diff += $take;
            }
        }
    }

    /** The product's on-hand before a bin changes (the database trigger updates it as soon as one does). */
    private function onHand(int $productId): float
    {
        return (float) Product::withTrashed()->whereKey($productId)->value('quantity_on_hand');
    }

    /** Recalculate the product from its bins and record the change in the ledger. */
    private function record(int $productId, float $before, float $delta, BoxLabel $box, string $notes, ?int $userId, string $type = 'adjustment'): void
    {
        $product = Product::withTrashed()->find($productId);
        if (! $product) {
            return;
        }
        $product->recalculateQuantitiesFromLocations();

        InventoryTransaction::create([
            'product_id' => $productId,
            'type' => $type,
            'quantity' => $delta,
            'quantity_before' => $before,
            'quantity_after' => $product->quantity_on_hand,
            'reference_number' => "Box {$box->box_number}",
            'reference_type' => 'box_label',
            'reference_id' => $box->id,
            'notes' => $notes,
            'user_id' => $userId,
            'transaction_date' => now(),
        ]);
    }
}
