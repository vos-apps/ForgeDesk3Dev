<?php

namespace App\Services\Configurator;

use App\Models\DoorFrameConfiguration;
use App\Models\CutFlow\CutJob;
use App\Models\CutFlow\CutLogEntry;
use App\Models\CutFlow\Part;
use App\Models\CutFlow\StickItem;
use App\Models\FdWorkOrder;
use App\Services\CutFlow\CutlistIngestService;

/**
 * Pushes a work order's lineal cut-list (every released opening's frame +
 * door extrusions) directly into CutFlow's ingest — an in-process call
 * (CutFlow is absorbed into this app, on its own 'cutflow' DB connection),
 * no HTTP round trip or manual CSV export/re-upload needed.
 *
 * One CutFlow CutJob per ForgeDesk work order (`cut_jobs.work_order_id`),
 * not per configuration — a release re-exports the *whole* work order's
 * current released cut-list every time, and the ingest is designed to
 * merge/update that job in place (matched on work_order_id) rather than
 * create a duplicate, preserving any cut progress already recorded there.
 */
class CutFlowExportService
{
    public function __construct(private CutlistIngestService $ingest) {}

    /**
     * @return array{sent: bool, reason?: string, cut_job_id?: int, cut_job_name?: string, line_count?: int}
     */
    public function exportWorkOrder(FdWorkOrder $workOrder, ?DoorFrameConfiguration $trigger = null): array
    {
        return $this->exportSequence($workOrder, $this->sequenceFor($workOrder, $trigger));
    }

    /**
     * Which of the work order's cut lists a released opening feeds. An opening keeps the list it was
     * first sent to. A work order that is already complete never takes new lines into its finished
     * list: the opening starts the next add-on list instead (sequence 2, 3, …).
     */
    private function sequenceFor(FdWorkOrder $workOrder, ?DoorFrameConfiguration $trigger): int
    {
        if ($trigger && $trigger->cutflow_supplement) {
            return (int) $trigger->cutflow_supplement;
        }
        if ($trigger && $workOrder->isClosed()) {
            $next = max(1, (int) CutJob::where('work_order_id', $workOrder->id)->max('sequence')) + 1;
            $trigger->forceFill(['cutflow_supplement' => $next])->save();

            return $next;
        }

        return 1;
    }

    private function exportSequence(FdWorkOrder $workOrder, int $sequence): array
    {
        $rows = $this->buildRows($workOrder, $sequence);
        if ($rows->isEmpty()) {
            return ['sent' => false, 'reason' => 'No released lineal cut-list parts to export yet.'];
        }

        return $this->sendRows($workOrder, $rows->values()->all(), 'configurator', $sequence);
    }

    /**
     * The work order's CutFlow cut list and whether cutting has begun on it (any cut logged).
     *
     * @return array{exists: bool, cut_started: bool, diverged: bool, diverged_at: ?string, manual_lines: int}
     */
    public function status(FdWorkOrder $workOrder, int $sequence = 1): array
    {
        $job = CutJob::where('work_order_id', $workOrder->id)->where('sequence', $sequence ?: 1)->first();
        if (! $job) {
            return ['exists' => false, 'cut_started' => false, 'diverged' => false, 'diverged_at' => null, 'manual_lines' => 0];
        }

        return [
            'exists' => true,
            'cut_started' => CutLogEntry::where('cut_job_id', $job->id)->exists(),
            'diverged' => $job->bom_diverged_at !== null,
            'diverged_at' => $job->bom_diverged_at?->toIso8601String(),
            'manual_lines' => $job->parts()->where('source', 'manual')->count(),
        ];
    }

    /**
     * status() for one opening's list, plus where that opening itself stands:
     *  - opening_cut_started: one of its own pieces has been cut, so it can't be un-released any more;
     *  - opening_on_saw: one of its pieces is still to be cut on a stick that is loaded at the saw.
     *
     * @return array<string, mixed>
     */
    public function statusFor(DoorFrameConfiguration $config): array
    {
        $status = $this->status($config->workOrder, (int) $config->cutflow_supplement);
        $job = $status['exists'] ? $this->jobFor($config) : null;

        return $status + [
            'opening_cut_started' => $job !== null && $status['cut_started'] && $this->openingCutStarted($job, $config),
            'opening_on_saw' => $job !== null && StickItem::whereIn('part_id', $this->openingParts($job, $config)->pluck('id'))
                ->where('status', 'pending')
                ->whereHas('stickSession', fn ($q) => $q->where('status', 'active')->whereNull('cancelled_at'))->exists(),
        ];
    }

