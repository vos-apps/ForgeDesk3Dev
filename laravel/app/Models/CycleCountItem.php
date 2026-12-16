<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * One line of a cycle count: a product in a bin, or in a labeled box (box_label_id). Bin lines are counted in whole
 * packs for pack products; box lines always in eaches, as boxes are filled.
 */
class CycleCountItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'session_id',
        'product_id',
        'location_id',
        'system_quantity',
        'counted_quantity',
        'variance',
        'variance_status',
        'count_notes',
        'counted_by',
        'counted_at',
        'adjustment_created',
        'transaction_id',
        'box_label_id',
        'box_result',
        'stock_at_count',
    ];

    protected $casts = [
        'system_quantity' => 'integer',
        'counted_quantity' => 'integer',
        'variance' => 'integer',
        'counted_at' => 'datetime',
        'adjustment_created' => 'boolean',
    ];

    protected $appends = ['counting_unit', 'pack_size', 'system_quantity_eaches', 'counted_quantity_eaches'];

    // Relationships
    public function session()
    {
        return $this->belongsTo(CycleCountSession::class, 'session_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function location()
    {
        return $this->belongsTo(InventoryLocation::class);
    }

    public function counter()
    {
        return $this->belongsTo(User::class, 'counted_by');
    }

    public function transaction()
    {
        return $this->belongsTo(InventoryTransaction::class);
    }

    /** The box this line's stock is packed in, if any (also after the box is deleted). */
    public function boxLabel()
    {
        return $this->belongsTo(BoxLabel::class)->withTrashed();
    }

    /**
     * The stock row this line counts, or null when it's gone: the bin was removed, or the box was deleted or lost its
     * location. A box taken off its location and stored again has a new row, found by the box.
     */
    public function liveBin(): ?InventoryLocation
    {
        if ($this->location) {
            return $this->location;
        }

        return $this->box_label_id
            ? InventoryLocation::where('box_label_id', $this->box_label_id)->where('product_id', $this->product_id)->with('storageLocation')->first()
            : null;
    }

    /** Whether the stock this line was made for no longer exists, so there is nothing to count or adjust. */
    public function binGone(): bool
    {
        return ($this->location_id || $this->box_label_id) && ! $this->liveBin();
    }

    /** A stock quantity (eaches, to a tenth) as this line counts it: whole packs, or eaches to the nearest one. */
    public function inCountingUnits($eaches): int
    {
        $eaches = (float) ($eaches ?? 0);

        return $this->hasPackSize() ? (int) $this->product->eachesToFullPacks($eaches) : (int) round($eaches);
    }

    // Computed properties

    /**
     * Get the pack size for this item's product (1 for a box line, which is counted in eaches)
     */
    public function getPackSizeAttribute()
    {
        if ($this->box_label_id) {
            return 1;
        }

        return $this->product?->pack_size ?? 1;
    }

    /**
     * Check if this product is counted in packs
     */
    public function hasPackSize()
    {
        return $this->pack_size > 1;
    }

    /**
     * Get the counting unit label
     */
    public function getCountingUnitAttribute()
    {
        if ($this->hasPackSize()) {
            return $this->product?->purchase_uom ?? 'packs';
        }

        return $this->box_label_id ? 'EA' : ($this->product?->stock_uom ?? 'EA');
    }

    /**
     * Get system quantity in eaches (converts from packs if applicable)
     */
    public function getSystemQuantityEachesAttribute()
    {
        if ($this->hasPackSize()) {
            return $this->system_quantity * $this->pack_size;
        }

        return $this->system_quantity;
    }

    /**
     * Get counted quantity in eaches (converts from packs if applicable)
     */
    public function getCountedQuantityEachesAttribute()
    {
        if ($this->counted_quantity === null) {
            return null;
        }
        if ($this->hasPackSize()) {
            return $this->counted_quantity * $this->pack_size;
        }

        return $this->counted_quantity;
    }

    /**
     * Get variance in eaches
     */
    public function getVarianceEachesAttribute()
    {
        if ($this->hasPackSize()) {
            return $this->variance * $this->pack_size;
        }

        return $this->variance;
    }

    public function getVariancePercentageAttribute()
    {
        if ($this->system_quantity == 0) {
            return $this->counted_quantity > 0 ? 100 : 0;
        }

        return round(($this->variance / $this->system_quantity) * 100, 1);
    }

    public function getIsAccurateAttribute()
    {
        return $this->variance == 0;
    }

    public function getNeedsReviewAttribute()
    {
        // For pack-based items, use a smaller threshold (e.g., 1 pack)
        // For each-based items, use 5 eaches
        $threshold = $this->hasPackSize() ? 1 : 5;

        return abs($this->variance) > $threshold;
    }

    /**
     * Record a count. What's expected is what the system holds now, not when the session was made, so stock moved in
     * between isn't taken for a variance. $boxResult (box lines): sealed, counted or missing.
     */
    public function recordCount($countedQuantity, $userId, $notes = null, ?string $boxResult = null)
    {
        $this->refresh();
        $stock = (float) ($this->location_id || $this->box_label_id ? $this->liveBin()?->quantity : $this->product->quantity_on_hand);
        $system = $this->inCountingUnits($stock);
        $countedQuantity ??= $system;   // a sealed box holds what its label says
        $variance = $countedQuantity - $system;

        $this->update([
            'system_quantity' => $system,
            'stock_at_count' => $stock,
            'counted_quantity' => $countedQuantity,
            'variance' => $variance,
            // A missing box is always for someone to look at; otherwise more than 5 off is.
            'variance_status' => $boxResult === 'missing' || abs($variance) > 5 ? 'requires_review' : 'within_tolerance',
            'box_result' => $this->box_label_id ? ($boxResult ?? 'counted') : null,
            'count_notes' => $notes,
            'counted_by' => $userId,
            'counted_at' => now(),
        ]);

        return $this;
    }

    /** How far off the count was, in eaches. Packs keep their loose remainder; anything else is exact to the bin. */
    private function adjustmentEaches(): float
    {
        return $this->hasPackSize() || $this->stock_at_count === null
            ? (float) $this->variance_eaches
            : round($this->counted_quantity - (float) $this->stock_at_count, 1);
    }

    /**
     * Approve a variance, once. The bin changes by the difference found when it was counted, so stock picked or received
     * since then stays picked or received. A missing box isn't adjusted: it is flagged and holds its stock until it is
     * found or written off. Returns the ledger transaction, or null when no stock changed.
     */
    public function approveVariance($userId)
    {
        return DB::transaction(function () use ($userId) {
            static::whereKey($this->id)->lockForUpdate()->first();
            $this->refresh();

            if ($this->variance_status === 'approved') {
                return $this->transaction;
            }
            if ($this->counted_quantity === null) {
                return null;
            }
            if ($this->variance == 0) {
                $this->update(['variance_status' => 'approved']);

                return null;
            }

            $bin = $this->liveBin();
            if ($this->binGone()) {
                $this->update(['variance_status' => 'approved',
                    'count_notes' => trim($this->count_notes.' [Stock was removed after the count: nothing to adjust]')]);

                return null;
            }
            if ($this->box_result === 'missing') {
                $this->boxLabel->update(['missing_at' => $this->counted_at ?? now(), 'missing_session_id' => $this->session_id]);
                $this->update(['variance_status' => 'approved']);

                return null;
            }

            return $this->adjustStock($bin, $userId);
        });
    }

    private function adjustStock(?InventoryLocation $bin, $userId): InventoryTransaction
    {
        $product = $this->product;
        // Read before the bin changes: the database trigger keeps quantity_on_hand in step with the bins.
        $before = (float) $product->quantity_on_hand;
        $delta = $this->adjustmentEaches();
        $note = $this->hasPackSize()
            ? "Cycle count adjustment: Expected {$this->system_quantity} packs ({$this->system_quantity_eaches} ea), Counted {$this->counted_quantity} packs ({$this->counted_quantity_eaches} ea). "
            : "Cycle count adjustment: Expected {$this->system_quantity}, Counted {$this->counted_quantity}. ";
        $note .= $this->count_notes ?? '';

        if ($bin) {
            $note .= ' [Location-based count: '.($bin->storageLocation->name ?? 'Unknown').($this->boxLabel ? ", {$this->boxLabel->box_number}" : '').']';
        } else {
            // A product with no bins when the session was made: use its main bin, or give it one.
            $note .= ' [Legacy product-level count]';
            $bin = $product->inventoryLocations()->loose()->orderBy('is_primary', 'desc')->orderBy('id')->first();
            if (! $bin) {
                $bin = new InventoryLocation(['product_id' => $product->id, 'storage_location_id' => StorageLocation::defaultLocation()->id, 'quantity' => 0, 'is_primary' => true]);
                $delta = (float) $this->counted_quantity_eaches;
            }
        }

        if ($bin->exists) {
            $bin = InventoryLocation::whereKey($bin->id)->lockForUpdate()->first();
        }
        $quantity = round((float) $bin->quantity + $delta, 1);
        $bin->quantity = $this->box_label_id ? max(0, $quantity) : $quantity;   // a box can't hold less than nothing
        $bin->save();
        $product->recalculateQuantitiesFromLocations();

        $transaction = InventoryTransaction::create([
            'product_id' => $this->product_id,
            'type' => 'cycle_count',
            'quantity' => round($product->quantity_on_hand - $before, 1),
            'quantity_before' => $before,
            'quantity_after' => $product->quantity_on_hand,
            'reference_number' => $this->session->session_number,
            'reference_type' => 'cycle_count',
            'reference_id' => $this->session_id,
            'notes' => $note,
            'user_id' => $userId,
            'transaction_date' => now(),
        ]);

        $this->update(['variance_status' => 'approved', 'adjustment_created' => true, 'transaction_id' => $transaction->id]);

        return $transaction;
    }
}
