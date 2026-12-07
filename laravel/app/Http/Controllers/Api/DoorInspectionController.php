<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DoorInspection;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Services\Quality\DoorInspectionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Quality → Door Inspections: the digital packet sign-offs recorded on the shop floor, listed per door / frame
 * line, with the optional office supervisor check and reports per door, work order and job.
 */
class DoorInspectionController extends Controller
{
    /** Status filter values: outstanding = not signed off yet; the rest narrow the signed-off records. */
    public const FILTERS = ['outstanding', 'not_started', 'in_progress', 'signed_off', 'failed', 'corrected', 'issue', 'unverified'];

    private const LIST_LIMIT = 1000;

    public function __construct(private DoorInspectionService $inspections) {}

    /** Jobs and their work orders that have configured door / frame lines, for the pickers. */
    public function filters()
    {
        $wos = FdWorkOrder::with('businessJob')
            ->whereHas('elevations', fn ($q) => $this->packetLines($q))
            ->get();

        $jobs = $wos->groupBy('business_job_id')->map(fn ($group) => [
            'id' => $group->first()->business_job_id,
            'name' => trim(($group->first()->businessJob?->job_number ?? '').' '.($group->first()->businessJob?->job_name ?? '')),
            'work_orders' => $group->map(fn ($w) => ['id' => $w->id, 'name' => $w->releaseLabel(), 'archived' => (bool) $w->archived])
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
        ])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return response()->json(['jobs' => $jobs]);
    }

    public function index(Request $request)
    {
        $data = $this->validateFilters($request);
        $lines = $this->lines($data);

        $rows = $lines->map(fn ($e) => $this->row($e))->values();

        return response()->json([
            'rows' => $rows,
            'truncated' => $lines->count() >= self::LIST_LIMIT,
            'totals' => $this->totals($rows),
        ]);
    }

    /** One line's inspection, point by point, with its history. */
    public function show(int $elevation)
    {
        $line = FdWoElevation::with(['elevationType', 'workOrder.businessJob', 'stages'])->findOrFail($elevation);
        abort_unless($line->hasPacket(), 404);
        $inspection = $this->inspections->sync($line)
            ?? DoorInspection::where('elevation_id', $line->id)->first();
        $inspection?->load(['items.checkedBy', 'logs.fdUser', 'logs.user', 'signedOffBy', 'verifiedByFdUser', 'verifiedByUser']);

        return response()->json([
            'line' => $this->row($line->setRelation('doorInspection', $inspection)),
            'inspection' => $inspection ? [
                ...$inspection->summary(),
                'verify_note' => $inspection->verify_note,
                'items' => $inspection->items->map(fn ($i) => $i->toApi())->values(),
                'logs' => $inspection->logs->map(fn ($l) => [
                    'at' => $l->created_at?->toIso8601String(),
                    'who' => $l->fdUser?->name ?? $l->user?->name,
                    'action' => $l->action,
                    'message' => $l->message,
                ])->values(),
            ] : null,
        ]);
    }