    /**
     * Brings just one opening's generated lines in step with what it now sends: nothing once it is
     * un-released, or the sections still ticked. Used when the rest of the list is already being cut and
     * so can't be rebuilt. Every other opening's lines, cuts and hand edits stay as they are.
     */
    public function refreshOpening(DoorFrameConfiguration $config): void
    {
        $job = $this->jobFor($config);
        if (! $job) {
            return;
        }
        if ($this->openingCutStarted($job, $config)) {
            throw new \RuntimeException('Cutting has started on this opening, so its cut list can no longer change.');
        }

        $partIds = $this->openingParts($job, $config)->where('source', 'configurator')->pluck('id');
        StickItem::whereIn('part_id', $partIds)->delete();
        Part::whereIn('id', $partIds)->delete();

        // What it still sends, and any other opening under the same tag whose lines came off with it.
        $sequence = (int) $config->cutflow_supplement ?: 1;
        $phase = $this->phaseOf($config);
        $rows = $this->buildRows($config->workOrder, $sequence)->where('phase', $phase)->values()->all();
        if ($rows) {
            $this->sendRows($config->workOrder, $rows, 'configurator', $sequence);
        }
    }

    private function jobFor(DoorFrameConfiguration $config): ?CutJob
    {
        return CutJob::where('work_order_id', $config->work_order_id)->where('sequence', (int) $config->cutflow_supplement ?: 1)->first();
    }

    /** The tag an opening's lines carry on the cut list. */
    private function phaseOf(DoorFrameConfiguration $config): string
    {
        return $config->doors()->pluck('door_tag')->implode('/');
    }

    /**
     * Limits a query on cut-list lines or logged cuts to this opening's own. Doors pre-released onto the
     * same list are not part of the release, so only the frame's lines count for those.
     */
    private function whereOpening($query, DoorFrameConfiguration $config)
    {
        $query->where('phase', $this->phaseOf($config));
        if ($config->doorsPreReleased() && (int) $config->pre_release_work_order_id === (int) $config->work_order_id) {
            $query->whereIn('description', $config->frameConfig?->parts()->pluck('part_label')->all() ?? []);
        }

        return $query;
    }

    private function openingParts(CutJob $job, DoorFrameConfiguration $config)
    {
        return $this->whereOpening(Part::where('cut_job_id', $job->id), $config);
    }

    private function openingCutStarted(CutJob $job, DoorFrameConfiguration $config): bool
    {
        // Without a tag its lines can't be told apart from the others', so any cut counts.
        if ($this->phaseOf($config) === '') {
            return CutLogEntry::where('cut_job_id', $job->id)->exists();
        }

        return $this->whereOpening(CutLogEntry::where('cut_job_id', $job->id), $config)->exists()
            || CutLogEntry::whereIn('part_id', $this->openingParts($job, $config)->pluck('id'))->exists()
            || $this->openingParts($job, $config)->whereColumn('qty_remaining', '<', 'qty_original')->exists();
    }

    /**
     * Throws away the generated lines and regenerates them from the work order's currently
     * released configurations — used when a configuration is un-released (before any cutting).
     * Hand-added and uploaded lines are kept. Refuses once any cut has been logged.
     *
     * @return array{sent: bool, reason?: string, cut_job_id?: int, cut_job_name?: string, line_count?: int, discarded_edits: bool}
     */
    public function rebuildWorkOrder(FdWorkOrder $workOrder, int $sequence = 1): array
    {
        $sequence = $sequence ?: 1;
        $job = CutJob::where('work_order_id', $workOrder->id)->where('sequence', $sequence)->first();
        $discarded = (bool) $job?->bom_diverged_at;

        if ($job) {
            if (CutLogEntry::where('cut_job_id', $job->id)->exists()) {
                throw new \RuntimeException('Cutting has started on this work order — its cut list can no longer be rebuilt.');
            }

            $partIds = $job->parts()->where('source', 'configurator')->pluck('id');
            StickItem::whereIn('part_id', $partIds)->delete();
            Part::whereIn('id', $partIds)->delete();

            // Divergence stays only while hand-made lines remain; the generated side is fresh again.
            $job->update(['bom_diverged_at' => $job->parts()->where('source', 'manual')->exists() ? $job->bom_diverged_at : null]);
        }

        $result = $this->exportSequence($workOrder, $sequence);

        return $result + ['discarded_edits' => $discarded];
    }

