<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryLocation extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'product_id',
        'storage_location_id',
        'quantity',
        'quantity_committed',
        'is_primary',
        'notes',
        'box_label_id',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'quantity' => 'decimal:1',
        'quantity_committed' => 'decimal:1',
    ];

    // quantity_committed is a leftover per-bin figure that nothing sets any more (it is kept at 0): what is
    // committed is the product's, from open job reservations (Product::recalculateCommittedQuantity).


    protected $appends = ['quantity_available'];

    /**
     * Get the product this location belongs to
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the storage location this inventory is at
     */
    public function storageLocation()
    {
        return $this->belongsTo(StorageLocation::class, 'storage_location_id');
    }

    /** The box this stock is packed in, when it is a box's stock rather than loose in the bin. */
    public function boxLabel()
    {
        return $this->belongsTo(BoxLabel::class)->withTrashed();
    }

    /** Stock loose in its bin, not packed in a box: where receipts, seeds and new bins go. */
    public function scopeLoose($query)
    {
        return $query->whereNull('box_label_id');
    }

    /** The order stock is drawn in: the primary bin, then the others oldest first, a box reported missing last of all. */
    public function scopeDrawOrder($query)
    {
        return $query->orderBy('is_primary', 'desc')
            ->orderByRaw('(SELECT COUNT(*) FROM box_labels b WHERE b.id = inventory_locations.box_label_id AND b.missing_at IS NOT NULL)')
            ->orderBy('id');
    }

    /**
     * A box's stock that changes here (picked, transferred, counted) changes the box's lines to match.
     * BoxStock sets these rows itself while saving a box, and turns this off meanwhile.
     */
    protected static function booted(): void
    {
        static::saved(function (InventoryLocation $row) {
            if ($row->box_label_id && $row->wasChanged('quantity') && ! \App\Services\BoxStock::$syncing) {
                app(\App\Services\BoxStock::class)->pullFromRow($row);
            }
        });
        static::deleted(function (InventoryLocation $row) {
            if ($row->box_label_id && ! \App\Services\BoxStock::$syncing) {
                app(\App\Services\BoxStock::class)->pullFromRow($row, 0);
            }
        });
    }

    /** What can be taken from this bin: all of it. Commitments are held against the product, not a bin. */
    public function getQuantityAvailableAttribute()
    {
        return $this->quantity;
    }
}