    /** The optional supervisor double-check, from the office. */
    public function verify(Request $request, int $elevation)
    {
        $data = $request->validate([
            'result' => ['required', Rule::in(['ok', 'issue'])],
            'note' => 'nullable|string|max:1000',
        ]);
        $inspection = DoorInspection::where('elevation_id', $elevation)->firstOrFail();

        try {
            $this->inspections->verify($inspection, $data['result'], $data['note'] ?? null, null, $request->user());
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->show($elevation);
    }

    /** PDF report for one door / frame line, one work order, or a whole job. */
    public function report(Request $request)
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(['door', 'work_order', 'job'])],
            'id' => 'required|integer',
        ]);

        $filters = match ($data['scope']) {
            'door' => ['elevation_id' => $data['id']],
            'work_order' => ['work_order_id' => $data['id']],
            'job' => ['business_job_id' => $data['id']],
        };
        $lines = $this->lines($filters, all: true);
        abort_if($lines->isEmpty(), 404, 'Nothing to report.');

        $lines->load(['doorInspection.items.checkedBy', 'doorInspection.logs.fdUser', 'doorInspection.logs.user']);
        $first = $lines->first();
        $job = $first->workOrder?->businessJob;
        $title = match ($data['scope']) {
            'door' => ($first->elevationType?->name ?? 'Door').' '.$first->elevation_tag,
            'work_order' => 'Work order '.$first->workOrder?->releaseLabel(),
            'job' => 'Job '.trim(($job?->job_number ?? '').' '.($job?->job_name ?? '')),
        };
        $rows = $lines->map(fn ($e) => $this->row($e))->values();

        $pdf = Pdf::loadView('pdfs.door-inspection-report', [
            'scope' => $data['scope'],
            'title' => $title,
            'job' => $job,
            'lines' => $lines,
            'rows' => $rows,
            'totals' => $this->totals($rows),
            'byWorkOrder' => $lines->groupBy('work_order_id'),
        ]);
        $pdf->setPaper('letter', 'portrait');

        $slug = preg_replace('/[^A-Za-z0-9_-]+/', '_', $title);

        return $pdf->stream("door-inspections-{$slug}.pdf");
    }

    public function exportCsv(Request $request)
    {
        $data = $this->validateFilters($request);
        $rows = $this->lines($data, all: true)->map(fn ($e) => $this->row($e));

        $filename = 'door-inspections-'.now()->format('Y-m-d').'.csv';

        return response()->stream(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Job', 'Work Order', 'Tag', 'Type', 'Status', 'Points', 'Checked', 'Failing', 'Corrected', 'Signed Off By', 'Signed Off At', 'Supervisor Check', 'Checked By', 'Checked At', 'Supervisor Note', 'Line Completed']);
            foreach ($rows as $r) {
                $i = $r['inspection'];
                fputcsv($out, [
                    $r['job'], $r['work_order'], $r['tag'], $r['kind'], $r['status_label'],
                    $i['total'] ?? '', $i['checked'] ?? '', $i['failed'] ?? '', $i['corrected'] ?? '',
                    $i['signed_off_by'] ?? '', $i['signed_off_at'] ?? '',
                    ['ok' => 'OK', 'issue' => 'Issue'][$i['verify_result'] ?? ''] ?? '', $i['verified_by'] ?? '', $i['verified_at'] ?? '',
                    $r['verify_note'] ?? '', $r['date_completed'] ?? '',
                ]);
            }
            fclose($out);
        }, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => "attachment; filename=\"{$filename}\""]);
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function validateFilters(Request $request): array
    {
        return $request->validate([
            'business_job_id' => 'nullable|integer',
            'work_order_id' => 'nullable|integer',
            'status' => ['nullable', Rule::in(self::FILTERS)],
            'search' => 'nullable|string|max:100',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
        ]);
    }

    private function packetLines($query)
    {
        return $query->whereNotNull('door_frame_configuration_id')
            ->whereHas('elevationType', fn ($q) => $q->whereIn('name', ['Door', 'Frame']));
    }

    /**
     * Configured door / frame lines matching the filters. With no job or work order chosen only lines that
     * have an inspection under way or done are listed (most recent first), so the default view stays small.
     */
    private function lines(array $f, bool $all = false): Collection
    {
        $query = FdWoElevation::query()
            ->with(['elevationType', 'workOrder.businessJob', 'stages', 'doorInspection.signedOffBy', 'doorInspection.verifiedByFdUser', 'doorInspection.verifiedByUser']);
        $this->packetLines($query);

        $scoped = ! empty($f['elevation_id']) || ! empty($f['work_order_id']) || ! empty($f['business_job_id']);
        if (! empty($f['elevation_id'])) {
            $query->where('id', $f['elevation_id']);
        }
        if (! empty($f['work_order_id'])) {
            $query->where('work_order_id', $f['work_order_id']);
        }
        if (! empty($f['business_job_id'])) {
            $query->whereHas('workOrder', fn ($q) => $q->where('business_job_id', $f['business_job_id']));
        }
        if (! $scoped) {
            $query->whereHas('doorInspection', fn ($q) => $q->where('checked_count', '>', 0)->orWhere('status', 'signed_off'));
        }
        if (! empty($f['search'])) {
            $term = '%'.mb_strtolower($f['search']).'%';
            $query->where(fn ($q) => $q->whereRaw('LOWER(elevation_tag) LIKE ?', [$term])
                ->orWhereHas('workOrder.businessJob', fn ($j) => $j->whereRaw('LOWER(job_number) LIKE ?', [$term])->orWhereRaw('LOWER(job_name) LIKE ?', [$term])));
        }
        if (! empty($f['date_from'])) {
            $query->whereHas('doorInspection', fn ($q) => $q->where('signed_off_at', '>=', $f['date_from']));
        }
        if (! empty($f['date_to'])) {
            $query->whereHas('doorInspection', fn ($q) => $q->where('signed_off_at', '<', date('Y-m-d', strtotime($f['date_to'].' +1 day'))));
        }
        $this->applyStatus($query, $f['status'] ?? null);

        if (! $scoped) {
            $query->orderByDesc(DoorInspection::select('updated_at')->whereColumn('door_inspections.elevation_id', 'fd_wo_elevations.id')->limit(1));
        }
        if (! $all) {
            $query->limit(self::LIST_LIMIT);
        }
        $lines = $query->get();

        return $scoped
            ? $lines->sortBy(fn ($e) => sprintf('%s|%s|%s|%s', $e->workOrder?->releaseLabel(), $this->baseTag($e->elevation_tag), $e->elevationType?->name === 'Door' ? 0 : 1, $e->elevation_tag), SORT_NATURAL | SORT_FLAG_CASE)->values()
            : $lines->values();
    }

    private function baseTag(?string $tag): string
    {
        return preg_replace('/-(LH|RH|L|R)$/i', '', (string) $tag);
    }

    private function applyStatus(Builder $query, ?string $status): void
    {
        $has = fn ($cb) => $query->whereHas('doorInspection', $cb);
        match ($status) {
            'outstanding' => $query->where(fn ($q) => $q->whereDoesntHave('doorInspection')->orWhereHas('doorInspection', fn ($i) => $i->where('status', '!=', 'signed_off'))),
            'not_started' => $query->where(fn ($q) => $q->whereDoesntHave('doorInspection')->orWhereHas('doorInspection', fn ($i) => $i->where('status', 'not_started'))),
            'in_progress', 'signed_off' => $has(fn ($i) => $i->where('status', $status)),
            'failed' => $has(fn ($i) => $i->where('failed_count', '>', 0)),
            'corrected' => $has(fn ($i) => $i->where('corrected_count', '>', 0)),
            'issue' => $has(fn ($i) => $i->where('verify_result', 'issue')),
            'unverified' => $has(fn ($i) => $i->where('status', 'signed_off')->whereNull('verify_result')),
            default => null,
        };
    }

    private function row(FdWoElevation $e): array
    {
        $i = $e->doorInspection;
        $job = $e->workOrder?->businessJob;
        $stage = $e->stages?->first(fn ($s) => $s->isInspection());
        $status = $i?->status ?? 'not_started';

        return [
            'elevation_id' => $e->id,
            'job_id' => $job?->id,
            'job' => trim(($job?->job_number ?? '').' '.($job?->job_name ?? '')),
            'work_order_id' => $e->work_order_id,
            'work_order' => $e->workOrder?->releaseLabel(),
            'tag' => $e->elevation_tag,
            'kind' => $e->elevationType?->name,
            'sheet_title' => $i?->sheet_title,
            'status' => $status,
            'status_label' => ['not_started' => 'Not started', 'in_progress' => 'In progress', 'signed_off' => 'Signed off'][$status] ?? $status,
            'stage_status' => $stage?->status,
            'date_completed' => $e->date_completed?->format('Y-m-d'),
            'inspection' => $i?->summary(),
            'verify_note' => $i?->verify_note,
        ];
    }

    private function totals(Collection $rows): array
    {
        return [
            'lines' => $rows->count(),
            'signed_off' => $rows->where('status', 'signed_off')->count(),
            'outstanding' => $rows->where('status', '!=', 'signed_off')->count(),
            'failing' => $rows->filter(fn ($r) => ($r['inspection']['failed'] ?? 0) > 0)->count(),
            'corrected' => $rows->filter(fn ($r) => ($r['inspection']['corrected'] ?? 0) > 0)->count(),
            'verified' => $rows->filter(fn ($r) => ($r['inspection']['verify_result'] ?? null) !== null)->count(),
            'issues' => $rows->filter(fn ($r) => ($r['inspection']['verify_result'] ?? null) === 'issue')->count(),
        ];
    }
}