    /**
     * Sends a caller-supplied row set (e.g. a manually-uploaded "other"
     * cutlist not sourced from the configurator) into the same CutFlow
     * CutJob this work order's configurator-driven export uses. The ingest
     * only ever adds/updates the lines given in one call — it never drops
     * lines from a *previous* call — so this always merges with whatever's
     * already there rather than replacing it.
     *
     * @param  array<int, array>  $rows
     * @return array{sent: bool, reason?: string, cut_job_id?: int, cut_job_name?: string, line_count?: int}
     */
    public function sendRows(FdWorkOrder $workOrder, array $rows, string $source = 'csv', int $sequence = 1): array
    {
        if (empty($rows)) {
            return ['sent' => false, 'reason' => 'No cut-list rows to send.'];
        }

        $job = $workOrder->businessJob;
        $jobName = trim(($job?->job_number ?? 'Job').'-'.$workOrder->release_token);
        if ($sequence > 1) {
            $jobName .= ' – Add-on '.($sequence - 1);
        }

        $result = $this->ingest->ingest($rows, $jobName, $workOrder->id, $source, $sequence);

        return [
            'sent' => true,
            'cut_job_id' => $result['job']->id,
            'cut_job_name' => $result['job']->name,
            'line_count' => $result['line_count'],
        ];
    }

    /**
     * Parses a manually-uploaded "other" cutlist CSV (same column
     * conventions CutFlow's own ImportController accepts: part_id/name,
     * finish, dimension_in/dimension, qty, phase, description, row, column,
     * leftcutangle, rightcutangle) into row arrays ready for sendRows().
     * The CSV's own `job`/`work_order` columns, if present, are ignored —
     * this work order is always the authoritative source for both.
     *
     * @return array<int, array>
     */
    public function parseCsv(\Illuminate\Http\UploadedFile $file): array
    {
        $rows = [];
        foreach ($this->ingest->parseCsv($file) as $data) {
            $name = trim((string) ($data['part_id'] ?? $data['name'] ?? ''));
            $qty = (int) ($data['qty'] ?? 0);
            $dimension = trim((string) ($data['dimension_in'] ?? $data['dimension'] ?? ''));
            if ($name === '' || $qty <= 0 || $dimension === '') {
                continue;
            }

            $rows[] = array_filter([
                'part_id' => $name,
                'finish' => trim((string) ($data['finish'] ?? '')) ?: null,
                'dimension_in' => $dimension,
                'qty' => $qty,
                'phase' => trim((string) ($data['phase'] ?? '')) ?: null,
                'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'row' => is_numeric($data['row'] ?? null) ? (int) $data['row'] : null,
                'column' => is_numeric($data['column'] ?? null) ? (int) $data['column'] : null,
                'leftcutangle' => is_numeric($data['leftcutangle'] ?? null) ? (float) $data['leftcutangle'] : null,
                'rightcutangle' => is_numeric($data['rightcutangle'] ?? null) ? (float) $data['rightcutangle'] : null,
            ], fn ($v) => $v !== null);
        }

        return $rows;
    }

