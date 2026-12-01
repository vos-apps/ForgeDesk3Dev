<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * One shipping check. There is a single list of these; tags decide which shipments are asked, and a shipment
 * is asked each matching criterion once however many of its tags match.
 */
class ShipmentCriterion extends Model
{
    /**
     * Checklist item ids sent to forms and phones are this plus the criterion id. Ids below it are the retired
     * per-category checklist rows, which a phone may still be holding answers for.
     */
    public const ITEM_ID_BASE = 1000000;

    public const BUILDS = ['assemble', 'kit'];

    protected $fillable = [
        'label', 'input_type', 'unit', 'options', 'required', 'photo_required', 'critical', 'is_active',
        'ask_pre', 'ask_post', 'every_shipment', 'load_type_ids', 'elevation_tags', 'sort_order',
    ];

    protected $casts = [
        'options' => 'array', 'required' => 'boolean', 'photo_required' => 'boolean', 'critical' => 'boolean', 'is_active' => 'boolean',
        'ask_pre' => 'boolean', 'ask_post' => 'boolean', 'every_shipment' => 'boolean',
        'load_type_ids' => 'array', 'elevation_tags' => 'array', 'sort_order' => 'integer',
    ];

    public function itemId(): int
    {
        return self::ITEM_ID_BASE + $this->id;
    }

    /**
     * Any one tag is enough. An elevation tag's type and build must both fit the same elevation.
     *
     * @param  int[]  $loadTypeIds  the shipment's load categories
     * @param  Collection<int, FdWoElevation>  $elevations  the elevations on the shipment
     */
    public function appliesTo(array $loadTypeIds, Collection $elevations): bool
    {
        if ($this->every_shipment || array_intersect($this->load_type_ids ?? [], $loadTypeIds)) {
            return true;
        }

        return collect($this->elevation_tags ?? [])->contains(fn ($tag) => $elevations->contains(
            fn ($e) => ($e->scope ?: 'assemble') === $tag['build']
                && (($tag['type_id'] ?? null) === null || (int) $e->elevation_type_id === (int) $tag['type_id'])
        ));
    }
}
