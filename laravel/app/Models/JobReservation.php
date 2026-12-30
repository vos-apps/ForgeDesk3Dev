<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class JobReservation extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'business_job_id',
        'reservation_id',
        'job_number',
        'release_number',
        'job_name',
        'requested_by',
        'requested_by_id',
        'needed_by',
        'status',
        'notes',
        'fulfilled_by_id',
        'fulfilled_at',
        'source',
        'notify_special_received',
        'special_received_notified_at',
    ];

    protected $casts = [
        'needed_by' => 'date',
        'release_number' => 'integer',
        'fulfilled_at' => 'datetime',
        'notify_special_received' => 'boolean',
        'closed_with_doors' => 'boolean',
        'special_received_notified_at' => 'datetime',
    ];

    /**
     * Boot method to add model event listeners
     */
    protected static function boot()
    {
        parent::boot();

        // Auto-generate sequential reservation_id per job when creating
        static::creating(function ($reservation) {
            if (! $reservation->reservation_id && $reservation->business_job_id) {
                // Get the next reservation_id for this job
                $maxReservationId = static::where('business_job_id', $reservation->business_job_id)
                    ->max('reservation_id') ?? 0;
                $reservation->reservation_id = $maxReservationId + 1;
            }

            // Auto-generate sequential release_number per job_number when not explicitly provided
            if (! $reservation->release_number) {
                $maxRelease = static::where('job_number', $reservation->job_number)
                    ->max('release_number') ?? 0;
                $reservation->release_number = $maxRelease + 1;
            }
        });

        // When reservation status changes, recalculate committed quantities for all products
        static::updated(function ($reservation) {
            if ($reservation->isDirty('status')) {
                $reservation->syncAllProductCommittedQuantities();
                $reservation->businessJob?->syncAutoStatus();

                if ($reservation->status === 'cancelled') {
                    $reservation->archiveLinkedDocuments();
                }
            }
        });

        // When reservation is deleted, sync all products and job status, and
        // archive (never hard-delete) any document that was auto-attached to it.
        static::deleted(function ($reservation) {
            $reservation->syncAllProductCommittedQuantities();
            $reservation->businessJob?->syncAutoStatus();
            $reservation->archiveLinkedDocuments();
        });
    }

    /** The job document(s) auto-attached to this reservation (e.g. the EZ Estimate a material check ran against). */
    public function documents()
    {
        return $this->hasMany(JobDocument::class, 'job_reservation_id');
    }

    /** No longer needed once the reservation is cancelled/deleted — archived instead of deleted so the file stays available for audit. */
    public function archiveLinkedDocuments(): void
    {
        $this->documents()->where('archived', false)->get()->each(fn (JobDocument $doc) => $doc->archive());
    }

    /**
     * Sync committed quantities for all products in this reservation
     */
    public function syncAllProductCommittedQuantities()
    {
        // Get all product IDs from this reservation's items
        $productIds = $this->items()->pluck('product_id')->unique();

        foreach ($productIds as $productId) {
            $product = Product::find($productId);
            if (! $product) {
                continue;
            }

            $product->quantity_committed = JobReservationItem::binAwareCommitted($productId);
            $product->save();
            $product->updateStatus();
        }
    }

    /**
     * Get the business job this reservation belongs to
     */
    public function businessJob()
    {
        return $this->belongsTo(BusinessJob::class, 'business_job_id');
    }

    /**
     * The user account this reservation's requester points to (nullable — the
     * `requested_by` string stays as the display label).
     */
    public function requestedByUser()
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    /** The user who confirmed this reservation as fulfilled. */
    public function fulfilledBy()
    {
        return $this->belongsTo(User::class, 'fulfilled_by_id');
    }

    /** Users to email when every special-order item on this reservation has been received. */
    public function notifyUsers()
    {
        return $this->belongsToMany(User::class, 'job_reservation_notify_users', 'job_reservation_id', 'user_id')->withTimestamps();
    }

    /**
     * Apply the special-order notification settings from a request payload.
     * Enabling requires at least one recipient; changing the setup re-arms the one-shot notice.
     */
    public function applyNotifySettings(?bool $enabled, ?array $userIds): void
    {
        $changed = false;

        if ($enabled !== null && $enabled !== (bool) $this->notify_special_received) {
            $this->notify_special_received = $enabled;
            $changed = true;
        }
        if ($userIds !== null) {
            $ids = array_values(array_unique(array_map('intval', $userIds)));
            $diff = $this->notifyUsers()->sync($ids);
            $changed = $changed || $diff['attached'] || $diff['detached'];
        }
        if ($changed) {
            $this->special_received_notified_at = null;
        }
        $this->save();
    }

    /**
     * Get the reservation items
     */
    public function items()
    {
        return $this->hasMany(JobReservationItem::class, 'reservation_id');
    }

    /**
     * Get total requested quantity
     */
    public function getTotalRequestedAttribute()
    {
        return $this->items()->sum('requested_qty');
    }

    /**
     * Get total committed quantity
     */
    public function getTotalCommittedAttribute()
    {
        return $this->items()->sum('committed_qty');
    }

    /**
     * Get total consumed quantity
     */
    public function getTotalConsumedAttribute()
    {
        return $this->items()->sum('consumed_qty');
    }

    /**
     * Status labels for display
     */
    public static function statusLabels(): array
    {
        return [
            'draft' => 'Requested - Pending approval, inventory not yet committed',
            'active' => 'Active - Inventory committed, waiting to be pulled',
            'in_progress' => 'In Progress - Work started, team consuming inventory',
            'fulfilled' => 'Fulfilled - All inventory reconciled',
            'on_hold' => 'On Hold - Reserved but temporarily paused',
            'cancelled' => 'Cancelled - No inventory being held',
        ];
    }

    /**
     * Get human-readable status
     */
    public function getStatusLabelAttribute()
    {
        $labels = self::statusLabels();

        return $labels[$this->status] ?? $this->status;
    }
}
