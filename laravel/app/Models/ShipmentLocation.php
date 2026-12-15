<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A named pickup / drop-off place. Presets carry a fixed address; "requires_address" ones (Jobsite) take one per shipment. */
class ShipmentLocation extends Model
{
    protected $fillable = ['name', 'kind', 'requires_address', 'saves_visits', 'address', 'lat', 'lng', 'is_active', 'sort_order'];

    protected $casts = ['requires_address' => 'boolean', 'saves_visits' => 'boolean', 'is_active' => 'boolean', 'lat' => 'float', 'lng' => 'float'];

    /** Where automatic work-order shipments are picked up: the Grand Rapids shop, else the first active pickup place. */
    public static function defaultPickup(): ?self
    {
        $active = static::where('is_active', true)->whereIn('kind', ['pickup', 'both'])->where('requires_address', false);

        return (clone $active)->where('name', 'Vos - GR')->first() ?? $active->orderBy('sort_order')->orderBy('id')->first();
    }

    /** The "Jobsite" drop-off, which takes each shipment's own address. */
    public static function jobsite(): ?self
    {
        return static::where('is_active', true)->whereIn('kind', ['dropoff', 'both'])->where('requires_address', true)
            ->orderByRaw("CASE WHEN name = 'Jobsite' THEN 0 ELSE 1 END")->orderBy('sort_order')->orderBy('id')->first();
    }
}
