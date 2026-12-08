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

    /** What the label prints in the part column: the SKU, or the free-text line. */
    public function label(): string
    {
        return $this->product?->sku ?? (string) $this->description;
    }
}
