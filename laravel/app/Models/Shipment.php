<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Shipment extends Model
{
    use SoftDeletes;

    public const STATUSES = ['draft', 'pre_check_done', 'shipped', 'awaiting_verification', 'delivered', 'delivered_issues', 'picked_up', 'cancelled'];

    /** Not yet delivered or cancelled: what the field app is shown. */
    public const OPEN_STATUSES = ['draft', 'pre_check_done', 'shipped'];

    protected $fillable = [
        'shipment_number', 'status', 'ship_date', 'destination', 'custom_jobs', 'carrier', 'notes',
        'created_by', 'work_order_id', 'trip_group_id', 'shipped_at', 'cancel_reason', 'cancelled_at', 'cancelled_by', 'verified_at', 'verified_by', 'verification_notes',
        'pickup_location_id', 'pickup_address', 'pickup_lat', 'pickup_lng',
        'dropoff_location_id', 'dropoff_address', 'dropoff_lat', 'dropoff_lng',
        'pickup_by_others', 'picked_up_by', 'picked_up_at',
    ];

    protected $casts = ['ship_date' => 'date:Y-m-d', 'shipped_at' => 'datetime', 'cancelled_at' => 'datetime', 'verified_at' => 'datetime', 'picked_up_at' => 'datetime', 'pickup_by_others' => 'boolean',
        'pickup_lat' => 'float', 'pickup_lng' => 'float', 'dropoff_lat' => 'float', 'dropoff_lng' => 'float', 'custom_jobs' => 'array'];

    protected static function booted(): void
    {
        // A queue position only means something within its day: changing the date sends the shipment to the end of the new one.
        static::updating(function (Shipment $s) {
            if ($s->isDirty('ship_date')) {
                $s->queue_position = null;
            }
        });

        static::updated(function (Shipment $s) {
            if ($s->wasChanged('ship_date') || ($s->wasChanged('status') && ! in_array($s->status, ['draft', 'pre_check_done'], true))) {
                ShipmentRequest::closeReschedules($s, auth()->id());
            }
        });
        static::deleted(fn (Shipment $s) => ShipmentRequest::closeReschedules($s, auth()->id()));

        // Here rather than in a controller: shipping happens from the office, a pre-check, a pickup and the field app.
        static::updated(function (Shipment $s) {
            if ($s->wasChanged('status') && in_array($s->status, ['shipped', 'picked_up'], true)
                && in_array($s->getOriginal('status'), \App\Services\Shipping\WorkOrderShipmentService::EDITABLE, true)) {
                try {
                    $svc = app(\App\Services\Shipping\WorkOrderShipmentService::class);
                    // What the work order doesn't have complete only partly left: the rest goes on the next trip.
                    if ($svc->tagIncomplete($s)) {
                        $svc->carryOverPartials($s, auth()->id());
                    }
                    $svc->scheduleRemaining($s, auth()->id());
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('Failed to create follow-up shipment', ['shipment_id' => $s->id, 'message' => $e->getMessage()]);
                }
            }
        });
    }

    /** Within-day order on the shipping queue: hand-sequenced first, then the rest by number. */
    public function scopeQueueOrder($q)
    {
        return $q->orderByRaw('queue_position IS NULL')->orderBy('queue_position')->orderBy('shipment_number');
    }

    public function jobs()
    {
        return $this->belongsToMany(BusinessJob::class, 'business_job_shipment')->withTimestamps()->orderBy('business_jobs.job_number');
    }

    public function workOrder()
    {
        return $this->belongsTo(FdWorkOrder::class, 'work_order_id');
    }

    /** Elevations on this shipment; pivot carries the partial-delivery tag and note. */
    public function elevations()
    {
        return $this->belongsToMany(FdWoElevation::class, 'shipment_elevations', 'shipment_id', 'elevation_id')
            ->withPivot(['quantity', 'partial', 'partial_note'])->withTimestamps()->orderBy('fd_wo_elevations.id');
    }

    public function pickupLocation()
    {
        return $this->belongsTo(ShipmentLocation::class, 'pickup_location_id');
    }

    public function dropoffLocation()
    {
        return $this->belongsTo(ShipmentLocation::class, 'dropoff_location_id');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function documents()
    {
        return $this->hasMany(ShipmentDocument::class)->orderBy('id');
    }

    public function loads()
    {
        return $this->hasMany(ShipmentLoad::class);
    }

    public function inspections()
    {
        return $this->hasMany(ShipmentInspection::class)->orderByDesc('performed_at');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Shipped but no post-delivery inspection yet: what the field app is shown. */
    public function scopeAwaitingPostCheck($q)
    {
        return $q->where('status', 'shipped');
    }

    public static function nextNumber(): string
    {
        $max = static::withTrashed()->where('shipment_number', 'like', 'SHP-%')->pluck('shipment_number')
            ->map(fn ($n) => (int) substr($n, 4))->max() ?? 0;

        return sprintf('SHP-%05d', $max + 1);
    }

    /** "Job name (number)" labels, comma-joined, shown to crews and in lists. */
    public function jobLabel(): ?string
    {
        $labels = $this->jobs->map(fn ($j) => trim(($j->job_name ?? '').' '.($j->job_number ? '('.$j->job_number.')' : '')))
            ->filter()->values();

        $labels = $labels->concat($this->custom_jobs ?? [])->values();

        return $labels->isEmpty() ? null : $labels->implode(', ');
    }
}
