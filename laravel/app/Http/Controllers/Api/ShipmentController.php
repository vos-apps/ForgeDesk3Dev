<?php

namespace App\Http\Controllers\Api;

use App\Support\Search;
use App\Http\Controllers\Controller;
use App\Models\FdWoElevation;
use App\Models\BusinessJob;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\ShipmentInspection;
use App\Models\ShipmentInspectionPhoto;
use App\Models\ShipmentLocation;
use App\Services\ImageSanitizer;
use App\Services\Shipping\ShipmentInspectionService;
use App\Services\Shipping\ShipmentReschedule;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;


/**
 * Shipments and their pre-shipment inspection. Post-delivery inspections arrive from the
 * field app through App\Services\Fleet\FieldSync, not through here.
 */
class ShipmentController extends Controller
{
    public function __construct(private ShipmentInspectionService $inspections) {}

    public function index(Request $request)
    {
        $q = Shipment::with(['jobs:id,job_number,job_name,site_address', 'loads.type:id,name', 'elevations.workOrder.businessJob:id,job_number'])
            ->withCount(['inspections', 'elevations'])->orderByDesc('id');
        if ($request->filled('status')) {
            $q->whereIn('status', array_filter(explode(',', (string) $request->query('status'))));
        }
        if ($request->filled('job_id')) {
            $q->whereHas('jobs', fn ($j) => $j->where('business_jobs.id', (int) $request->query('job_id')));
        }
        if ($request->filled('search')) {
            Search::apply($q, $request->query('search'), ['shipment_number', 'destination', 'custom_jobs', 'jobs.job_number', 'jobs.job_name']);
        }

        $rows = $q->limit(500)->get();
        $trips = app(\App\Services\Shipping\WorkOrderShipmentService::class)->tripLabels($rows);

        return response()->json($rows->map(function (Shipment $r) use ($trips) {
            // One chip per work order on the load: its release label, the elevations of it on this shipment, and their tags.
            $workOrders = $r->elevations->groupBy('work_order_id')->map(function ($els) {
                $wo = $els->first()->workOrder;

                return [
                    'id' => (int) $els->first()->work_order_id,
                    'label' => $wo ? $wo->releaseLabel() : 'WO #'.$els->first()->work_order_id,
                    'elevations' => $els->count(),
                    'tags' => $els->map(fn ($e) => $e->elevation_tag ?: '#'.$e->id)->values()->all(),
                    'partial' => $els->contains(fn ($e) => (bool) $e->pivot->partial),
                ];
            })->values()->all();
            $arr = $r->toArray();
            unset($arr['elevations']);

            return $arr + ['trip' => $trips[$r->id] ?? null, 'work_orders' => $workOrders];
        }));
    }

    /**
     * Shipping queue window: everything dated inside [from, to], plus the open shipments that need
     * attention regardless of the window (past-due and not-yet-scheduled drafts).
     */
    public function queue(Request $request)
    {
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);
        $from = Carbon::parse($request->query('from', now()->startOfWeek()))->toDateString();
        $to = Carbon::parse($request->query('to', Carbon::parse($from)->addDays(13)))->toDateString();
        $open = ['draft', 'pre_check_done'];

        $rows = Shipment::with(['jobs:id,job_number,job_name,site_address', 'loads.type:id,name', 'inspections:id,shipment_id,phase,result',
            'workOrder', 'elevations.workOrder', 'dropoffLocation:id,name'])
            ->where('status', '!=', 'cancelled')
            ->where(fn ($w) => $w->whereBetween('ship_date', [$from, $to])
                ->orWhere(fn ($x) => $x->whereNull('ship_date')->whereIn('status', $open))
                ->orWhere(fn ($x) => $x->where('ship_date', '<', $from)->whereIn('status', $open)))
            ->orderBy('ship_date')->queueOrder()->get();

        $trips = app(\App\Services\Shipping\WorkOrderShipmentService::class)->tripLabels($rows);
        $qcTags = app(\App\Services\Quality\ShipmentInspectionGate::class)
            ->pendingTags($rows->flatMap(fn ($r) => $r->elevations->pluck('id')), (bool) $request->user()?->isAdmin());

