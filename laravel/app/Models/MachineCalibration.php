<?php

namespace App\Models;

use App\Services\CutFlow\CutStationStats;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/** A calibration a machine gets on a schedule, and the dimensions it checks. */
class MachineCalibration extends Model
{
    public const UNITS = ['in', 'mm', 'deg'];

    /** Days ahead that a calibration counts as due soon: most are weekly, so not long. */
    private const DUE_SOON_DAYS = 2;

    protected $fillable = ['machine_id', 'name', 'instructions', 'interval_count', 'interval_unit', 'start_date', 'unit', 'points', 'active'];

    protected $casts = ['start_date' => 'date:Y-m-d', 'points' => 'array', 'active' => 'boolean', 'interval_count' => 'integer'];

    protected $appends = ['frequency_label', 'next_due_date', 'is_overdue', 'is_due_soon'];

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(MachineCalibrationRun::class, 'calibration_id');
    }

    public function latestRun(): HasOne
    {
        return $this->hasOne(MachineCalibrationRun::class, 'calibration_id')->ofMany(['performed_on' => 'max', 'id' => 'max']);
    }

    public function getFrequencyLabelAttribute(): string
    {
        return MaintenanceTask::describeInterval($this->interval_count, $this->interval_unit);
    }

    /** Y-m-d: the start date until it has been done once, then one interval after the last time. Null when paused. */
    public function getNextDueDateAttribute(): ?string
    {
        if (! $this->active) {
            return null;
        }
        if (! $last = $this->latestRun?->performed_on) {
            return $this->start_date?->toDateString();
        }
        $n = $this->interval_count;

        return (match ($this->interval_unit) {
            'day' => $last->copy()->addDays($n),
            'month' => $last->copy()->addMonthsNoOverflow($n),
            'year' => $last->copy()->addYearsNoOverflow($n),
            default => $last->copy()->addWeeks($n),
        })->toDateString();
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->next_due_date !== null && $this->next_due_date < self::today()->toDateString();
    }

    public function getIsDueSoonAttribute(): bool
    {
        return $this->next_due_date !== null && ! $this->is_overdue
            && $this->next_due_date <= self::today()->addDays(self::DUE_SOON_DAYS)->toDateString();
    }

    private static function today(): Carbon
    {
        return now(CutStationStats::SHOP_TIMEZONE);
    }
}
