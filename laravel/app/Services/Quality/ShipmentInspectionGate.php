<?php

namespace App\Services\Quality;

use App\Models\ElevationInspectionSample;
use App\Models\Shipment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A shipment may not leave while it carries, in full, an elevation picked for QC that has not passed its
 * inspection. A line on the load as a partial is not held: the load that completes it is.
 *
 * Checked by every way a shipment goes out: ShipmentController::ship(), marking it picked up, and the
 * pre-check that otherwise ships the load automatically (that one holds the load at pre_check_done).
 *
 * Which lines were picked is for admins only until a line is complete (and the floor is prompted to inspect it).
 * Everyone else sees a picked line that is not complete yet only as "an elevation".
 */
class ShipmentInspectionGate
{
    public function enforced(): bool
    {
        return (bool) config('quality.enforce_shipping', true);
    }

    /**
     * Picked elevations on the shipment that still need a passed QC inspection.
     *
     * @return Collection<int, array{elevation_id: int, sample_id: int, tag: string|null, type: string|null, status: string, label: string}>
     */
    public function blockers(Shipment $shipment, bool $revealAll = true): Collection
    {
        if (! $this->enforced()) {
            return collect();
        }

        return DB::table('shipment_elevations as se')
            ->join('elevation_inspection_samples as s', 's.elevation_id', '=', 'se.elevation_id')
            ->join('fd_wo_elevations as e', 'e.id', '=', 'se.elevation_id')
            ->leftJoin('fd_elevation_types as t', 't.id', '=', 'e.elevation_type_id')
            ->where('se.shipment_id', $shipment->id)
            ->where(fn ($q) => $q->where('se.partial', false)->orWhereNull('se.partial'))
            ->where('s.selected', true)
            ->whereIn('s.status', ElevationInspectionSample::OPEN)
            ->orderBy('e.elevation_tag')
            ->get(['e.id as elevation_id', 's.id as sample_id', 'e.elevation_tag as tag', 't.name as type', 's.status', 's.revealed_at'])
            ->map(fn ($r) => $revealAll || $r->revealed_at ? [
                'elevation_id' => (int) $r->elevation_id, 'sample_id' => (int) $r->sample_id, 'tag' => $r->tag, 'type' => $r->type,
                'status' => $r->status, 'hidden' => false,
                'label' => trim(($r->tag ?: 'Elevation #'.$r->elevation_id).($r->type ? " ({$r->type})" : '')),
            ] : [
                // Picked but not complete: not named to non-admins.
                'elevation_id' => null, 'sample_id' => null, 'tag' => null, 'type' => null, 'status' => $r->status, 'hidden' => true,
                'label' => 'an elevation not yet complete',
            ]);
    }

    /**
     * Elevations among `$elevationIds` with a QC inspection still pending, elevation id => status (required|failed),
     * for shipping's orange hash marks. Shown whether or not shipping is held; a line not yet complete only to admins.
     *
     * @return array<int, string>
     */
    public function pendingTags(iterable $elevationIds, bool $revealAll = false): array
    {
        $ids = collect($elevationIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        return ElevationInspectionSample::whereIn('elevation_id', $ids)->where('selected', true)
            ->whereIn('status', ElevationInspectionSample::OPEN)
            ->when(! $revealAll, fn ($q) => $q->whereNotNull('revealed_at'))
            ->pluck('status', 'elevation_id')->all();
    }

    /** The reason a shipment is held, for messages and the field app; null when it may leave. */
    public function holdReason(Shipment $shipment, bool $revealAll = false): ?string
    {
        $blockers = $this->blockers($shipment, $revealAll);
        if ($blockers->isEmpty()) {
            return null;
        }
        $failed = $blockers->where('status', 'failed')->pluck('label');
        $due = $blockers->where('status', 'required')->pluck('label');
        $parts = [];
        if ($due->isNotEmpty()) {
            $parts[] = $due->join(', ').' '.($due->count() === 1 ? 'needs' : 'need').' a passed QC inspection';
        }
        if ($failed->isNotEmpty()) {
            $parts[] = $failed->join(', ').' failed QC and must be re-inspected';
        }

        return 'QC hold: '.implode('; ', $parts).'.';
    }

    /** The 422 body for an action refused by the hold, or null when the shipment may leave. */
    public function refusal(Shipment $shipment, bool $revealAll = false): ?array
    {
        $reason = $this->holdReason($shipment, $revealAll);

        return $reason ? ['message' => $reason, 'code' => 'qc_hold', 'qc_blockers' => $this->blockers($shipment, $revealAll)->values()->all()] : null;
    }

    /**
     * An admin lets a held elevation go without a passed inspection. Logged on the sample and reported on the
     * compliance audit as an override.
     */
    public function override(ElevationInspectionSample $sample, int $userId, string $reason): ElevationInspectionSample
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new RuntimeException('Give a reason for releasing this elevation without a passed inspection.');
        }
        if (! $sample->isOpen()) {
            throw new RuntimeException('This elevation does not need an inspection.');
        }
        $sample->update(['status' => 'overridden', 'override_by_user_id' => $userId, 'override_reason' => mb_substr($reason, 0, 2000), 'overridden_at' => now()]);

        return $sample;
    }
}