    /**
     * Every cut-released/released/in-progress/completed configuration's lineal (length-
     * based) frame + door extrusions for this work order — the same "cut
     * list only" filter DoorFrameConfigurationController::exportCsv() uses
     * (component/fastener rows and hardware are never lineal stock cuts).
     *
     * Pre-released doors are cut on the list of the work order they were pre-released on (usually the
     * job's holding work order), whatever work order the opening is on now: they are listed there, and
     * never again on the opening's own list when its frame is released.
     */
    private function buildRows(FdWorkOrder $workOrder, int $sequence = 1): \Illuminate\Support\Collection
    {
        $inSequence = fn ($q) => $q->when(
            $sequence > 1,
            fn ($q) => $q->where('cutflow_supplement', $sequence),
            fn ($q) => $q->where(fn ($w) => $w->whereNull('cutflow_supplement')->orWhere('cutflow_supplement', 1)),
        );
        $with = ['doors', 'frameConfig.parts.product', 'doorConfigs.parts.product'];

        $released = DoorFrameConfiguration::with($with)
            ->where('work_order_id', $workOrder->id)
            ->whereIn('status', ['cut_released', 'released', 'in_progress', 'completed'])
            ->tap($inSequence)
            ->get();

        // Pre-released doors always sit on the main list (sequence 1) of the work order they went out on.
        $preReleased = $sequence > 1 ? collect() : DoorFrameConfiguration::with($with)
            ->where('pre_release_work_order_id', $workOrder->id)
            ->whereNotNull('doors_pre_released_at')
            ->where('cutflow_include_door', true)
            ->get();

        $sections = $released->map(fn ($config) => [$config, collect()
            ->concat($config->cutflow_include_frame ? ($config->frameConfig?->parts ?? []) : [])
            // Withheld sections (e.g. doors ordered precut) never reach CutFlow.
            ->concat($config->cutflow_include_door && ! $config->doorsPreReleased() ? $config->doorConfigs->flatMap(fn ($dc) => $dc->parts) : []),
        ])->concat($preReleased->map(fn ($config) => [$config, $config->doorConfigs->flatMap(fn ($dc) => $dc->parts)]));

        $rows = collect();

        foreach ($sections as [$config, $parts]) {
            $elevation = $config->doors->pluck('door_tag')->implode('/');

            $parts = $parts->filter(fn ($p) => $p->source_type !== 'component' && $p->unit_type === 'length' && $p->calculated_length > 0);

            foreach ($parts as $part) {
                $product = $part->product;
                if (! $product) {
                    continue;
                }

                $rows->push([
                    'part_id' => $product->part_number,
                    'finish' => $product->finish,
                    'dimension_in' => (string) $part->calculated_length,
                    'qty' => max(1, (int) round($part->quantity)),
                    'work_order' => $workOrder->release_token,
                    'phase' => $elevation,
                    'description' => $part->part_label,
                ]);
            }
        }

        return $rows;
    }

    /**
     * Pulls an opening's pre-released door lines off the list they were sent to (undoing a
     * pre-release). Refused once any of them has been cut. Other openings' lines are untouched.
     */
    public function removePreReleasedDoors(DoorFrameConfiguration $config): void
    {
        $workOrder = $config->preReleaseWorkOrder;
        if (! $workOrder) {
            return;
        }

        $phase = $config->doors()->pluck('door_tag')->implode('/');
        $jobIds = CutJob::where('work_order_id', $workOrder->id)->pluck('id');
        if ($jobIds->isEmpty() || $phase === '') {
            return;
        }

        if (CutLogEntry::whereIn('cut_job_id', $jobIds)->where('phase', $phase)->exists()) {
            throw new \RuntimeException('Cutting has started on these doors — the pre-release can no longer be undone.');
        }

        $partIds = Part::whereIn('cut_job_id', $jobIds)->where('phase', $phase)->where('source', 'configurator')->pluck('id');
        StickItem::whereIn('part_id', $partIds)->delete();
        Part::whereIn('id', $partIds)->delete();
    }

    /** Whether any of an opening's pre-released door lines has been cut. */
    public function preReleasedDoorsCut(DoorFrameConfiguration $config): bool
    {
        if (! $config->pre_release_work_order_id) {
            return false;
        }
        $phase = $config->doors()->pluck('door_tag')->implode('/');
        $jobIds = CutJob::where('work_order_id', $config->pre_release_work_order_id)->pluck('id');

        return $phase !== '' && $jobIds->isNotEmpty()
            && CutLogEntry::whereIn('cut_job_id', $jobIds)->where('phase', $phase)->exists();
    }
}
