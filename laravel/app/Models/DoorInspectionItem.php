<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoorInspectionItem extends Model
{
    public const RESULTS = ['pass', 'fail', 'na'];

    protected $fillable = [
        'door_inspection_id', 'point_key', 'code', 'label', 'expected', 'sort_order',
        'result', 'note', 'ever_failed', 'checked_by_id', 'checked_at',
    ];

    protected $casts = [
        'ever_failed' => 'boolean',
        'checked_at' => 'datetime',
        'sort_order' => 'integer',
    ];

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(DoorInspection::class, 'door_inspection_id');
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(FdUser::class, 'checked_by_id');
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'key' => $this->point_key,
            'code' => $this->code,
            'label' => $this->label,
            'expected' => $this->expected,
            'result' => $this->result,
            'note' => $this->note,
            'ever_failed' => $this->ever_failed,
            'checked_by' => $this->checkedBy?->name,
            'checked_at' => $this->checked_at?->toIso8601String(),
        ];
    }
}
