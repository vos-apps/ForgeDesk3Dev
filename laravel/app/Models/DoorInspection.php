<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The digital inspection sign-off for one door / frame work order line (one packet sheet). Items are a
 * snapshot of the sheet's inspection points; once signed off the record is frozen — the fabricator's sign-off
 * is final, and a supervisor may add an optional double-check on top.
 */
class DoorInspection extends Model
{
    public const STATUSES = ['not_started', 'in_progress', 'signed_off'];

    protected $fillable = [
        'elevation_id', 'door_frame_configuration_id', 'work_order_id', 'business_job_id', 'kind', 'sheet_title',
        'status', 'total_count', 'checked_count', 'failed_count', 'corrected_count', 'signed_off_by_id', 'signed_off_at',
        'verify_result', 'verify_note', 'verified_by_fd_user_id', 'verified_by_user_id', 'verified_at',
    ];

    protected $casts = [
        'signed_off_at' => 'datetime',
        'verified_at' => 'datetime',
        'total_count' => 'integer',
        'checked_count' => 'integer',
        'failed_count' => 'integer',
        'corrected_count' => 'integer',
    ];

    public function isSignedOff(): bool
    {
        return $this->status === 'signed_off';
    }

    public function elevation(): BelongsTo
    {
        return $this->belongsTo(FdWoElevation::class, 'elevation_id');
    }

    public function configuration(): BelongsTo
    {
        return $this->belongsTo(DoorFrameConfiguration::class, 'door_frame_configuration_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(FdWorkOrder::class, 'work_order_id');
    }

    public function businessJob(): BelongsTo
    {
        return $this->belongsTo(BusinessJob::class, 'business_job_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DoorInspectionItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DoorInspectionLog::class)->orderBy('created_at')->orderBy('id');
    }

    public function signedOffBy(): BelongsTo
    {
        return $this->belongsTo(FdUser::class, 'signed_off_by_id');
    }

    public function verifiedByFdUser(): BelongsTo
    {
        return $this->belongsTo(FdUser::class, 'verified_by_fd_user_id');
    }

    public function verifiedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    public function verifierName(): ?string
    {
        return $this->verifiedByFdUser?->name ?? $this->verifiedByUser?->name;
    }

    /** Compact state for the shop floor board and lists. */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'total' => $this->total_count,
            'checked' => $this->checked_count,
            'failed' => $this->failed_count,
            'corrected' => $this->corrected_count,
            'signed_off_by' => $this->signedOffBy?->name,
            'signed_off_at' => $this->signed_off_at?->toIso8601String(),
            'verify_result' => $this->verify_result,
            'verified_by' => $this->verifierName(),
            'verified_at' => $this->verified_at?->toIso8601String(),
        ];
    }
}
