<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A packed box and its printed label. Kept at a storage location, the box is a second place its products are
 * stocked: each product line becomes its own inventory location row there (see BoxStock), counted in on-hand
 * and open to commitments, without being taken from the product's other bins. A box with no storage location
 * holds no stock. Which shipment it goes out on is optional.
 *
 * missing_at: a cycle count couldn't find it. Its stock stays on hand, drawn from last, until it is found or written
 * off (see BoxLabelService).
 */
class BoxLabel extends Model
{
    use SoftDeletes;

    protected $fillable = ['box_number', 'name', 'notes', 'storage_location_id', 'shipment_id', 'created_by', 'source', 'submission_uuid', 'last_printed_at', 'missing_at', 'missing_session_id'];

    protected $casts = ['last_printed_at' => 'datetime', 'missing_at' => 'datetime'];

    public function items()
    {
        return $this->hasMany(BoxLabelItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function storageLocation()
    {
        return $this->belongsTo(StorageLocation::class);
    }

    /** The box's stock rows, one per product, at the box's storage location. */
    public function inventoryLocations()
    {
        return $this->hasMany(InventoryLocation::class);
    }

    /** The cycle count that reported it missing. */
    public function missingSession()
    {
        return $this->belongsTo(CycleCountSession::class, 'missing_session_id');
    }

    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function nextNumber(): string
    {
        $max = static::withTrashed()->where('box_number', 'like', 'BOX-%')->pluck('box_number')
            ->map(fn ($n) => (int) substr($n, 4))->max() ?? 0;

        return sprintf('BOX-%05d', $max + 1);
    }

    /** The big text on the label: the box's name, or its number when it has none. */
    public function title(): string
    {
        return $this->name ?: $this->box_number;
    }

    public function contentsUrl(): string
    {
        return url('/box-labels/'.$this->id);
    }
}
