<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class BusinessJob extends Model
{
    use HasFactory, SoftDeletes;

    /** Job numbers that are dates ("7/23/26", "10-13-26") rather than real project numbers. */
    public static function isDateJobNumber(?string $number): bool
    {
        return (bool) preg_match('#^\d{1,2}[/\-.]\d{1,2}([/\-.]\d{2,4})?$#', trim((string) $number));
    }

    /** Project Engineer review applies to real job numbers starting with 1 or 4; dated or other numbers skip it. */
    public function requiresPeReview(): bool
    {
        $n = trim((string) $this->job_number);

        return $n !== '' && ! self::isDateJobNumber($n) && in_array($n[0], ['1', '4'], true);
    }

    protected $fillable = [
        'job_number',
        'job_name',
        'customer_name',
        'project_manager',
        'project_manager_id',
        'superintendent',
        'superintendent_id',
        'site_address',
        'contact_name',
        'contact_phone',
        'contact_email',
        'status',
        'start_date',
        'target_completion_date',
        'actual_completion_date',
        'notes',
        'created_by_id',
    ];

    protected $casts = [
        'start_date' => 'date',
        'target_completion_date' => 'date',
        'actual_completion_date' => 'date',
    ];

    // Status configuration
    public static $statuses = [
        'active' => 'Active',
        'on_hold' => 'On Hold',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'permanent' => 'Permanent',
    ];

    /**
     * Get the user who created this job
     */
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * The user account this job's project manager points to (nullable — the
     * `project_manager` string stays as the display label).
     */
    public function projectManager()
    {
        return $this->belongsTo(User::class, 'project_manager_id');
    }

    /**
     * The user account this job's site superintendent points to (nullable — the
     * `superintendent` string stays as the display label). Named *User to avoid
     * colliding with the `superintendent` string column.
     */
    public function superintendentUser()
    {
        return $this->belongsTo(User::class, 'superintendent_id');
    }

    /**
     * Get all door/frame configurations for this job
     */
    public function doorFrameConfigurations()
    {
        return $this->hasMany(DoorFrameConfiguration::class, 'business_job_id');
    }

    /**
     * Get all job reservations for this job
     */
    public function jobReservations()
    {
        return $this->hasMany(JobReservation::class, 'business_job_id');
    }

    /**
     * Get fabrication work orders for this job
     */
    public function workOrders()
    {
        return $this->hasMany(\App\Models\FdWorkOrder::class, 'business_job_id')->orderBy('release_number');
    }

    public function shipments()
    {
        return $this->belongsToMany(Shipment::class, 'business_job_shipment')->withTimestamps();
    }

    /**
     * Division derived from first character of job_number
     */
    public function getDivisionAttribute(): string
    {
        return $this->job_number ? substr($this->job_number, 0, 1) : '—';
    }

    /**
     * Get formatted status label
     */
    public function getStatusLabelAttribute()
    {
        return self::$statuses[$this->status] ?? $this->status;
    }

    /**
     * Check if job is active
     */
    public function isActive()
    {
        return $this->status === 'active';
    }

    /**
     * Check if job is completed
     */
    public function isCompleted()
    {
        return $this->status === 'completed';
    }

    /**
     * Auto-sync job status from its reservations and work orders:
     *  - completed once it has at least one of either, every reservation is fulfilled/cancelled and every
     *    non-archived work order has been marked Complete (that status is gated on its elevations, steps
     *    and stages all being done, so a work order with nothing on it yet still counts as open);
     *  - back to active while anything is open again.
     * Cancelled, on-hold and permanent jobs are never changed. Runs when a work order's status changes or
     * it is archived, and when a reservation changes status or is deleted; `jobs:sync-status` re-runs it
     * for every job.
     */
    public function syncAutoStatus(): void
    {
        // Don't override manually set terminal/hold statuses; permanent jobs never end
        if (in_array($this->status, ['cancelled', 'on_hold', 'permanent'])) {
            return;
        }

        $openReservations = $this->jobReservations()
            ->whereNotIn('status', ['fulfilled', 'cancelled'])
            ->count();

        $openWorkOrders = $this->workOrders()->where('archived', false)->where('status', '!=', 'complete')->count();

        $totalItems = $this->jobReservations()->count() + $this->workOrders()->count();

        if ($totalItems > 0 && $openReservations === 0 && $openWorkOrders === 0) {
            $this->updateQuietly(['status' => 'completed']);
        } elseif ($openReservations > 0 || $openWorkOrders > 0) {
            $this->updateQuietly(['status' => 'active']);
        }
    }

    /**
     * Whole days until the target completion date (negative when overdue).
     * Measured from the start of today so it lands on a whole day rather than a
     * fractional value like 12.457.
     */
    public function getDaysUntilCompletionAttribute()
    {
        if (! $this->target_completion_date || $this->isCompleted()) {
            return null;
        }

        return (int) floor(
            now()->startOfDay()->diffInDays($this->target_completion_date, false)
        );
    }
}
