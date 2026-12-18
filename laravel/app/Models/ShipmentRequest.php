<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShipmentRequest extends Model
{
    protected $fillable = ['requested_date', 'job_id', 'custom_job', 'destination', 'shipment_type_ids', 'notes', 'status',
        'requested_by', 'decided_by', 'decided_at', 'decision_note', 'shipment_id', 'kind', 'previous_date',
        'source', 'job_ids', 'carrier', 'load_counts', 'other_material'];

    protected $hidden = ['mail_token'];

    protected $casts = ['requested_date' => 'date:Y-m-d', 'previous_date' => 'date:Y-m-d', 'shipment_type_ids' => 'array', 'decided_at' => 'datetime',
        'job_ids' => 'array', 'load_counts' => 'array', 'other_material' => 'boolean'];

    /** Every job on the request: the field app can name several, a web request one. */
    public function jobIds(): array
    {
        return array_values(array_unique(array_filter($this->job_ids ?: [$this->job_id])));
    }

    /** Once a request is decided or withdrawn, its bell entry is done with. */
    public function clearNotification(?int $userId): void
    {
        SystemNotification::active()->where('type', 'shipment_request')->get()
            ->filter(fn ($n) => ($n->data['shipment_request_id'] ?? null) === $this->id)
            ->each(fn ($n) => $n->update(['dismissed_at' => now(), 'dismissed_by_user_id' => $userId]));
    }

    /** A pending move is moot once the shipment is moved some other way, leaves, is cancelled or is deleted. */
    public static function closeReschedules(Shipment $shipment, ?int $userId): void
    {
        static::where('kind', 'reschedule')->where('shipment_id', $shipment->id)->where('status', 'pending')->get()
            ->each(function (self $r) use ($userId) {
                $r->clearNotification($userId);
                $r->update(['status' => 'withdrawn', 'decided_by' => $userId, 'decided_at' => now(),
                    'decision_note' => 'Closed automatically: the shipment changed before this was decided.']);
            });
    }

    public function job()
    {
        return $this->belongsTo(BusinessJob::class, 'job_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }
}
