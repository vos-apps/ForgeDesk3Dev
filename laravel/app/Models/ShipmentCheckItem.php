<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Retired per-category checklist rows, replaced by tags on ShipmentCriterion. Nothing edits or asks these any
 * more; `criterion_id` translates answers keyed by their ids, and older migrations still seed through this model.
 */
class ShipmentCheckItem extends Model
{
    public const PHASES = ['pre', 'post'];

    public const INPUT_TYPES = ['pass_fail', 'number', 'text', 'choice', 'photo'];

    protected $fillable = [
        'shipment_type_id', 'criterion_id', 'phase', 'label', 'input_type', 'unit', 'options',
        'required', 'photo_required', 'critical', 'sort_order', 'is_active',
    ];

    protected $casts = [
        'options' => 'array', 'required' => 'boolean', 'photo_required' => 'boolean',
        'critical' => 'boolean', 'is_active' => 'boolean',
    ];

    public function criterion()
    {
        return $this->belongsTo(ShipmentCriterion::class, 'criterion_id');
    }

    public function type()
    {
        return $this->belongsTo(ShipmentType::class, 'shipment_type_id');
    }
}
