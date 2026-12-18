<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MaintenanceTask extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'machine_id',
        'title',
        'description',
        'frequency',
        'assigned_to',
        'interval_count',
        'interval_unit',
        'start_date',
        'status',
        'priority',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'interval_count' => 'integer',
    ];

    protected $appends = ['next_due_date', 'is_overdue', 'is_due_soon', 'last_performed_at', 'frequency_label'];

    public const UNITS = ['day', 'week', 'month', 'year'];

    /** "Every 2 weeks", "Monthly", or "As required" when the task has no repeat interval. */
    public static function describeInterval(?int $count, ?string $unit): string
    {
        if (! $count || ! in_array($unit, self::UNITS, true)) {
            return 'As required';
        }
        if ($count === 1) {
            return ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly', 'year' => 'Yearly'][$unit];
        }

        return "Every {$count} {$unit}s";
    }

    public function machine()
    {
        return $this->belongsTo(Machine::class);
    }

    public function maintenanceRecords()
    {
        return $this->hasMany(MaintenanceRecord::class, 'task_id');
    }

    public function assignedUser()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function getFrequencyLabelAttribute(): string
    {
        return self::describeInterval($this->interval_count, $this->interval_unit);
    }

    /** Date of the latest service logged against this task (uses the loaded records when there are any). */
    public function getLastPerformedAtAttribute(): ?string
    {
        $at = $this->relationLoaded('maintenanceRecords')
            ? $this->maintenanceRecords->max('performed_at')
            : $this->maintenanceRecords()->max('performed_at');

        return $at ? Carbon::parse($at)->toDateString() : null;
    }

    /** Y-m-d: one interval after the last service, or after the start date before the first one. */
    public function getNextDueDateAttribute(): ?string
    {
        if (! $this->interval_count || ! in_array($this->interval_unit, self::UNITS, true)) {
            return null;
        }
        $base = $this->last_performed_at ?? $this->start_date?->toDateString() ?? $this->created_at?->toDateString();
        if (! $base) {
            return null;
        }

        $date = Carbon::parse($base);
        $n = $this->interval_count;

        // No overflow: monthly from Jan 31 is due Feb 28, not Mar 3.
        $due = match ($this->interval_unit) {
            'day' => $date->addDays($n),
            'week' => $date->addWeeks($n),
            'month' => $date->addMonthsNoOverflow($n),
            'year' => $date->addYearsNoOverflow($n),
        };

        return $due->toDateString();
    }

    /** Only active tasks fall due; paused and retired ones never show as overdue. */
    public function getIsOverdueAttribute(): bool
    {
        $nextDue = $this->next_due_date;

        return $this->isActive() && $nextDue !== null && $nextDue < now()->toDateString();
    }

    public function getIsDueSoonAttribute(): bool
    {
        $nextDue = $this->next_due_date;

        return $this->isActive() && $nextDue !== null && $nextDue >= now()->toDateString()
            && $nextDue <= now()->addDays(14)->toDateString();
    }

    private function isActive(): bool
    {
        return ($this->status ?? 'active') === 'active';
    }
}
