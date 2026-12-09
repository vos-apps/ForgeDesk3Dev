<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Models\ShipmentRequest;
use App\Models\ShipmentType;
use App\Models\SystemNotification;
use App\Services\Shipping\ShipmentRequestNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Shipping requests raised from the shipping queue and approved/rejected by a manager or admin. */
class ShipmentRequestController extends Controller
{
    public function __construct(private ShipmentRequestNotifier $notifier) {}

    public function index(Request $request)
    {
        $status = array_filter(explode(',', (string) $request->query('status', 'pending')));
        $rows = ShipmentRequest::with(['job:id,job_number,job_name,site_address', 'requester:id,name', 'decider:id,name',
            'shipment:id,shipment_number,destination,custom_jobs', 'shipment.jobs:id,job_number,job_name', 'shipment.loads.type:id,name'])
            ->whereIn('status', $status)->orderBy('requested_date')->orderBy('id')->limit(500)->get();
        $types = ShipmentType::pluck('name', 'id');
        $jobs = \App\Models\BusinessJob::whereIn('id', $rows->flatMap(fn ($r) => $r->job_ids ?? [])->unique()->all())->get(['id', 'job_number', 'job_name'])->keyBy('id');

        return response()->json($rows->map(fn (ShipmentRequest $r) => $r->toArray() + [
            'mine' => $r->requested_by === $request->user()->id,
            'type_names' => collect($r->shipment_type_ids ?? [])->map(fn ($id) => $types[$id] ?? null)->filter()->values(),
            // Field-app requests can name several jobs; job stays the first one.
            'jobs' => collect($r->job_ids ?? [])->map(fn ($id) => $jobs->get($id))->filter()->values(),
            'load_lines' => collect($r->shipment_type_ids ?? [])->map(fn ($id) => trim(($types[$id] ?? '').(isset($r->load_counts[(string) $id]) ? ' × '.$r->load_counts[(string) $id] : '')))->filter()->values(),
        ])->values());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'requested_date' => 'required|date',
            'job_id' => ['nullable', 'integer', Rule::exists('business_jobs', 'id')],
            'custom_job' => 'nullable|string|max:120',
            'destination' => 'nullable|string|max:255',
            'shipment_type_ids' => 'nullable|array|max:20',
            'shipment_type_ids.*' => ['integer', 'distinct', Rule::exists('shipment_types', 'id')->where('is_active', true)],
            'notes' => 'nullable|string|max:5000',
        ]);
        if (empty($data['job_id']) && blank($data['custom_job'] ?? null)) {
            return response()->json(['message' => 'Pick a job or enter a job name.', 'errors' => ['job_id' => ['Pick a job or enter a job name.']]], 422);
        }

        $r = ShipmentRequest::create($data + ['status' => 'pending', 'requested_by' => $request->user()->id]);

        // In-app only: shows in the bell for admins and anyone who can approve requests.
        $r->load('job:id,job_number,job_name');
        $what = $r->job ? $r->job->job_name.' ('.$r->job->job_number.')' : $r->custom_job;
        SystemNotification::create(['type' => 'shipment_request', 'level' => 'info',
            'title' => 'Shipping request awaiting approval',
            'message' => $request->user()->name.' requested a shipment for '.$what.' on '.$r->requested_date->format('M j').'.',
            'data' => ['shipment_request_id' => $r->id]]);
        $this->notifier->requested($r);

        return response()->json($r->fresh(), 201);
    }

    /**
     * Ask to move an existing shipment to another date (a drag on the queue). The shipment keeps its date until
     * this is approved. There is one pending move per shipment: asking again revises it, and asking for the date
     * the shipment is already on withdraws it.
     */
    public function reschedule(Request $request)
    {
        $data = $request->validate(['shipment_id' => 'required|integer', 'requested_date' => 'present|nullable|date']);
        $date = $data['requested_date'] ? Carbon::parse($data['requested_date'])->toDateString() : null;
        $user = $request->user();

        return DB::transaction(function () use ($data, $date, $user) {
            // Locking the shipment also stops two drags from each creating a pending request.
            $s = Shipment::whereKey($data['shipment_id'])->lockForUpdate()->firstOrFail();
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

                return response()->json(['withdrawn' => (bool) $pending]);
            }
            abort_if($date === null, 422, 'Only a manager or admin can clear a ship date.');
            if ($pending && $pending->requested_date->toDateString() === $date) {
                return response()->json($pending);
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

            return response()->json($r->fresh(), $pending ? 200 : 201);
        });
    }

    public function approve(Request $request, int $id)
    {
        $data = $request->validate(['ship_date' => 'nullable|date', 'decision_note' => 'nullable|string|max:2000']);

        $shipment = DB::transaction(function () use ($id, $data, $request) {
            $r = ShipmentRequest::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($r->status === 'pending', 422, 'This request has already been '.$r->status.'.');
            $decision = ['status' => 'approved', 'decided_by' => $request->user()->id, 'decided_at' => now(),
                'decision_note' => $data['decision_note'] ?? null];

            if ($r->kind === 'reschedule') {
                $s = Shipment::whereKey($r->shipment_id)->lockForUpdate()->first();
                abort_unless($s && in_array($s->status, ['draft', 'pre_check_done'], true), 422, 'This shipment can no longer be rescheduled.');
                $r->clearNotification($request->user()->id);
                // Decided first, so moving the shipment doesn't auto-close this request.
                $r->update($decision);
                $s->update(['ship_date' => $data['ship_date'] ?? $r->requested_date]);
                $this->notifier->approved($r, $s);

                return $s;
            }

            $s = Shipment::create([
                'shipment_number' => Shipment::nextNumber(), 'status' => 'draft', 'created_by' => $r->requested_by ?? $request->user()->id,
                'ship_date' => $data['ship_date'] ?? $r->requested_date, 'destination' => $r->destination, 'carrier' => $r->carrier,
                'custom_jobs' => $r->custom_job ? [$r->custom_job] : null,
                'notes' => $r->notes,
            ]);
            if ($jobIds = $r->jobIds()) {
                $s->jobs()->sync($jobIds);
            }
            foreach ($r->shipment_type_ids ?? [] as $typeId) {
                $s->loads()->create(['shipment_type_id' => $typeId, 'piece_count' => $r->load_counts[(string) $typeId] ?? null]);
            }
            $r->clearNotification($request->user()->id);
            $r->update($decision + ['shipment_id' => $s->id]);
            $this->notifier->approved($r, $s);

            return $s;
        });

        return response()->json(['shipment_id' => $shipment->id, 'shipment_number' => $shipment->shipment_number]);
    }

    public function reject(Request $request, int $id)
    {
        $data = $request->validate(['decision_note' => 'nullable|string|max:2000']);
        $r = ShipmentRequest::findOrFail($id);
        abort_unless($r->status === 'pending', 422, 'This request has already been '.$r->status.'.');
        $r->clearNotification($request->user()->id);
        $r->update(['status' => 'rejected', 'decided_by' => $request->user()->id, 'decided_at' => now(), 'decision_note' => $data['decision_note'] ?? null]);

        return response()->json($r->fresh());
    }

    /** The requester (or an approver) can withdraw a request that has not been decided. */
    public function withdraw(Request $request, int $id)
    {
        $r = ShipmentRequest::findOrFail($id);
        abort_unless($r->requested_by === $request->user()->id || $request->user()->hasPermission('shipments.approve'), 403, 'Only the requester can withdraw this.');
        abort_unless($r->status === 'pending', 422, 'This request has already been '.$r->status.'.');
        $r->clearNotification($request->user()->id);
        $r->update(['status' => 'withdrawn', 'decided_by' => $request->user()->id, 'decided_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
