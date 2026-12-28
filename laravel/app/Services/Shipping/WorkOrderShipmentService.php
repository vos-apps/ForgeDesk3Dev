<?php

namespace App\Services\Shipping;

use App\Models\BusinessJob;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Models\Shipment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ties shipments to work orders: the auto-created draft, attaching elevations, splitting a work order
 * across trips, and deriving each elevation's delivery state from the shipments it sits on.
 */
class WorkOrderShipmentService
{
    /** Shipments in these statuses still need the elevation to be delivered. */
    public const OPEN = ['draft', 'pre_check_done', 'shipped'];

    /** Shipments in these statuses have put the material on site. */
    public const RECEIVED = ['awaiting_verification', 'delivered', 'delivered_issues', 'picked_up'];

    /** Editable membership: elevations can still be added/removed/moved. */
    public const EDITABLE = ['draft', 'pre_check_done'];

    /** Job numbers starting with these are not given an automatic draft (shipments can still be added by hand). */
    public const EXEMPT_JOB_PREFIXES = ['3'];

    public static function jobIsExempt(?BusinessJob $job): bool
    {
        $n = trim((string) $job?->job_number);

        return $n !== '' && collect(self::EXEMPT_JOB_PREFIXES)->contains(fn ($p) => str_starts_with($n, $p));
    }

    public function createDraftFor(FdWorkOrder $wo): ?Shipment
    {
        $job = $wo->businessJob;
        if (! $job || self::jobIsExempt($job) || $wo->shipments()->exists()) {
            return null;
        }

        return DB::transaction(function () use ($wo, $job) {
            $s = Shipment::create([
                'shipment_number' => Shipment::nextNumber(), 'status' => 'draft', 'work_order_id' => $wo->id,
                'ship_date' => $wo->due_date?->toDateString(), 'destination' => $job->site_address ?: null,
                'created_by' => auth()->id(),
            ] + self::defaultLegs($job));
            $s->jobs()->sync([$job->id]);

            return $s;
        });
    }

    /**
     * The legs an automatic work-order shipment starts with: from the shop (Vos - GR) to the jobsite at the job's site
     * address. Empty for a leg whose place is missing or switched off in the Address Book.
     */
    public static function defaultLegs(?BusinessJob $job): array
    {
        $legs = [];
        if ($from = \App\Models\ShipmentLocation::defaultPickup()) {
            $legs += ['pickup_location_id' => $from->id, 'pickup_address' => $from->address];
        }
        if ($to = \App\Models\ShipmentLocation::jobsite()) {
            $legs += ['dropoff_location_id' => $to->id, 'dropoff_address' => trim((string) $job?->site_address) ?: null];
        }

        return $legs;
    }

    /** A new elevation joins the work order's earliest still-draft shipment (and its type's default category). */
    public function attachElevation(FdWoElevation $elevation): void
    {
        $draft = Shipment::where('work_order_id', $elevation->work_order_id)->where('status', 'draft')->orderBy('id')->first();
        if (! $draft) {
            return;
        }
        $draft->elevations()->syncWithoutDetaching([$elevation->id]);
        $this->ensureDefaultCategory($draft, $elevation);
    }

    /** @return bool true when a category was added */
    public function ensureDefaultCategory(Shipment $shipment, FdWoElevation $elevation): bool
    {
        $typeId = $elevation->elevationType?->default_shipment_type_id;
        if ($typeId && \App\Models\ShipmentType::whereKey($typeId)->where('is_active', true)->exists()) {
            return $shipment->loads()->firstOrCreate(['shipment_type_id' => $typeId])->wasRecentlyCreated;
        }

        return false;
    }