        return response()->json(['from' => $from, 'to' => $to, 'shipments' => $rows->map(fn (Shipment $r) => [
            'trip' => $trips[$r->id] ?? null, 'id' => $r->id, 'shipment_number' => $r->shipment_number, 'status' => $r->status,
            'ship_date' => $r->ship_date?->format('Y-m-d'), 'destination' => $r->destination, 'carrier' => $r->carrier,
            'pickup_by_others' => (bool) $r->pickup_by_others, 'picked_up_by' => $r->picked_up_by,
            'dropoff_name' => $r->dropoffLocation?->name,
            // The work order that created the card, plus any others with elevations on the load.
            'work_orders' => collect([$r->workOrder])->concat($r->elevations->pluck('workOrder'))
                ->filter()->unique('id')->pluck('release_token')->unique()->values(),
            'jobs' => $r->jobs, 'custom_jobs' => $r->custom_jobs ?? [], 'loads' => $r->loads,
            'pre_result' => $r->inspections->firstWhere('phase', 'pre')?->result,
            'post_result' => $r->inspections->firstWhere('phase', 'post')?->result,
            'movable' => in_array($r->status, $open, true),
            // Elevations on the load still waiting on a QC inspection: the card gets orange hash marks.
            'qc_pending' => $r->elevations->filter(fn ($e) => isset($qcTags[$e->id]))->count(),
        ])->values()]);
    }

    /**
     * Drag-and-drop on the queue: reschedule and/or sequence within a day. Only shipments that haven't left can
     * change date; any dated shipment can be re-sequenced within its own day. When `before_id` is sent the
     * shipment is placed ahead of that one, or at the end of the day if it is null.
     */
    public function schedule(Request $request, int $id)
    {
        $shipment = Shipment::findOrFail($id);
        $data = $request->validate(['ship_date' => 'present|nullable|date', 'before_id' => 'nullable|integer']);
        $date = $data['ship_date'] ? Carbon::parse($data['ship_date'])->toDateString() : null;
        $moving = $shipment->ship_date?->toDateString() !== $date;
        if ($moving && ! in_array($shipment->status, ['draft', 'pre_check_done'], true)) {
            return response()->json(['message' => 'A shipment that has shipped cannot be rescheduled.'], 422);
        }
        // Someone who requests shipments but can't approve them can't move one outright (see ShipmentRequestController::reschedule).
        if ($moving && ShipmentReschedule::needsApproval($request->user())) {
            return response()->json(['message' => 'Changing the ship date needs approval. Submit a reschedule request.'], 403);
        }

        DB::transaction(function () use ($shipment, $date, $moving, $request, $data) {
            if ($moving) {
                $shipment->update(['ship_date' => $date]);
            }
            if ($date !== null && $request->has('before_id')) {
                $this->placeInDay($shipment->id, $date, isset($data['before_id']) ? (int) $data['before_id'] : null);
            }
        });

        return response()->json($shipment->fresh(['jobs:id,job_number,job_name,site_address', 'loads.type:id,name']));
    }

    /** Renumbers every shipment on the day, including any the queue's search box was hiding. */
    private function placeInDay(int $id, string $date, ?int $beforeId): void
    {
        $ids = Shipment::whereDate('ship_date', $date)->where('status', '!=', 'cancelled')->where('id', '!=', $id)
            ->queueOrder()->lockForUpdate()->pluck('id')->all();
        $at = $beforeId === null ? false : array_search($beforeId, $ids, true);
        array_splice($ids, $at === false ? count($ids) : $at, 0, [$id]);

        // Base query: re-sequencing isn't an edit to the shipment, so updated_at stays put.
        foreach ($ids as $i => $shipmentId) {
            DB::table('shipments')->where('id', $shipmentId)->update(['queue_position' => $i + 1]);
        }
    }

    public function jobOptions(Request $request)
    {
        $q = BusinessJob::query()->whereNotIn('status', ['completed', 'cancelled'])->orderByDesc('id');
        if ($request->filled('id')) {
            $q->where('id', (int) $request->query('id'));
        }
        if ($request->filled('search')) {
            Search::apply($q, $request->query('search'), ['job_number', 'job_name']);
        }

        return response()->json($q->limit(30)->get(['id', 'job_number', 'job_name', 'site_address']));
    }

    public function locations()
    {
        return response()->json(ShipmentLocation::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get());
    }

    /**
     * Address lookup for the jobsite / custom drop-off. Proxied through the server (OpenStreetMap Nominatim) so
     * the browser never talks to a third party, results are cached, and the usage policy's User-Agent is honoured.
     */
    public function addressSearch(Request $request)
    {
        $q = trim((string) $request->validate(['q' => 'required|string|min:3|max:200'])['q']);
        $results = Cache::remember('nominatim2:'.md5(mb_strtolower($q)), now()->addDay(), function () use ($q) {
            $res = Http::withUserAgent('ForgeDesk/1.0 (shipping address lookup)')->timeout(8)
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q' => $q, 'format' => 'jsonv2', 'limit' => 6, 'countrycodes' => 'us,ca',
                ]);
            if (! $res->ok()) {
                return null;   // not cached
            }

            return collect($res->json())->map(fn ($r) => [
                'label' => $r['display_name'], 'name' => $r['name'] ?? '', 'lat' => round((float) $r['lat'], 7), 'lng' => round((float) $r['lon'], 7),
            ])->values()->all();
        });
        if ($results === null) {
            Cache::forget('nominatim2:'.md5(mb_strtolower($q)));

            return response()->json(['message' => 'Address search is unavailable right now. Try again in a moment.'], 503);
        }

        return response()->json($results);
    }

    /** "Other" picks are remembered under their business name so they're in the list next time. */
    private function saveVisited(string $p, array $data): ShipmentLocation
    {
        $name = trim((string) ($data["{$p}_new_name"] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(["{$p}_new_name" => 'Enter the business name to save this location under.']);
        }
        $existing = ShipmentLocation::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        if ($existing) {
            if (trim((string) $existing->address) === trim((string) $data["{$p}_address"])) {
                return $existing;
            }
            throw ValidationException::withMessages(["{$p}_new_name" => "A location called \"{$existing->name}\" is already saved with a different address. Pick it from the list or use another name."]);
        }

        return ShipmentLocation::create([
            'name' => $name, 'kind' => 'both', 'requires_address' => false, 'saves_visits' => false,
            'address' => $data["{$p}_address"], 'lat' => $data["{$p}_lat"] ?? null, 'lng' => $data["{$p}_lng"] ?? null,
            'sort_order' => 500,
        ]);
    }

    /**
     * A jobsite address searched for on a shipment's pickup or drop-off (`save_site_from`, drop-off by default) is
     * written back to the job, only if the job has none and the user may edit jobs.
     */
    private function saveJobSite(Request $request, array $data): void
    {
        $jobId = (int) ($data['save_site_to_job_id'] ?? 0);
        $address = $data[($data['save_site_from'] ?? 'dropoff').'_address'] ?? null;
        if (! $jobId || blank($address) || ! in_array($jobId, $data['job_ids'] ?? [], true)
            || ! $request->user()->hasPermission('jobs.edit')) {
            return;
        }
        $job = BusinessJob::find($jobId);
        if ($job && blank($job->site_address)) {
            $job->update(['site_address' => Str::limit($address, 500, '')]);
        }
    }

    /** Validates the pickup / drop-off picks and snapshots each one's address onto the shipment. */
    private function withLocations(array $data, bool $creating): array
    {
        foreach (['pickup' => ['pickup', 'both'], 'dropoff' => ['dropoff', 'both']] as $p => $kinds) {
            if (! array_key_exists("{$p}_location_id", $data)) {
                continue;
            }
            $loc = $data["{$p}_location_id"] ? ShipmentLocation::find($data["{$p}_location_id"]) : null;
            if (! $loc) {
                if ($creating && ! ($data['pickup_by_others'] ?? false)) {
                    throw ValidationException::withMessages(["{$p}_location_id" => 'Choose a '.($p === 'pickup' ? 'pickup' : 'drop-off').' location.']);
                }
                foreach (['address', 'lat', 'lng'] as $f) {
                    $data["{$p}_{$f}"] = null;
                }
                continue;
            }
            if (! in_array($loc->kind, $kinds, true)) {
                throw ValidationException::withMessages(["{$p}_location_id" => "{$loc->name} can't be used as a ".($p === 'pickup' ? 'pickup' : 'drop-off').' location.']);
            }
            if ($loc->requires_address) {
                if (blank($data["{$p}_address"] ?? null)) {
                    throw ValidationException::withMessages(["{$p}_address" => "Search for and pick the {$loc->name} address."]);
                }
                if ($loc->saves_visits) {
                    $saved = $this->saveVisited($p, $data);
                    $data["{$p}_location_id"] = $saved->id;
                }
            } else {
                $data["{$p}_address"] = $loc->address;
                $data["{$p}_lat"] = $loc->lat;
                $data["{$p}_lng"] = $loc->lng;
            }
        }

        return $data;
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request, true, ! empty($request->input('elevation_ids')));
        $picked = $request->validate(['elevation_ids' => 'nullable|array|max:2000', 'elevation_ids.*' => 'integer|distinct']);
        // Checked first: resolving the locations and job site below can write.
        $elevations = $this->unscheduledElevations($picked['elevation_ids'] ?? [], $validated['job_ids'] ?? []);
        $data = $this->withLocations($validated, true);
        $this->saveJobSite($request, $data);
        // Someone who needs approval for dates creates it unscheduled, with the date as a pending request.
        $wantedDate = null;
        if (ShipmentReschedule::needsApproval($request->user()) && ! empty($data['ship_date'])) {
            $wantedDate = Carbon::parse($data['ship_date'])->toDateString();
            $data['ship_date'] = null;
        }

        $shipment = DB::transaction(function () use ($data, $request, $elevations, $wantedDate) {
            $s = Shipment::create([
                'shipment_number' => Shipment::nextNumber(), 'status' => 'draft', 'created_by' => $request->user()->id,
                // A load can carry several work orders; like a split trip, it belongs to the first of them.
                'work_order_id' => $elevations->min('work_order_id'),
            ] + collect($data)->except('loads', 'job_ids', 'pickup_new_name', 'dropoff_new_name', 'save_site_to_job_id', 'save_site_from')->all());
            $s->jobs()->sync($data['job_ids'] ?? []);
            $s->loads()->createMany($data['loads'] ?? []);
            if ($elevations->isNotEmpty()) {
                $s->elevations()->attach($elevations->pluck('id')->all());
                foreach ($elevations as $e) {
                    app(\App\Services\Shipping\WorkOrderShipmentService::class)->ensureDefaultCategory($s, $e);
                }
            }
            if ($wantedDate) {
                app(ShipmentReschedule::class)->request($s, $wantedDate, $request->user());
            }

            return $s;
        });

        return response()->json($this->detail($shipment) + ['date_requested' => $wantedDate], 201);
    }

    /**
     * The elevations a new shipment was created from. Each must still be waiting for a shipment (the list the
     * user picked from may be stale) and its work order's job must be one of the shipment's jobs.
     */
    private function unscheduledElevations(array $ids, array $jobIds): Collection
    {
        if (! $ids) {
            return collect();
        }
        $elevations = FdWoElevation::with(['elevationType', 'workOrder'])->whereIn('id', $ids)->get();
        $fail = fn (string $message) => throw ValidationException::withMessages(['elevation_ids' => $message]);
        if ($elevations->count() !== count($ids)) {
            $fail('Some of those elevations no longer exist. Reload and pick again.');
        }
        $states = app(\App\Services\Shipping\WorkOrderShipmentService::class)->states($ids);
        foreach ($elevations as $e) {
            $name = $e->elevation_tag ?: '#'.$e->id;
            if (! in_array($states[$e->id]['state'], ['unscheduled', 'partial'], true)) {
                $fail("{$name} is already on a shipment or delivered. Reload and pick again.");
            }
            if ($e->workOrder?->business_job_id && ! in_array($e->workOrder->business_job_id, array_map('intval', $jobIds), true)) {
                $fail("Keep {$name}'s job on the shipment, or leave that elevation off.");
            }
        }

        return $elevations;
    }

    public function show(int $id)
    {
        return response()->json($this->detail(Shipment::findOrFail($id)));
    }

    public function update(Request $request, int $id)
    {
        $shipment = Shipment::findOrFail($id);
        $data = $this->withLocations($this->validated($request, false, $this->hasElevations($shipment)), false);
        // A date change by someone who needs approval is filed as a reschedule request, not saved.
        $wantedDate = false;
        if (array_key_exists('ship_date', $data) && ShipmentReschedule::needsApproval($request->user())) {
            $new = $data['ship_date'] ? Carbon::parse($data['ship_date'])->toDateString() : null;
            unset($data['ship_date']);
            if ($new !== $shipment->ship_date?->toDateString()) {
                abort_if($new === null, 422, 'Only a manager or admin can clear a ship date.');
                abort_unless(in_array($shipment->status, ['draft', 'pre_check_done'], true), 422, 'A shipment that has shipped cannot be rescheduled.');
                $wantedDate = $new;
            }
        }
        $this->saveJobSite($request, $data);

        DB::transaction(function () use ($shipment, $data, $wantedDate, $request) {
            if ($wantedDate) {
                $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->first();
                app(ShipmentReschedule::class)->request($locked, $wantedDate, $request->user());
            }
            $before = $shipment->loads()->pluck('shipment_type_id')->sort()->values()->all();
            $shipment->update(collect($data)->except('loads', 'job_ids', 'pickup_new_name', 'dropoff_new_name', 'save_site_to_job_id', 'save_site_from')->all());
            if (array_key_exists('job_ids', $data)) {
                $shipment->jobs()->sync($data['job_ids'] ?? []);
            }
            if (isset($data['loads'])) {
                $keep = collect($data['loads'])->pluck('shipment_type_id')->all();
                $shipment->loads()->whereNotIn('shipment_type_id', $keep)->delete();
                foreach ($data['loads'] as $l) {
                    $shipment->loads()->updateOrCreate(['shipment_type_id' => $l['shipment_type_id']], $l);
                }
                // The pre-check was done against a different checklist: it has to be redone.
                if ($shipment->status === 'pre_check_done' && $keep !== [] && collect($keep)->sort()->values()->all() !== $before) {
                    $shipment->update(['status' => 'draft']);
                }
            }
        });

        return response()->json($this->detail($shipment->fresh()) + ['date_requested' => $wantedDate ?: null]);
    }

    public function destroy(int $id)
    {
        $shipment = Shipment::findOrFail($id);
        if (in_array($shipment->status, ['shipped', 'awaiting_verification', 'delivered', 'delivered_issues', 'picked_up'], true)) {
            return response()->json(['message' => 'A shipped shipment cannot be deleted. Cancel it instead.'], 422);
        }
        $shipment->delete();

        return response()->json(['message' => 'Shipment deleted']);
    }

    public function cancel(Request $request, int $id)
    {
        $data = $request->validate(['reason' => 'required|string|min:3|max:1000']);
        $shipment = Shipment::findOrFail($id);
        if (in_array($shipment->status, ['awaiting_verification', 'delivered', 'delivered_issues', 'picked_up', 'cancelled'], true)) {
            return response()->json(['message' => 'This shipment can no longer be cancelled.'], 422);
        }
        $shipment->update([
            'status' => 'cancelled', 'cancel_reason' => trim($data['reason']),
            'cancelled_at' => now(), 'cancelled_by' => $request->user()->id,
        ]);

        return response()->json(['message' => 'Shipment cancelled']);
    }

    /**
     * Collected by the customer or another carrier: closes the shipment as `picked_up`. No inspection is needed
     * (photos are optional, see uploadDocuments). Its elevations count as delivered, a partial one carries over.
     */
    public function markPickedUp(Request $request, int $id)
    {
        $shipment = Shipment::findOrFail($id);
        if (! in_array($shipment->status, ['draft', 'pre_check_done'], true)) {
            return response()->json(['message' => 'Only a shipment that has not shipped can be marked picked up.'], 422);
        }
        if ($held = app(\App\Services\Quality\ShipmentInspectionGate::class)->refusal($shipment, (bool) $request->user()?->isAdmin())) {
            return response()->json($held, 422);
        }
        $data = $request->validate([
            'picked_up_by' => 'required|string|min:2|max:255', 'picked_up_at' => 'nullable|date', 'note' => 'nullable|string|max:2000',
        ]);
        $at = isset($data['picked_up_at']) ? Carbon::parse($data['picked_up_at']) : now();

        $shipment->update([
            'status' => 'picked_up', 'pickup_by_others' => true, 'picked_up_by' => trim($data['picked_up_by']), 'picked_up_at' => $at,
            'shipped_at' => $at, 'ship_date' => $at->toDateString(),
            'notes' => filled($data['note'] ?? null) ? trim(($shipment->notes ? $shipment->notes."\n" : '').'Picked up: '.trim($data['note'])) : $shipment->notes,
        ]);
        app(\App\Services\Shipping\WorkOrderShipmentService::class)->carryOverPartials($shipment->fresh(), $request->user()->id);

        return response()->json($this->detail($shipment->fresh()));
    }

    /** Undo a pickup that was marked by mistake: back to a draft that is still flagged picked up by others. */
    public function reopenPickup(int $id)
    {
        $shipment = Shipment::findOrFail($id);
        if ($shipment->status !== 'picked_up') {
            return response()->json(['message' => 'This shipment is not marked picked up.'], 422);
        }
        $shipment->update(['status' => 'draft', 'picked_up_at' => null, 'shipped_at' => null]);

        return response()->json($this->detail($shipment->fresh()));
    }

    /** Elevations the office says are finished even though the work order has steps open (shipping / verifying). */
    private const COMPLETE_RULES = ['complete_elevation_ids' => 'nullable|array|max:2000', 'complete_elevation_ids.*' => 'integer|distinct'];

    private function cannotCompleteElevations(Request $request, array $data): ?\Illuminate\Http\JsonResponse
    {
        return ! empty($data['complete_elevation_ids']) && ! $request->user()->hasPermission('fabrication.work-orders.edit')
            ? response()->json(['message' => 'You do not have permission to mark elevations complete on the work order.'], 403)
            : null;
    }

    /** Completing a picked line from the shipment asks for its QC first, as every other way of completing it does. */
    private function qcBeforeCompleting(Shipment $shipment, array $data, Request $request): ?\Illuminate\Http\JsonResponse
    {
        if (empty($data['complete_elevation_ids'])) {
            return null;
        }
        $lines = $shipment->elevations()->whereIn('fd_wo_elevations.id', $data['complete_elevation_ids'])->get();

        return app(\App\Services\Quality\QcCompletionGuard::class)
            ->check($request, $lines->map(fn ($e) => [$e, null])->all(), (bool) $request->user()?->isAdmin());
    }

    private function completeElevations(Shipment $shipment, array $data, Request $request): void
    {
        if (! empty($data['complete_elevation_ids'])) {
            $on = ($shipment->shipped_at ?? now())->copy()->setTimezone(\App\Services\CutFlow\CutStationStats::SHOP_TIMEZONE)->toDateString();
            app(\App\Services\Shipping\WorkOrderShipmentService::class)
                ->completeFromShipment($shipment, $data['complete_elevation_ids'], $on, $request->user()->name);
        }
    }

    /** Mark the truck as gone: this is what publishes it to the field app for the post-delivery check. */
    public function ship(Request $request, int $id)
    {
        $data = $request->validate(self::COMPLETE_RULES);
        $shipment = Shipment::findOrFail($id);
        if ($shipment->pickup_by_others) {
            return response()->json(['message' => 'This shipment is picked up by others. Mark it picked up instead of shipping it.'], 422);
        }
        if ($shipment->status !== 'pre_check_done') {
            return response()->json(['message' => 'Complete a passing pre-shipment inspection before shipping.'], 422);
        }
        if ($refused = $this->cannotCompleteElevations($request, $data)) {
            return $refused;
        }
        if ($held = app(\App\Services\Quality\ShipmentInspectionGate::class)->refusal($shipment, (bool) $request->user()?->isAdmin())) {
            return response()->json($held, 422);
        }
        if ($ask = $this->qcBeforeCompleting($shipment, $data, $request)) {
            return $ask;
        }
        DB::transaction(function () use ($shipment, $data, $request) {
            // Before the status changes: what is still incomplete then is tagged partial.
            $this->completeElevations($shipment, $data, $request);
            $shipment->update(['status' => 'shipped', 'shipped_at' => now(), 'ship_date' => $shipment->ship_date ?? now()->toDateString()]);
        });

        return response()->json($this->detail($shipment->fresh()));
    }

    /**
     * Multipart so phone photos can ride along: `answers` is JSON {itemId: {value, comment, photos:[n]}}
     * and `photos[]` are the image files those indexes refer to.
     */
    public function preInspection(Request $request, int $id)
    {
        return $this->recordInspection($request, $id, 'pre');
    }

    /**
     * Office-entered post-delivery inspection (the field app is the usual route, via FieldSync): same
     * checklist, photos and outcome handling, so a delivery marked undamaged/damaged here behaves identically.
     */
    public function postInspection(Request $request, int $id)
    {
        return $this->recordInspection($request, $id, 'post');
    }

    private function recordInspection(Request $request, int $id, string $phase)
    {
        $shipment = Shipment::findOrFail($id);
        if ($shipment->pickup_by_others) {
            return response()->json(['message' => 'Shipments picked up by others do not need an inspection.'], 422);
        }
        if ($phase === 'pre' && ! in_array($shipment->status, ['draft', 'pre_check_done'], true)) {
            return response()->json(['message' => 'This shipment has already shipped.'], 422);
        }
        if ($phase === 'post' && $shipment->status !== 'shipped') {
            return response()->json(['message' => $shipment->inspections()->where('phase', 'post')->exists()
                ? 'A delivery inspection was already recorded for this shipment.'
                : 'Only a shipment that has shipped can be inspected on delivery.'], 422);
        }
        $request->validate([
            'answers' => 'required|string', 'notes' => 'nullable|string|max:5000',
            'photos' => 'nullable|array|max:'.ShipmentInspectionService::MAX_PHOTOS,
            'photos.*' => 'file|max:15360|mimes:jpg,jpeg,png,webp',
            // Delivery only: the receiver's signature drawn on the page, and their printed name.
            'signature' => 'nullable|file|max:2048|mimes:png',
            'signed_by' => 'nullable|required_with:signature|string|max:120',
        ]);
        $answers = json_decode($request->input('answers'), true);
        if (! is_array($answers)) {
            return response()->json(['message' => 'Answers are not valid JSON.'], 422);
        }
        $photos = collect($request->file('photos', []))->map(fn ($f) => [
            'bytes' => (string) file_get_contents($f->getRealPath()), 'name' => $f->getClientOriginalName(),
        ])->all();

        $inspection = $this->inspections->record($shipment, $phase, $answers, $photos, [
            'user_id' => $request->user()->id, 'notes' => $request->input('notes'), 'source' => 'office',
        ]);
        if ($phase === 'post' && $request->hasFile('signature')) {
            $this->inspections->attachSignature($inspection, (string) file_get_contents($request->file('signature')->getRealPath()), (string) $request->input('signed_by'));
        }

        return response()->json($this->detail($shipment->fresh()) + ['inspection_id' => $inspection->id], 201);
    }

    /** Office sign-off on a received delivery: closes the shipment as delivered (or delivered with issues). */
    public function verify(Request $request, int $id)
    {
        $shipment = Shipment::findOrFail($id);
        if ($shipment->status !== 'awaiting_verification') {
            return response()->json(['message' => 'Only a received delivery that is awaiting verification can be verified.'], 422);
        }
        $data = $request->validate([
            'notes' => 'nullable|string|max:2000',
            // Not complete on the work order and not tagged yet: the ones the office ticked as not fully delivered.
            'partial_elevation_ids' => 'nullable|array|max:2000', 'partial_elevation_ids.*' => 'integer|distinct',
            // Tagged partial automatically when it shipped, but the office says all of it was delivered.
            'delivered_elevation_ids' => 'nullable|array|max:2000', 'delivered_elevation_ids.*' => 'integer|distinct',
        ] + self::COMPLETE_RULES);
        if ($refused = $this->cannotCompleteElevations($request, $data)) {
            return $refused;
        }
        if ($ask = $this->qcBeforeCompleting($shipment, $data, $request)) {
            return $ask;
        }
        $svc = app(\App\Services\Shipping\WorkOrderShipmentService::class);
        DB::transaction(function () use ($shipment, $data, $request, $svc) {
            if (! empty($data['partial_elevation_ids'])) {
                $svc->tagIncomplete($shipment, 'Not complete on the work order when the delivery was verified.', $data['partial_elevation_ids']);
            }
            if (! empty($data['delivered_elevation_ids'])) {
                $svc->confirmFullyDelivered($shipment, $data['delivered_elevation_ids']);
            }
            $this->completeElevations($shipment, $data, $request);
            $this->inspections->verify($shipment, $request->user()->id, $data['notes'] ?? null);
            $svc->carryOverPartials($shipment->fresh(), $request->user()->id);
        });

        return response()->json($this->detail($shipment->fresh()));
    }

    /** Signed shipping tickets: PDF or image, several at once. Images are re-encoded; PDFs must really be PDFs. */
    public function uploadDocuments(Request $request, int $id)
    {
        $shipment = Shipment::findOrFail($id);
        if ($shipment->status === 'cancelled' || (! $shipment->pickup_by_others && in_array($shipment->status, ['draft', 'pre_check_done'], true))) {
            return response()->json(['message' => 'Tickets can be attached once the shipment has shipped.'], 422);
        }
        $request->validate([
            'files' => 'required|array|min:1|max:10',
            'files.*' => 'file|max:15360|mimes:pdf,jpg,jpeg,png,webp',
        ]);
        if ($shipment->documents()->count() + count($request->file('files')) > 30) {
            return response()->json(['message' => 'At most 30 documents per shipment.'], 422);
        }

        // Check everything before storing anything, so a bad file does not leave a half-saved batch.
        $prepared = [];
        foreach ($request->file('files') as $f) {
            $bytes = (string) file_get_contents($f->getRealPath());
            if (str_starts_with($bytes, '%PDF-')) {
                $mime = 'application/pdf';
                $ext = 'pdf';
            } elseif ($img = ImageSanitizer::sniff($bytes)) {
                $mime = $img;
                $ext = ImageSanitizer::MIMES[$img];
                $bytes = ImageSanitizer::reencode($bytes, $img);
            } else {
                throw ValidationException::withMessages(['files' => '"'.$f->getClientOriginalName().'" is not a real PDF or image.']);
            }
            $prepared[] = [$bytes, $mime, $ext, Str::limit(basename($f->getClientOriginalName()), 120, '') ?: "ticket.$ext"];
        }
        foreach ($prepared as [$bytes, $mime, $ext, $name]) {
            $path = "shipments/{$shipment->id}/tickets/".Str::uuid().".$ext";
            Storage::disk('local')->put($path, $bytes);
            $shipment->documents()->create([
                'kind' => $shipment->pickup_by_others ? 'pickup_photo' : 'signed_ticket', 'original_name' => $name, 'file_path' => $path, 'file_mime' => $mime,
                'file_size' => strlen($bytes), 'uploaded_by' => $request->user()->id,
            ]);
        }

        return response()->json($this->detail($shipment->fresh()), 201);
    }

    public function document(int $shipmentId, int $docId)
    {
        $doc = ShipmentDocument::where('shipment_id', $shipmentId)->findOrFail($docId);
        if (! Storage::disk('local')->exists($doc->file_path)) {
            return response()->json(['message' => 'File not found'], 404);
        }

        return Storage::disk('local')->response($doc->file_path, $doc->original_name, [
            'Content-Type' => $doc->file_mime, 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function deleteDocument(int $shipmentId, int $docId)
    {
        $shipment = Shipment::findOrFail($shipmentId);
        if (in_array($shipment->status, ['delivered', 'delivered_issues'], true)) {
            return response()->json(['message' => 'This delivery has been verified; its documents can no longer be removed.'], 422);
        }
        $doc = $shipment->documents()->findOrFail($docId);
        Storage::disk('local')->delete($doc->file_path);
        $doc->delete();

        return response()->json($this->detail($shipment->fresh()));
    }

    /** Per-shipment PDF: jobs, loads, every inspection with thumbnails linked to the full-size photos. */
    public function report(int $id)
    {
        $shipment = Shipment::with(['jobs:id,job_number,job_name,site_address', 'loads.type:id,name', 'creator:id,name', 'canceller:id,name', 'pickupLocation:id,name', 'dropoffLocation:id,name',
            'inspections.items.photos', 'inspections.photos', 'inspections.performer:id,name', 'verifier:id,name', 'elevations'])->findOrFail($id);

        $thumbs = [];   // photo id => [data URI, signed full-size URL]
        foreach ($shipment->inspections as $n) {
            foreach ($n->photos as $p) {
                $bytes = Storage::disk('local')->exists($p->file_path) ? Storage::disk('local')->get($p->file_path) : null;
                $thumb = $bytes ? ImageSanitizer::thumbnail($bytes) : null;
                $thumbs[$p->id] = [
                    $thumb ? 'data:image/jpeg;base64,'.base64_encode($thumb) : null,
                    URL::temporarySignedRoute('shipments.photo.signed', now()->addDays(90), ['shipmentId' => $shipment->id, 'photoId' => $p->id]),
                ];
            }
        }

        $pdf = Pdf::loadView('pdfs.shipment-report', [
            'shipment' => $shipment, 'inspections' => $shipment->inspections->sortBy('performed_at')->values(), 'thumbs' => $thumbs,
        ])->setPaper('letter');

        return $pdf->stream($shipment->shipment_number.'-report.pdf');
    }

    public function photo(int $shipmentId, int $photoId)
    {
        $photo = ShipmentInspectionPhoto::whereHas('inspection', fn ($q) => $q->where('shipment_id', $shipmentId))->findOrFail($photoId);
        if (! Storage::disk('local')->exists($photo->file_path)) {
            return response()->json(['message' => 'File not found'], 404);
        }

        return Storage::disk('local')->response($photo->file_path, $photo->original_name);
    }

    /** The receiver's signature from a field-app Post-Trip. */
    public function signature(int $shipmentId, int $inspectionId)
    {
        $inspection = ShipmentInspection::where('shipment_id', $shipmentId)->findOrFail($inspectionId);
        if (! $inspection->signature_path || ! Storage::disk('local')->exists($inspection->signature_path)) {
            return response()->json(['message' => 'File not found'], 404);
        }

        return Storage::disk('local')->response($inspection->signature_path, 'signature.'.pathinfo($inspection->signature_path, PATHINFO_EXTENSION));
    }

    /** Elevations on the shipment, or tagged to its work order: they say what is on it, so no load type is needed. */
    private function hasElevations(Shipment $shipment): bool
    {
        return $shipment->elevations()->exists()
            || ($shipment->work_order_id && FdWoElevation::where('work_order_id', $shipment->work_order_id)->exists());
    }

    /**
     * Load types are needed unless the shipment is picked up by others or carries elevations ($elevations). Piece
     * counts behind a load type are never required.
     */
    private function validated(Request $request, bool $creating, bool $elevations = false): array
    {
        $req = $creating ? 'required' : 'sometimes';
        // Picked up by others: no checklist categories and no pickup/drop-off legs are needed.
        $others = $request->boolean('pickup_by_others');
        $loadsOptional = $others || $elevations;

        return $request->validate([
            'pickup_by_others' => 'sometimes|boolean', 'picked_up_by' => 'nullable|string|max:255',
            'job_ids' => 'nullable|array|max:50',
            'job_ids.*' => ['integer', 'distinct', Rule::exists('business_jobs', 'id')],
            'pickup_location_id' => ($creating && ! $others ? 'required' : 'sometimes').'|nullable|integer|exists:shipment_locations,id',
            'dropoff_location_id' => ($creating && ! $others ? 'required' : 'sometimes').'|nullable|integer|exists:shipment_locations,id',
            'pickup_new_name' => 'nullable|string|max:120', 'dropoff_new_name' => 'nullable|string|max:120',
            'save_site_to_job_id' => 'nullable|integer', 'save_site_from' => 'nullable|in:pickup,dropoff',
            'pickup_address' => 'nullable|string|max:500', 'dropoff_address' => 'nullable|string|max:500',
            'pickup_lat' => 'nullable|numeric|between:-90,90', 'pickup_lng' => 'nullable|numeric|between:-180,180',
            'dropoff_lat' => 'nullable|numeric|between:-90,90', 'dropoff_lng' => 'nullable|numeric|between:-180,180',
            'custom_jobs' => 'nullable|array|max:20', 'custom_jobs.*' => 'string|max:120',
            'ship_date' => 'nullable|date', 'destination' => 'nullable|string|max:255',
            'carrier' => 'nullable|string|max:255', 'notes' => 'nullable|string|max:5000',
            'loads' => ($loadsOptional ? 'nullable' : $req).'|array|'.($loadsOptional ? '' : 'min:1|').'max:20',
            'loads.*.shipment_type_id' => ['required', 'distinct', Rule::exists('shipment_types', 'id')->where('is_active', true)],
            'loads.*.description' => 'nullable|string|max:255', 'loads.*.piece_count' => 'nullable|integer|min:0|max:100000',
        ]);
    }

    private function detail(Shipment $shipment): array
    {
        $shipment->load(['jobs:id,job_number,job_name,site_address', 'loads.type:id,name', 'creator:id,name', 'canceller:id,name', 'pickupLocation:id,name', 'dropoffLocation:id,name',
            'inspections.items.photos', 'inspections.photos', 'inspections.performer:id,name', 'documents.uploader:id,name', 'verifier:id,name']);

        $svc = app(\App\Services\Shipping\WorkOrderShipmentService::class);
        $elevs = $shipment->elevations()->with(['elevationType:id,name', 'workOrder:id,release_code,release_number', 'stages'])->get();
        $states = $svc->states($elevs->pluck('id'));

        $gate = app(\App\Services\Quality\ShipmentInspectionGate::class);
        // Which lines were picked is shown to admins only until a line is complete.
        $admin = (bool) request()->user()?->isAdmin();
        $qcBlockers = in_array($shipment->status, ['draft', 'pre_check_done'], true) ? $gate->blockers($shipment, $admin) : collect();
        $qcTags = $gate->pendingTags($elevs->pluck('id'), $admin);

        return $shipment->toArray() + [
            'qc_hold' => $qcBlockers->isNotEmpty(),
            'qc_hold_reason' => $qcBlockers->isNotEmpty() ? $gate->holdReason($shipment, $admin) : null,
            'qc_blockers' => $qcBlockers->values()->all(),
            'trip' => $svc->tripLabels(collect([$shipment]))[$shipment->id] ?? null,
            // Same as the queue: the work order the shipment was made for, plus any others with elevations on the load.
            'work_orders' => collect([$shipment->workOrder])->concat($elevs->pluck('workOrder'))
                ->filter()->unique('id')->pluck('release_token')->unique()->values(),
            'elevations' => $elevs->map(fn ($e) => ['id' => $e->id, 'tag' => $e->elevation_tag, 'type' => $e->elevationType?->name, 'quantity' => $e->quantity,
                'qc_pending' => $qcTags[$e->id] ?? null,
                'ship_quantity' => $e->pivot->quantity, 'partial' => (bool) $e->pivot->partial, 'partial_note' => $e->pivot->partial_note,
                'complete' => $e->date_completed !== null || $e->previously_delivered_marked_at !== null,
                'completed_on' => $e->date_completed?->toDateString(),
                // Nobody said it was partial: it was tagged because the work order was behind when it shipped.
                'auto_partial' => (bool) $e->pivot->partial && $e->pivot->partial_note === \App\Services\Shipping\WorkOrderShipmentService::INCOMPLETE_NOTE,
                'open_steps' => $e->date_completed ? [] : $e->stages->reject(fn ($st) => $st->isTerminal())->map(fn ($st) => ['name' => $st->name, 'status' => $st->status])->values()->all(),
                // Where the rest of it goes: the other open shipments it is on.
                'continues_on' => collect($states[$e->id]['shipments'])->filter(fn ($x) => $x['id'] !== $shipment->id && in_array($x['status'], \App\Services\Shipping\WorkOrderShipmentService::OPEN, true))
                    ->map(fn ($x) => ['id' => $x['id'], 'number' => $x['number']])->values()->all(),
                // Earlier trips' "what's still outstanding" notes (excluding this shipment's own).
                'outstanding' => collect($states[$e->id]['outstanding'])->reject(fn ($o) => $o['number'] === $shipment->shipment_number)->values()->all()])->values(),
            'pre_checklist' => $this->inspections->checklist($shipment, 'pre'),
            'post_checklist' => $this->inspections->checklist($shipment, 'post'),
        ];
    }
}
