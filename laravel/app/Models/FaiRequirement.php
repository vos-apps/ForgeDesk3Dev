<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The first article inspection owed by a program on a job. A failed FAI stays owed until one passes. */
class FaiRequirement extends Model
{
    public const OPEN = ['required', 'failed'];

    protected $fillable = [
        'fab_program_id', 'business_job_id', 'first_elevation_id', 'status', 'satisfied_by_inspection_id',
        'waived_by_user_id', 'waive_reason', 'waived_at',
    ];

    protected $casts = ['waived_at' => 'datetime'];

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(FabProgram::class, 'fab_program_id');
    }

    public function businessJob(): BelongsTo
    {
        return $this->belongsTo(BusinessJob::class);
    }

    public function firstElevation(): BelongsTo
    {
        return $this->belongsTo(FdWoElevation::class, 'first_elevation_id');
    }

    public function waivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waived_by_user_id');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(QualityInspection::class)->orderByDesc('inspected_at')->orderByDesc('id');
    }
}
