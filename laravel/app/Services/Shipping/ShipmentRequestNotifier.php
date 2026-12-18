<?php

namespace App\Services\Shipping;

use App\Jobs\SendShipmentRequestNotice;
use App\Mail\ShipmentRequestMail;
use App\Models\CompanySetting;
use App\Models\Shipment;
use App\Models\ShipmentRequest;
use App\Models\ShipmentType;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Email for shipping requests. A new or revised request goes to the people chosen in Admin → Shipping Settings
 * once it has stopped changing for QUIET_SECONDS; an approval goes to them and the requester straight away.
 */
class ShipmentRequestNotifier
{
    /** Seconds a new or revised request waits, unchanged, before it is emailed. */
    public const QUIET_SECONDS = 120;

    /**
     * Holds the email for QUIET_SECONDS: a request moved again (Wednesday, then Thursday) or withdrawn in
     * that time sends only its latest state, or nothing. Queued after the caller's transaction commits.
     */
    public function requested(ShipmentRequest $r): void
    {
        $token = (string) Str::uuid();
        $r->forceFill(['mail_token' => $token])->saveQuietly();
        SendShipmentRequestNotice::dispatch($r->id, $token)->delay(now()->addSeconds(self::QUIET_SECONDS))->afterCommit();
    }

    /** Sends the held email now; called by SendShipmentRequestNotice once the request has gone quiet. */
    public function sendRequested(ShipmentRequest $r): void
    {
        $this->send($r, $this->recipients(), false);
    }

    /** @param Shipment $shipment the one created or moved by the approval */
    public function approved(ShipmentRequest $r, Shipment $shipment): void
    {
        $this->send($r, $this->recipients($r->requested_by), true, $shipment);
    }

    /**
     * Distinct, lower-cased addresses. People without a login are still emailed; disabled users (left the company)
     * are not.
     *
     * @return list<string>
     */
    private function recipients(?int $requesterId = null): array
    {
        $ids = array_filter(array_merge(CompanySetting::current()->shipment_request_notify_user_ids ?? [], [$requesterId]));

        return User::whereIn('id', $ids)->get()->reject(fn (User $u) => $u->is_disabled)
            ->pluck('email')->filter()->map(fn ($e) => mb_strtolower(trim($e)))->unique()->values()->all();
    }

    /** A mail problem is reported but never fails the request or the approval. */
    private function send(ShipmentRequest $r, array $to, bool $approved, ?Shipment $shipment = null): void
    {
        if ($to === []) {
            return;
        }
        try {
            Mail::to($to)->send($this->mail($r->fresh(['requester', 'decider', 'job']), $approved, $shipment?->fresh(['jobs', 'loads.type'])));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function mail(ShipmentRequest $r, bool $approved, ?Shipment $shipment): ShipmentRequestMail
    {
        $move = $r->kind === 'reschedule';
        $subject = $shipment ?? ($move ? $r->shipment()->with(['jobs', 'loads.type'])->first() : null);

        $job = $subject ? $subject->jobLabel() : ($r->job ? $r->job->job_name.' ('.$r->job->job_number.')' : $r->custom_job);
        $material = $subject
            ? $subject->loads->map(fn ($l) => $l->type?->name)
            : ShipmentType::whereIn('id', $r->shipment_type_ids ?? [])->pluck('name');
        if ($r->other_material) {
            $material->push('Other');
        }
        $day = fn ($d) => $d ? Carbon::parse($d)->format('D, M j, Y') : 'Not scheduled';

        $details = array_filter([
            'Shipment' => $subject?->shipment_number,
            'Job' => $job ?: 'No job',
            'Moving from' => $move ? $day($r->previous_date) : null,
            // An approver may pick a different day than the one asked for.
            ($move ? 'Moving to' : 'Ship date') => $day($approved ? $shipment->ship_date : $r->requested_date),
            'Destination' => $subject ? $subject->destination : $r->destination,
            'Material' => $material->filter()->implode(', '),
            'Requested by' => $r->requester?->name,
            'Approved by' => $approved ? $r->decider?->name : null,
        ]);
        $what = $move ? 'Reschedule request' : 'Shipping request';
        $base = rtrim(config('app.url', ''), '/');

        return new ShipmentRequestMail(
            heading: $what.($approved ? ' approved' : ' awaiting approval'),
            summary: ($subject ? $subject->shipment_number.' · ' : '').($job ?: 'No job'),
            details: $details,
            notes: $approved ? $r->decision_note : ($move ? null : $r->notes),
            url: $base.($approved ? '/shipments/'.$shipment->id : '/shipments/queue'),
            buttonLabel: $approved ? 'Open shipment' : 'Open shipping queue',
        );
    }
}