    /**
     * Sibling draft for the same work order/jobs/destination/categories; `$elevationIds` move onto it.
     *
     * @param  int[]  $elevationIds
     */
    public function split(Shipment $source, array $elevationIds, ?int $userId): Shipment
    {
        return DB::transaction(function () use ($source, $elevationIds, $userId) {
            $new = Shipment::create([
                'shipment_number' => Shipment::nextNumber(), 'status' => 'draft', 'work_order_id' => $source->work_order_id,
                'destination' => $source->destination, 'custom_jobs' => $source->custom_jobs, 'carrier' => $source->carrier, 'created_by' => $userId,
                'pickup_location_id' => $source->pickup_location_id, 'pickup_address' => $source->pickup_address, 'pickup_lat' => $source->pickup_lat, 'pickup_lng' => $source->pickup_lng,
                'dropoff_location_id' => $source->dropoff_location_id, 'dropoff_address' => $source->dropoff_address, 'dropoff_lat' => $source->dropoff_lat, 'dropoff_lng' => $source->dropoff_lng,
            ]);
            $new->jobs()->sync($source->jobs()->pluck('business_jobs.id')->all());
            foreach ($source->loads as $l) {
                $new->loads()->create(['shipment_type_id' => $l->shipment_type_id]);
            }
            if ($elevationIds) {
                $this->move($source, $new, $elevationIds);
            }

            return $new;
        });
    }

    /**
     * The crew found the load won't fit on one truck: a new draft trip with the same details on the same day, placed
     * right after this one, so each load gets its own Pre-Trip and Post-Trip. Nobody knows yet what goes on which
     * truck, so every elevation is tagged partial here and also put on the new trip; when this one is delivered
     * the rest is already scheduled, and the office can take off the new trip whatever went on this one.
     */
    public function addPartialTrip(Shipment $source, ?int $userId, ?string $note = null): Shipment
    {
        return DB::transaction(function () use ($source, $userId, $note) {
            $date = $source->ship_date?->toDateString() ?? now()->toDateString();
            $new = $this->split($source, [], $userId);
            // One group for every trip split off this load, numbered from the first.
            $group = $source->trip_group_id ?: $source->id;
            if (! $source->trip_group_id) {
                Shipment::whereKey($source->id)->update(['trip_group_id' => $group]);
            }
            $new->update(['ship_date' => $date, 'notes' => $source->notes, 'pickup_by_others' => $source->pickup_by_others, 'trip_group_id' => $group]);
            foreach ($source->loads as $l) {
                $new->loads()->where('shipment_type_id', $l->shipment_type_id)->update(['description' => $l->description]);
            }

            $partialNote = trim(($note ? trim($note).' — ' : '').'Load split on the field app; the rest is on '.$new->shipment_number.'.');
            foreach (DB::table('shipment_elevations')->where('shipment_id', $source->id)->get() as $r) {
                DB::table('shipment_elevations')->insert(['shipment_id' => $new->id, 'elevation_id' => $r->elevation_id, 'quantity' => null,
                    'partial' => false, 'partial_note' => null, 'created_at' => now(), 'updated_at' => now()]);
                if (! $r->partial) {
                    DB::table('shipment_elevations')->where('id', $r->id)->update(['partial' => true, 'partial_note' => Str::limit($partialNote, 1000, ''), 'updated_at' => now()]);
                }
            }

            // Right after the trip it came from in that day's order.
            $ids = Shipment::whereDate('ship_date', $date)->where('status', '!=', 'cancelled')->where('id', '!=', $new->id)
                ->queueOrder()->lockForUpdate()->pluck('id')->all();
            $at = array_search($source->id, $ids, true);
            array_splice($ids, $at === false ? count($ids) : $at + 1, 0, [$new->id]);
            foreach ($ids as $i => $id) {
                DB::table('shipments')->where('id', $id)->update(['queue_position' => $i + 1]);
            }

            return $new->fresh();
        });
    }

    /** Partial note for an elevation that left before the work order had it complete. */
    public const INCOMPLETE_NOTE = 'Not complete on the work order when it shipped.';

    /**
     * Elevations on this shipment that the work order doesn't have complete (and that weren't delivered some other
     * way) only partly went on the truck: tag them partial so the rest is carried over. Already-partial rows keep
     * their own note. `$only` limits it to those elevations. Returns how many were tagged.
     *
     * @param  int[]|null  $only
     */
    public function tagIncomplete(Shipment $shipment, string $note = self::INCOMPLETE_NOTE, ?array $only = null): int
    {
        $ids = DB::table('shipment_elevations as se')->join('fd_wo_elevations as e', 'e.id', '=', 'se.elevation_id')
            ->where('se.shipment_id', $shipment->id)->where('se.partial', false)
            ->whereNull('e.date_completed')->whereNull('e.previously_delivered_marked_at')
            ->when($only !== null, fn ($q) => $q->whereIn('se.elevation_id', $only))
            ->pluck('se.id');

        return $ids->isEmpty() ? 0 : DB::table('shipment_elevations')->whereIn('id', $ids)
            ->update(['partial' => true, 'partial_note' => $note, 'updated_at' => now()]);
    }

