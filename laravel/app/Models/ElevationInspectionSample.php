<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One finished-elevation sampling draw: every line of a type with a non-zero rate gets one, picked or not.
 * A picked line stays hidden from the floor until it is marked complete (revealed_at), then must pass a QC
 * inspection before a shipment carrying it in full can leave.
 */
class ElevationInspectionSample extends Model
{
    public const OPEN = ['required', 'failed'];

    public const STATUSES = ['not_selected', 'required', 'passed', 'failed', 'overridden', 'voided'];

    protected $fillable = [
        'elevation_id', 'elevation_label', 'elevation_type_id', 'work_order_id', 'business_job_id', 'rate', 'block_key', 'selected', 'status',
        'revealed_at', 'satisfied_by_inspection_id', 'override_by_user_id', 'override_reason', 'overridden_at',
    ];

    protected $casts = ['selected' => 'boolean', 'rate' => 'integer', 'revealed_at' => 'datetime', 'overridden_at' => 'datetime'];

    public function isOpen(): bool
    {
        return $this->selected && in_array($this->status, self::OPEN, true);
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->where('selected', true)->whereIn('status', self::OPEN);
    }

    /** Picked lines the floor may see: marked complete. */
    public function scopeDue(Builder $q): Builder
    {
        return $q->open()->whereNotNull('revealed_at');
    }

    public function elevation(): BelongsTo
    {
        return $this->belongsTo(FdWoElevation::class, 'elevation_id');
    }

    public function elevationType(): BelongsTo
    {
        return $this->belongsTo(FdElevationType::class, 'elevation_type_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(FdWorkOrder::class, 'work_order_id');
    }

    public function businessJob(): BelongsTo
    {
        return $this->belongsTo(BusinessJob::class, 'business_job_id');
    }

    public function overriddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'override_by_user_id');
    }

    public function satisfiedBy(): BelongsTo
    {
        return $this->belongsTo(QualityInspection::class, 'satisfied_by_inspection_id');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(QualityInspection::class, 'sample_id')->orderByDesc('inspected_at')->orderByDesc('id');
    }
}
