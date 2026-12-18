<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line on a box label: an inventory product, or free text for anything that isn't one. */
class BoxLabelItem extends Model
{
    protected $fillable = ['box_label_id', 'product_id', 'description', 'quantity', 'sort_order'];

    protected $casts = ['quantity' => 'float', 'sort_order' => 'integer'];

    public function boxLabel()
    {
        return $this->belongsTo(BoxLabel::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** Whether the quantity (always eaches) belongs to a product bought in packs. */
    public function inPacks(): bool
    {
        return (bool) $this->product?->hasPackSize();
    }

    /** The quantity as eaches, e.g. "200 EA" for a pack product, or just "200". */
    public function eachesText(): string
    {
        $n = rtrim(rtrim(number_format((float) $this->quantity, 2, '.', ''), '0'), '.');

        return $this->inPacks() ? $n.' EA' : $n;
    }

    /** The same quantity in packs, e.g. "2 BX" (or "2.5 BX"), for products bought in packs; null otherwise. */
    public function packText(): ?string
    {
        if (! $this->inPacks()) {
            return null;
        }
        $packs = rtrim(rtrim(number_format((float) $this->quantity / (float) $this->product->pack_size, 2, '.', ''), '0'), '.');

        return $packs.' '.($this->product->purchase_uom ?: 'packs');
    }

    /** What the label prints in the part column: the SKU, or the free-text line. */
    public function label(): string
    {
        return $this->product?->sku ?? (string) $this->description;
    }
}
