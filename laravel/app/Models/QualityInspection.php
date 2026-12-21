<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

/**
 * A submitted QC (`elevation`) or first article (`fai`) inspection. Never changed once saved: a re-inspection
 * is a new record that supersedes the last.
 */
class QualityInspection extends Model
{
    protected $fillable = [
        'kind', 'source', 'elevation_id', 'work_order_id', 'business_job_id', 'sample_id', 'fai_requirement_id',
        'fab_program_id', 'machine_id', 'header', 'result', 'notes', 'inspected_by_fd_user_id', 'inspected_by_user_id',
        'inspected_at', 'self_inspected', 'signature_path', 'signed_by_name', 'supersedes_id', 'quality_report_id',
    ];

    protected $casts = ['header' => 'array', 'inspected_at' => 'datetime', 'self_inspected' => 'boolean'];

    protected static function booted(): void
    {
        // The record is the audit trail. Only the link to a quality report raised from a failure may be added.
        static::updating(function (QualityInspection $i) {
            if (array_diff(array_keys($i->getDirty()), ['quality_report_id', 'updated_at'])) {
                throw new RuntimeException('A submitted inspection cannot be changed. Record a new inspection instead.');
            }
        });
    }

    public function inspectorName(): ?string
    {
        return $this->inspectorFdUser?->name ?? $this->inspectorUser?->name;
    }

    public function elevation(): BelongsTo
    {
        return $this->belongsTo(FdWoElevation::class, 'elevation_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(FdWorkOrder::class, 'work_order_id');
    }

    public function businessJob(): BelongsTo
    {
        return $this->belongsTo(BusinessJob::class, 'business_job_id');
    }

    public function sample(): BelongsTo
    {
        return $this->belongsTo(ElevationInspectionSample::class, 'sample_id');
    }

    public function faiRequirement(): BelongsTo
    {
        return $this->belongsTo(FaiRequirement::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(FabProgram::class, 'fab_program_id');
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function inspectorFdUser(): BelongsTo
    {
        return $this->belongsTo(FdUser::class, 'inspected_by_fd_user_id');
    }

    public function inspectorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by_user_id');
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    public function qualityReport(): BelongsTo
    {
        return $this->belongsTo(QualityReport::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(QualityInspectionItem::class)->orderBy('sort_order');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(QualityInspectionPhoto::class);
    }
}
