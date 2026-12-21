<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QualityInspectionPhoto extends Model
{
    protected $fillable = ['quality_inspection_id', 'item_id', 'file_path', 'file_size', 'file_mime', 'original_name'];

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(QualityInspection::class, 'quality_inspection_id');
    }
}
