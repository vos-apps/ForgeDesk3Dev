<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One dimension of a calibration: what it should have been and what it measured. */
class MachineCalibrationReading extends Model
{
    public $timestamps = false;

    protected $fillable = ['run_id', 'label', 'expected', 'actual', 'tolerance'];

    protected $casts = ['expected' => 'float', 'actual' => 'float', 'tolerance' => 'float'];

    protected $appends = ['variance', 'in_tolerance'];

    /** Actual minus expected: positive means it came out too long. */
    public function getVarianceAttribute(): float
    {
        return round($this->actual - $this->expected, 4);
    }

    /** Null when the dimension has no tolerance to judge it by. */
    public function getInToleranceAttribute(): ?bool
    {
        return $this->tolerance === null ? null : abs($this->variance) <= $this->tolerance + 0.00001;
    }
}
