<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One time a calibration was done. */
class MachineCalibrationRun extends Model
{
    protected $fillable = ['calibration_id', 'performed_on', 'performed_by', 'notes'];

    protected $casts = ['performed_on' => 'date:Y-m-d'];

    public function calibration(): BelongsTo
    {
        return $this->belongsTo(MachineCalibration::class, 'calibration_id');
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function readings(): HasMany
    {
        return $this->hasMany(MachineCalibrationReading::class, 'run_id')->orderBy('id');
    }
}
