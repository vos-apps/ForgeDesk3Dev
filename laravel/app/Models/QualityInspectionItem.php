<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QualityInspectionItem extends Model
{
    public const RESULTS = ['pass', 'fail', 'na'];

    protected $fillable = [
        'quality_inspection_id', 'criterion_id', 'point_key', 'section', 'label', 'input_type', 'expected', 'unit',
        'nominal', 'tol_plus', 'tol_minus', 'measured', 'value', 'result', 'critical', 'comment', 'sort_order',
    ];

    protected $casts = [
        'nominal' => 'float', 'tol_plus' => 'float', 'tol_minus' => 'float', 'measured' => 'float', 'critical' => 'boolean',
    ];

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(QualityInspection::class, 'quality_inspection_id');
    }
}
