<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of a check sheet: `fai` (first article) or `elevation` (finished elevation QC). */
class InspectionCriterion extends Model
{
    protected $table = 'inspection_criteria';

    public const KINDS = ['fai', 'elevation'];

    public const INPUT_TYPES = ['pass_fail', 'measurement', 'text'];

    protected $fillable = [
        'kind', 'section', 'label', 'input_type', 'unit', 'tol_plus', 'tol_minus', 'required', 'critical',
        'photo_required', 'elevation_type_ids', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'tol_plus' => 'float', 'tol_minus' => 'float', 'required' => 'boolean', 'critical' => 'boolean',
        'photo_required' => 'boolean', 'elevation_type_ids' => 'array', 'is_active' => 'boolean', 'sort_order' => 'integer',
    ];

    public function appliesToType(?int $typeId): bool
    {
        return $this->elevation_type_ids === null || in_array($typeId, array_map('intval', $this->elevation_type_ids), true);
    }
}