    /**
     * The automatic partial tag (see tagIncomplete) only says the work order was behind. When the elevation turns
     * out to have been complete before its truck left, take the tag off again and drop the follow-up delivery.
     * A completion on the day it shipped or later proves nothing, so those stay for the office to settle when
     * verifying. Verified deliveries are left as they were signed off.
     */
    public function clearIncompleteTags(FdWoElevation $elevation): void
    {
        $tz = \App\Services\CutFlow\CutStationStats::SHOP_TIMEZONE;
        $done = $elevation->date_completed->toDateString();
        Shipment::whereIn('status', ['shipped', 'awaiting_verification', 'picked_up'])->whereNotNull('shipped_at')
            ->whereHas('elevations', fn ($q) => $q->where('fd_wo_elevations.id', $elevation->id)
                ->where('shipment_elevations.partial', true)->where('shipment_elevations.partial_note', self::INCOMPLETE_NOTE))
            ->get()
            ->filter(fn (Shipment $s) => $done < $s->shipped_at->copy()->setTimezone($tz)->toDateString())
            ->each(fn (Shipment $s) => $this->confirmFullyDelivered($s, [$elevation->id]));
    }

    /**
     * Elevations that were tagged partial automatically did go out whole: untag them and take them off the draft
     * trip they were carried over to. A follow-up that was only made for them, and nobody has touched, goes too.
     *
     * @param  int[]  $elevationIds
     */
    public function confirmFullyDelivered(Shipment $shipment, array $elevationIds): void
    {
        DB::transaction(function () use ($shipment, $elevationIds) {
            $ids = DB::table('shipment_elevations')->where('shipment_id', $shipment->id)->whereIn('elevation_id', $elevationIds)
                ->where('partial', true)->where('partial_note', self::INCOMPLETE_NOTE)->pluck('elevation_id');
            if ($ids->isEmpty()) {
                return;
            }
            DB::table('shipment_elevations')->where('shipment_id', $shipment->id)->whereIn('elevation_id', $ids)
                ->update(['partial' => false, 'partial_note' => null, 'updated_at' => now()]);

            $followUps = Shipment::where('status', 'draft')->where('id', '!=', $shipment->id)
                ->whereHas('elevations', fn ($q) => $q->whereIn('fd_wo_elevations.id', $ids))->get();
            foreach ($followUps as $draft) {
                $draft->elevations()->detach($ids->all());
                $untouched = $draft->id > $shipment->id && ! $draft->ship_date && blank($draft->notes) && ! $draft->trip_group_id
                    && ! $draft->inspections()->exists() && ! $draft->documents()->exists();
                if ($untouched && ! $draft->elevations()->exists()) {
                    $draft->delete();
                }
            }
        });
    }

    /**
     * Completes elevations on the work order from their shipment. Steps still open keep their status (the line is
     * done, the paperwork wasn't) and get a note of where it came from.
     *
     * @param  int[]  $elevationIds  ones not on the shipment, or complete already, are ignored
     */
    public function completeFromShipment(Shipment $shipment, array $elevationIds, string $date, string $by): void
    {
        $open = $shipment->elevations()->with('stages')->whereIn('fd_wo_elevations.id', $elevationIds)->whereNull('fd_wo_elevations.date_completed')->get();
        foreach ($open as $row) {
            FdWoElevation::findOrFail($row->id)->update(['date_completed' => $date]);
            foreach ($row->stages->reject(fn ($s) => $s->isTerminal()) as $stage) {
                \App\Models\FdStageLog::create(['stage_id' => $stage->id, 'user_id' => null,
                    'message' => "Elevation marked complete from {$shipment->shipment_number} by {$by} with this step still open."]);
            }
        }
    }

