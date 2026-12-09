<?php

namespace App\Services\Shipping;

use App\Models\Shipment;
use App\Models\ShipmentRequest;
use App\Models\SystemNotification;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Ship-date changes by someone who can request shipments but not approve them: every one becomes a pending
 * reschedule request for a manager or admin, wherever it was made (a drag on the queue, the shipment's edit
 * form, a new shipment given a date, or the field app). The shipment keeps its date until it is approved.
 */
class ShipmentReschedule
{
    public function __construct(private ShipmentRequestNotifier $notifier) {}

    /** Whether this user's date changes need approval. */
    public static function needsApproval(?User $user): bool
    {
        return $user !== null && $user->hasPermission('shipments.request') && ! $user->hasPermission('shipments.approve');
    }

    /**
     * Ask to move `$s` (locked by the caller, inside its transaction) to `$date`. There is one pending move per
     * shipment: asking again revises it, and asking for the date it already has withdraws it.
     *
     * @return array{request: ?ShipmentRequest, created: bool, withdrawn: bool}
     */
    public function request(Shipment $s, ?string $date, User $user): array
    {
        abort_unless(in_array($s->status, ['draft', 'pre_check_done'], true), 422, 'A shipment that has shipped cannot be rescheduled.');

        $pending = ShipmentRequest::where('kind', 'reschedule')->where('shipment_id', $s->id)->where('status', 'pending')->first();
        if ($pending && $pending->requested_by !== $user->id && ! $user->hasPermission('shipments.approve')) {
            abort(422, 'Someone else already has a pending move for this shipment.');
        }

        $current = $s->ship_date?->toDateString();
        if ($date === $current) {
            if ($pending) {
                $pending->clearNotification($user->id);
                $pending->update(['status' => 'withdrawn', 'decided_by' => $user->id, 'decided_at' => now()]);
            }

            return ['request' => null, 'created' => false, 'withdrawn' => (bool) $pending];
        }
        abort_if($date === null, 422, 'Only a manager or admin can clear a ship date.');
        if ($pending && $pending->requested_date->toDateString() === $date) {
            return ['request' => $pending, 'created' => false, 'withdrawn' => false];
        }

        $values = ['requested_date' => $date, 'previous_date' => $current, 'requested_by' => $user->id];
        if ($pending) {
            $pending->clearNotification($user->id);
            $pending->update($values);
            $r = $pending;
        } else {
            $r = ShipmentRequest::create($values + ['kind' => 'reschedule', 'shipment_id' => $s->id, 'status' => 'pending']);
        }

        $from = $current ? Carbon::parse($current)->format('M j') : 'not scheduled';
        SystemNotification::create(['type' => 'shipment_request', 'level' => 'info',
            'title' => 'Reschedule awaiting approval',
            'message' => $user->name.' asked to move '.$s->shipment_number.($s->jobLabel() ? ' ('.$s->jobLabel().')' : '')
                .' from '.$from.' to '.Carbon::parse($date)->format('M j').'.',
            'data' => ['shipment_request_id' => $r->id]]);
        $this->notifier->requested($r);   // emailed once it has been quiet for a couple of minutes

        return ['request' => $r, 'created' => ! $pending, 'withdrawn' => false];
    }
}