    /** @param int[] $elevationIds */
    public function move(Shipment $from, Shipment $to, array $elevationIds): void
    {
        $rows = DB::table('shipment_elevations')->where('shipment_id', $from->id)->whereIn('elevation_id', $elevationIds)->get();
        foreach ($rows as $r) {
            DB::table('shipment_elevations')->where('id', $r->id)->delete();
            DB::table('shipment_elevations')->updateOrInsert(
                ['shipment_id' => $to->id, 'elevation_id' => $r->elevation_id],
                ['quantity' => $r->quantity, 'partial' => false, 'partial_note' => null, 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    /**
     * Delivery state per elevation id, from the shipments it sits on (cancelled/deleted ones ignored):
     * delivered | in_transit | scheduled | partial | unscheduled. `partial` = was delivered only in part and is
     * on no open shipment, so it is still waiting for another trip. `partial_history` stays true once any
     * received shipment tagged it partial.
     *
     * @param  iterable<int>  $elevationIds
     * @return array<int, array{state: string, partial_history: bool, shipments: list<array{id:int,number:string,status:string,partial:bool}>}>
     */
    public function states(iterable $elevationIds): array
    {
        $ids = collect($elevationIds)->unique()->values();
        $rows = $ids->isEmpty() ? collect() : DB::table('shipment_elevations as se')
            ->join('shipments as s', 's.id', '=', 'se.shipment_id')
            ->whereIn('se.elevation_id', $ids)->whereNull('s.deleted_at')->where('s.status', '!=', 'cancelled')
            ->orderBy('s.id')->get(['se.elevation_id', 'se.partial', 'se.partial_note', 's.id as shipment_id', 's.shipment_number', 's.status', 's.ship_date', 's.shipped_at']);
        $prior = $ids->isEmpty() ? collect() : DB::table('fd_wo_elevations')->whereIn('id', $ids)->whereNotNull('previously_delivered_marked_at')
            ->get(['id', 'previously_delivered_on', 'previously_delivered_note'])->keyBy('id');

        $out = [];
        foreach ($ids as $id) {
            $mine = $rows->where('elevation_id', $id);
            // A partial tag on a shipment that is already on the road means that truck carried only part of it:
            // it behaves like a received partial (still owed), not like a full load in transit.
            $onRoadPartial = fn ($r) => $r->status === 'shipped' && (bool) $r->partial;
            $received = $mine->filter(fn ($r) => in_array($r->status, self::RECEIVED, true) || $onRoadPartial($r));
            $open = $mine->whereIn('status', self::OPEN)->reject($onRoadPartial);
            $previous = $prior->get($id);
            $state = match (true) {
                $previous !== null => 'delivered',
                $received->contains(fn ($r) => ! $r->partial) => 'delivered',
                $open->contains(fn ($r) => $r->status === 'shipped') => 'in_transit',
                $open->isNotEmpty() => 'scheduled',
                $received->isNotEmpty() => 'partial',
                default => 'unscheduled',
            };
            $out[$id] = [
                'state' => $state,
                'partial_history' => $received->contains(fn ($r) => (bool) $r->partial),
                // What earlier trips said was delivered/outstanding, for whoever loads the next one.
                'outstanding' => $received->filter(fn ($r) => (bool) $r->partial)->map(fn ($r) => [
                    'id' => (int) $r->shipment_id, 'number' => $r->shipment_number, 'note' => $r->partial_note,
                    'date' => $r->ship_date ? substr((string) $r->ship_date, 0, 10) : ($r->shipped_at ? substr((string) $r->shipped_at, 0, 10) : null),
                ])->values()->all(),
                'previously_delivered' => $previous ? ['on' => $previous->previously_delivered_on, 'note' => $previous->previously_delivered_note] : null,
                'shipments' => $mine->map(fn ($r) => ['id' => (int) $r->shipment_id, 'number' => $r->shipment_number, 'status' => $r->status, 'partial' => (bool) $r->partial])->values()->all(),
            ];
        }

        return $out;
    }

    /**
     * Marks elevations delivered outside the shipment system (or clears the mark). Marked elevations come off any
     * shipment that hasn't shipped yet and count as delivered everywhere. Refuses ones on a truck or received.
     *
     * @param  int[]  $elevationIds
     * @return string|null  an error message, or null on success
     */
    public function markPreviouslyDelivered(array $elevationIds, bool $delivered, ?string $on, ?string $note, ?int $userId): ?string
    {
        $ids = collect($elevationIds)->unique()->values();
        if ($delivered) {
            $busy = DB::table('shipment_elevations as se')->join('shipments as s', 's.id', '=', 'se.shipment_id')
                ->whereIn('se.elevation_id', $ids)->whereNull('s.deleted_at')->whereIn('s.status', ['shipped', ...self::RECEIVED])
                ->join('fd_wo_elevations as e', 'e.id', '=', 'se.elevation_id')->first(['e.elevation_tag', 's.shipment_number']);
            if ($busy) {
                return ($busy->elevation_tag ?: 'An elevation').' is on '.$busy->shipment_number.' already; use that shipment instead.';
            }
        }

        DB::transaction(function () use ($ids, $delivered, $on, $note, $userId) {
            // Only lines whose mark really changes: unmarking one that never had it must not bring cleared QC back.
            $changing = DB::table('fd_wo_elevations')->whereIn('id', $ids)
                ->whereNull('previously_delivered_on', not: ! $delivered)->pluck('id');
            app(\App\Services\Quality\InspectionSampler::class)->previouslyDelivered($changing, $delivered);
            DB::table('fd_wo_elevations')->whereIn('id', $ids)->update($delivered ? [
                'previously_delivered_on' => $on, 'previously_delivered_note' => $note ? trim($note) : null,
                'previously_delivered_by' => $userId, 'previously_delivered_marked_at' => now(),
            ] : [
                'previously_delivered_on' => null, 'previously_delivered_note' => null, 'previously_delivered_by' => null, 'previously_delivered_marked_at' => null,
            ]);
            if ($delivered) {
                DB::table('shipment_elevations')->whereIn('elevation_id', $ids)
                    ->whereIn('shipment_id', Shipment::whereIn('status', self::EDITABLE)->select('id'))->delete();
            }
        });

        return null;
    }

    /**
     * Elevations a received shipment tagged partial still owe a delivery: put them on the work order's next open
     * (draft / pre-check) shipment, or open a new draft trip for them. Idempotent: only elevations that are on no
     * open shipment and not fully delivered are moved. Returns the receiving shipment, or null if nothing to do.
     */
    public function carryOverPartials(Shipment $source, ?int $userId = null): ?Shipment
    {
        $partials = DB::table('shipment_elevations')->where('shipment_id', $source->id)->where('partial', true)->pluck('elevation_id');
        if ($partials->isEmpty()) {
            return null;
        }
        $states = $this->states($partials);
        $need = $partials->filter(fn ($id) => $states[$id]['state'] === 'partial')->values();
        if ($need->isEmpty()) {
            return null;
        }

        $target = $source->work_order_id
            ? Shipment::where('work_order_id', $source->work_order_id)->whereIn('status', self::EDITABLE)->where('id', '!=', $source->id)->orderBy('id')->first()
            : null;
        $target ??= $this->split($source, [], $userId);
        $owed = $this->unitsOwed($need->all());
        foreach ($need as $id) {
            DB::table('shipment_elevations')->updateOrInsert(
                ['shipment_id' => $target->id, 'elevation_id' => $id],
                ['quantity' => $owed[$id] ?? null, 'partial' => false, 'partial_note' => null, 'created_at' => now(), 'updated_at' => now()],
            );
        }

        return $target;
    }

    /**
     * Units of each elevation not yet carried by a received (or on-the-road) trip, when every such trip recorded a
     * quantity; null when unknown (a trip without one is taken to have carried them all, partially).
     *
     * @param  int[]  $elevationIds
     * @return array<int, int|null>
     */
    public function unitsOwed(array $elevationIds): array
    {
        $totals = DB::table('fd_wo_elevations')->whereIn('id', $elevationIds)->pluck('quantity', 'id');
        $trips = DB::table('shipment_elevations as se')->join('shipments as s', 's.id', '=', 'se.shipment_id')
            ->whereIn('se.elevation_id', $elevationIds)->whereNull('s.deleted_at')->whereIn('s.status', ['shipped', ...self::RECEIVED])
            ->get(['se.elevation_id', 'se.quantity'])->groupBy('elevation_id');
        $out = [];
        foreach ($elevationIds as $id) {
            $rows = $trips->get($id, collect());
            $total = max(1, (int) ($totals[$id] ?? 1));
            $out[$id] = $rows->isEmpty() || $rows->contains(fn ($r) => $r->quantity === null)
                ? null
                : (($left = $total - (int) $rows->sum('quantity')) > 0 && $left < $total ? $left : null);
        }

        return $out;
    }

    /**
     * When a shipment leaves, elevations of its work order(s) that are on no shipment (and not delivered) go on a
     * follow-up: the work order's open draft if it has one, otherwise a new unscheduled one. Partial elevations are
     * left to carryOverPartials(). Exempt jobs get no automatic draft here either.
     */
    public function scheduleRemaining(Shipment $source, ?int $userId = null): void
    {
        DB::transaction(function () use ($source, $userId) {
            $woIds = $source->elevations()->pluck('fd_wo_elevations.work_order_id')->push($source->work_order_id)->filter()->unique();

            foreach (FdWorkOrder::with('businessJob')->whereIn('id', $woIds)->orderBy('id')->get() as $wo) {
                if (self::jobIsExempt($wo->businessJob)) {
                    continue;
                }
                $elevations = FdWoElevation::with('elevationType')->where('work_order_id', $wo->id)->orderBy('id')->get();
                $states = $this->states($elevations->pluck('id'));
                $remaining = $elevations->filter(fn ($e) => $states[$e->id]['state'] === 'unscheduled');
                if ($remaining->isEmpty()) {
                    continue;
                }

                // Not a pre-checked shipment: its check would not cover what is added.
                $target = Shipment::where('work_order_id', $wo->id)->where('status', 'draft')->where('id', '!=', $source->id)->orderBy('id')->first();
                if (! $target) {
                    $target = $this->split($source, [], $userId);
                    // A load can carry other work orders: their follow-up belongs to them and their job.
                    if ((int) $source->work_order_id !== $wo->id) {
                        $target->update(['work_order_id' => $wo->id, 'destination' => $wo->businessJob?->site_address ?: $source->destination, 'custom_jobs' => null]);
                        $target->jobs()->sync(array_filter([$wo->business_job_id]));
                    }
                }
                $target->elevations()->syncWithoutDetaching($remaining->pluck('id')->all());
                foreach ($remaining as $elevation) {
                    $this->ensureDefaultCategory($target, $elevation);
                }
            }
        });
    }

    /** Which trips count together: the work order's, else those split off one load by the partial-load button. */
    private static function tripKey(Shipment $s): ?string
    {
        return $s->work_order_id ? 'wo:'.$s->work_order_id : ($s->trip_group_id ? 'group:'.$s->trip_group_id : null);
    }

    /** "Trip n of m" for shipments of the same work order or partial-load group (cancelled ones don't count). */
    public function tripLabels(Collection $shipments): array
    {
        $woIds = $shipments->pluck('work_order_id')->filter()->unique();
        $groupIds = $shipments->whereNull('work_order_id')->pluck('trip_group_id')->filter()->unique();
        if ($woIds->isEmpty() && $groupIds->isEmpty()) {
            return [];
        }
        $all = Shipment::where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->whereIn('work_order_id', $woIds)->orWhere(fn ($g) => $g->whereNull('work_order_id')->whereIn('trip_group_id', $groupIds)))
            ->orderBy('id')->get(['id', 'work_order_id', 'trip_group_id'])->groupBy(fn (Shipment $s) => self::tripKey($s));
        $labels = [];
        foreach ($all as $group) {
            if ($group->count() < 2) {
                continue;
            }
            foreach ($group->values() as $i => $s) {
                $labels[$s->id] = 'Trip '.($i + 1).' of '.$group->count();
            }
        }

        return $labels;
    }

    /** Work orders a shipment can draw elevations from: its own work order plus those of its jobs. */
    public function candidateWorkOrders(Shipment $shipment): Collection
    {
        $jobIds = $shipment->jobs()->pluck('business_jobs.id');

        return FdWorkOrder::with('businessJob:id,job_number,job_name')
            ->where(fn ($q) => $q->when($shipment->work_order_id, fn ($w) => $w->orWhere('id', $shipment->work_order_id))
                ->orWhereIn('business_job_id', $jobIds))
            ->where('archived', false)->orderBy('business_job_id')->orderBy('release_number')->get();
    }
}
