<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ElevationInspectionSample;
use App\Models\FaiRequirement;
use App\Models\FdElevationType;
use App\Models\InspectionCriterion;
use App\Models\QualityInspection;
use App\Services\Quality\QualityInspectionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The inspection compliance audit: did the sampling hit its rates, was every picked line inspected before it
 * shipped, did every program get its first article on each job, and who overrode or waived what. JSON for the
 * Quality page, a PDF audit packet, a CSV of the log, and blank check sheets to print as a paper backup.
 */
class QualityInspectionReportController extends Controller
{
    private const SHIPPED = ['shipped', 'awaiting_verification', 'delivered', 'delivered_issues', 'picked_up'];

    public function __construct(private QualityInspectionService $inspections) {}

    public function compliance(Request $request)
    {
        [$from, $to] = $this->range($request);

        return response()->json($this->build($from, $to));
    }

    public function auditPdf(Request $request)
    {
        [$from, $to] = $this->range($request);
        $data = $this->build($from, $to);
        $data['criteria'] = InspectionCriterion::where('is_active', true)->orderBy('kind')->orderBy('sort_order')->get();
        $data['types'] = FdElevationType::orderBy('sort_order')->get(['id', 'name', 'inspection_rate'])->keyBy('id');

        return Pdf::loadView('pdfs.quality-inspection-audit', $data)->setPaper('letter', 'portrait')
            ->stream('inspection-audit-'.$from->toDateString().'-to-'.$to->toDateString().'.pdf');
    }

    public function exportCsv(Request $request)
    {
        [$from, $to] = $this->range($request);
        $rows = QualityInspection::whereBetween('inspected_at', [$from, $to])
            ->with(['inspectorFdUser:id,name', 'inspectorUser:id,name', 'program', 'machine:id,name', 'elevation.elevationType:id,name', 'workOrder.businessJob:id,job_number,job_name', 'items'])
            ->orderBy('inspected_at')->get();

        $headers = ['Inspected At', 'Kind', 'Result', 'Job', 'Work Order', 'Elevation', 'Type', 'Program', 'Machine', 'Inspector', 'Self-inspected', 'Failed Items', 'Supersedes #', 'Quality Report #', 'Notes', 'Inspection #'];

        return response()->streamDownload(function () use ($rows, $headers) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            foreach ($rows as $i) {
                $a = $this->inspections->toApi($i);
                fputcsv($out, [
                    $i->inspected_at->toDateTimeString(), $i->kind === 'fai' ? 'First article' : 'QC', $i->result, $a['job_name'], $a['work_order'],
                    $a['elevation_tag'], $a['elevation_type'], $a['program'], $a['machine'], $a['inspector'], $i->self_inspected ? 'Yes' : 'No',
                    $i->items->where('result', 'fail')->map(fn ($it) => $it->label.($it->comment ? ": {$it->comment}" : ''))->implode('; '),
                    $i->supersedes_id, $i->quality_report_id, $i->notes, $i->id,
                ]);
            }
            fclose($out);
        }, 'inspections-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** A blank check sheet to fill in by hand when a tablet is not to hand; enter it afterwards. */
    public function blankSheet(Request $request, string $kind)
    {
        $typeId = $request->integer('elevation_type_id') ?: null;
        $criteria = InspectionCriterion::where('kind', $kind)->where('is_active', true)->orderBy('sort_order')->get()
            ->filter(fn ($c) => $kind === 'fai' || $typeId === null || $c->appliesToType($typeId))->values();

        return Pdf::loadView('pdfs.inspection-blank-sheet', [
            'kind' => $kind, 'criteria' => $criteria, 'type' => $typeId ? FdElevationType::find($typeId) : null,
        ])->setPaper('letter', 'portrait')->stream(($kind === 'fai' ? 'first-article' : 'qc-inspection').'-sheet.pdf');
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(Request $request): array
    {
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);
        $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : now()->endOfDay();
        $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : $to->copy()->subDays(29)->startOfDay();

        return [$from, $to];
    }

    private function build(Carbon $from, Carbon $to): array
    {
        return [
            'from' => $from->toDateString(), 'to' => $to->toDateString(), 'generated_at' => now()->toIso8601String(),
            'sampling' => $this->sampling($from, $to),
            'shipped_without_pass' => $this->shippedWithoutPass($from, $to),
            'overrides' => $this->overrides($from, $to),
            'fai' => $this->fai($from, $to),
            'inspections' => $this->inspectionSummary($from, $to),
            'nonconformances' => $this->nonconformances($from, $to),
        ];
    }

    /** Per type: lines drawn, picked and the share against the rate, then how the picked ones were dealt with. */
    private function sampling(Carbon $from, Carbon $to): array
    {
        $samples = ElevationInspectionSample::whereBetween('created_at', [$from, $to])->get();
        $types = FdElevationType::whereIn('id', $samples->pluck('elevation_type_id')->filter()->unique())->get()->keyBy('id');
        $inspectionCounts = QualityInspection::whereIn('sample_id', $samples->where('selected', true)->pluck('id'))
            ->select('sample_id', DB::raw('count(*) as n'))->groupBy('sample_id')->pluck('n', 'sample_id');
        $passTimes = QualityInspection::whereIn('id', $samples->pluck('satisfied_by_inspection_id')->filter())->pluck('inspected_at', 'id');

        $rows = $samples->groupBy('elevation_type_id')->map(function (Collection $group, $typeId) use ($types, $inspectionCounts, $passTimes) {
            $drawn = $group->where('status', '!=', 'voided');
            $picked = $drawn->where('selected', true);
            $passed = $picked->where('status', 'passed');
            $hours = $passed->map(function ($s) use ($passTimes) {
                $at = $passTimes[$s->satisfied_by_inspection_id] ?? null;

                return $at && $s->revealed_at ? $s->revealed_at->diffInMinutes(Carbon::parse($at)) / 60 : null;
            })->filter(fn ($h) => $h !== null);

            return [
                'elevation_type_id' => $typeId ? (int) $typeId : null,
                'type' => $types[$typeId]->name ?? 'No type',
                'target_rate' => round(($drawn->isEmpty() ? $group : $drawn)->avg('rate'), 1),   // the rates in force when the lines were drawn
                'drawn' => $drawn->count(),
                'selected' => $picked->count(),
                'selected_pct' => $drawn->count() ? round(100 * $picked->count() / $drawn->count(), 1) : null,
                'not_complete' => $picked->where('status', 'required')->whereNull('revealed_at')->count(),
                'awaiting' => $picked->where('status', 'required')->whereNotNull('revealed_at')->count(),
                'passed' => $passed->count(),
                'passed_first_time' => $passed->filter(fn ($s) => ($inspectionCounts[$s->id] ?? 0) === 1)->count(),
                'failed_open' => $picked->where('status', 'failed')->count(),
                'overridden' => $picked->where('status', 'overridden')->count(),
                'voided' => $group->where('status', 'voided')->count(),
                'avg_hours_to_pass' => $hours->isNotEmpty() ? round($hours->avg(), 1) : null,
            ];
        })->sortBy('type')->values();

        return ['by_type' => $rows->all(), 'totals' => [
            'drawn' => $rows->sum('drawn'), 'selected' => $rows->sum('selected'), 'passed' => $rows->sum('passed'),
            'awaiting' => $rows->sum('awaiting'), 'failed_open' => $rows->sum('failed_open'), 'overridden' => $rows->sum('overridden'),
        ]];
    }

    /**
     * Picked lines that left on a shipment, in full, before they had passed. Overrides made before the truck left are
     * listed with their reason; anything else is a breach, including a pass, override or clearing that came afterwards.
     */
    private function shippedWithoutPass(Carbon $from, Carbon $to): array
    {
        return DB::table('elevation_inspection_samples as s')
            ->join('shipment_elevations as se', 'se.elevation_id', '=', 's.elevation_id')
            ->join('shipments as sh', 'sh.id', '=', 'se.shipment_id')
            ->leftJoin('users as u', 'u.id', '=', 's.override_by_user_id')
            ->leftJoin('quality_inspections as qi', 'qi.id', '=', 's.satisfied_by_inspection_id')
            ->where('s.selected', true)->where('se.partial', false)->whereNull('sh.deleted_at')
            ->whereIn('sh.status', self::SHIPPED)->whereBetween('sh.shipped_at', [$from, $to])
            ->where(fn ($q) => $q->whereNotIn('s.status', ['passed', 'voided'])
                ->orWhere(fn ($p) => $p->where('s.status', 'passed')->whereColumn('qi.inspected_at', '>', 'sh.shipped_at'))
                // Nothing touches a voided draw again, so updated_at is when it was cleared.
                ->orWhere(fn ($v) => $v->where('s.status', 'voided')->whereColumn('s.updated_at', '>', 'sh.shipped_at')))
            ->orderBy('sh.shipped_at')
            ->get(['s.id as sample_id', 's.elevation_label', 's.status', 's.override_reason', 's.overridden_at', 'u.name as override_by',
                'sh.shipment_number', 'sh.shipped_at'])
            ->map(function ($r) {
                $overriddenFirst = $r->status === 'overridden' && Carbon::parse($r->overridden_at)->lte(Carbon::parse($r->shipped_at));

                return (array) $r + ['breach' => ! $overriddenFirst, 'outcome' => $overriddenFirst ? 'Overridden' : match ($r->status) {
                    'passed' => 'Inspected after shipping', 'overridden' => 'Overridden after shipping',
                    'voided' => 'Cleared after shipping', 'failed' => 'Failed', default => 'Not inspected',
                }];
            })
            ->all();
    }

    private function overrides(Carbon $from, Carbon $to): array
    {
        return ElevationInspectionSample::with(['overriddenBy:id,name', 'elevationType:id,name'])->where('status', 'overridden')
            ->whereBetween('overridden_at', [$from, $to])->orderBy('overridden_at')->get()
            ->map(fn ($s) => ['sample_id' => $s->id, 'elevation' => $s->elevation_label, 'type' => $s->elevationType?->name,
                'by' => $s->overriddenBy?->name, 'at' => $s->overridden_at?->toIso8601String(), 'reason' => $s->override_reason])
            ->all();
    }

    /**
     * First articles opened in the range, and whether each program ran on the job before its first article
     * passed: production on a line using it (any step other than programming completed) earlier than the pass.
     */
    private function fai(Carbon $from, Carbon $to): array
    {
        $reqs = FaiRequirement::with(['program.machine:id,name', 'businessJob:id,job_number,job_name', 'waivedBy:id,name'])
            ->whereBetween('created_at', [$from, $to])->orderBy('created_at')->get();
        $passAt = QualityInspection::whereIn('id', $reqs->pluck('satisfied_by_inspection_id')->filter())->pluck('inspected_at', 'id');
        $counts = QualityInspection::whereIn('fai_requirement_id', $reqs->pluck('id'))
            ->select('fai_requirement_id', DB::raw('count(*) as n'))->groupBy('fai_requirement_id')->pluck('n', 'fai_requirement_id');

        $firstRun = $reqs->isEmpty() ? collect() : DB::table('elevation_programs as ep')
            ->join('fd_wo_elevations as e', 'e.id', '=', 'ep.elevation_id')
            ->join('fd_work_orders as w', 'w.id', '=', 'e.work_order_id')
            ->join('fd_wo_stages as st', 'st.elevation_id', '=', 'e.id')
            ->whereIn('ep.fab_program_id', $reqs->pluck('fab_program_id')->unique())
            ->whereIn('w.business_job_id', $reqs->pluck('business_job_id')->unique())
            ->where('st.status', 'complete')->whereNotNull('st.completed_at')
            ->whereRaw("LOWER(st.name) NOT LIKE '%program%'")
            ->groupBy('ep.fab_program_id', 'w.business_job_id')
            ->select('ep.fab_program_id', 'w.business_job_id', DB::raw('MIN(st.completed_at) as first_at'))
            ->get()->keyBy(fn ($r) => $r->fab_program_id.':'.$r->business_job_id);

        $rows = $reqs->map(function (FaiRequirement $r) use ($passAt, $counts, $firstRun) {
            $passed = $r->satisfied_by_inspection_id ? ($passAt[$r->satisfied_by_inspection_id] ?? null) : null;
            $first = $firstRun[$r->fab_program_id.':'.$r->business_job_id]->first_at ?? null;
            $ranBefore = $first && $r->status !== 'waived' && (! $passed || Carbon::parse($first)->lt(Carbon::parse($passed)));

            return [
                'requirement_id' => $r->id, 'program' => $r->program?->label(), 'machine' => $r->program?->machine?->name,
                'job' => trim(($r->businessJob?->job_number ?? '').' '.($r->businessJob?->job_name ?? '')), 'status' => $r->status,
                'opened_at' => $r->created_at?->toIso8601String(), 'passed_at' => $passed ? Carbon::parse($passed)->toIso8601String() : null,
                'attempts' => (int) ($counts[$r->id] ?? 0), 'production_started_at' => $first ? Carbon::parse($first)->toIso8601String() : null,
                'ran_before_fai' => $ranBefore, 'waived_by' => $r->waivedBy?->name, 'waive_reason' => $r->waive_reason,
            ];
        });
        $passed = $rows->where('status', 'passed');

        // Lines whose programming step was finished in the range with no program recorded: FAI cannot be tracked.
        $unrecorded = DB::table('fd_wo_stages as st')
            ->join('fd_wo_elevations as e', 'e.id', '=', 'st.elevation_id')
            ->join('fd_work_orders as w', 'w.id', '=', 'e.work_order_id')
            ->leftJoin('business_jobs as j', 'j.id', '=', 'w.business_job_id')
            ->whereRaw("LOWER(st.name) LIKE '%program%'")->where('st.status', 'complete')
            ->whereBetween('st.completed_at', [$from, $to])
            ->whereNotExists(fn ($q) => $q->from('elevation_programs as ep')->whereColumn('ep.elevation_id', 'e.id'))
            ->orderBy('st.completed_at')->limit(500)
            ->get(['e.id as elevation_id', 'e.elevation_tag', 'j.job_number', 'j.job_name', 'st.completed_at'])
            ->map(fn ($r) => (array) $r)->all();

        return [
            'rows' => $rows->values()->all(),
            'totals' => [
                'opened' => $rows->count(), 'passed' => $passed->count(), 'waived' => $rows->where('status', 'waived')->count(),
                'open' => $rows->whereIn('status', FaiRequirement::OPEN)->count(), 'ran_before_fai' => $rows->where('ran_before_fai', true)->count(),
                'first_pass_yield' => $passed->count() ? round(100 * $passed->where('attempts', 1)->count() / $passed->count(), 1) : null,
            ],
            'programs_not_recorded' => $unrecorded,
        ];
    }

    private function inspectionSummary(Carbon $from, Carbon $to): array
    {
        $all = QualityInspection::with(['inspectorFdUser:id,name', 'inspectorUser:id,name'])->whereBetween('inspected_at', [$from, $to])->get();
        $byInspector = $all->groupBy(fn ($i) => $i->inspectorName() ?? 'Unknown')->map(fn ($g, $name) => [
            'inspector' => $name, 'total' => $g->count(), 'qc' => $g->where('kind', 'elevation')->count(), 'fai' => $g->where('kind', 'fai')->count(),
            'failed' => $g->where('result', 'fail')->count(), 'self_inspected' => $g->where('self_inspected', true)->count(),
        ])->sortByDesc('total')->values();
        $qc = $all->where('kind', 'elevation');

        return [
            'total' => $all->count(), 'qc' => $qc->count(), 'fai' => $all->where('kind', 'fai')->count(),
            'failed' => $all->where('result', 'fail')->count(), 'self_inspected' => $qc->where('self_inspected', true)->count(),
            'self_inspected_pct' => $qc->count() ? round(100 * $qc->where('self_inspected', true)->count() / $qc->count(), 1) : null,
            'by_inspector' => $byInspector->all(),
        ];
    }

    private function nonconformances(Carbon $from, Carbon $to): array
    {
        return QualityInspection::with(['items' => fn ($q) => $q->where('result', 'fail'), 'inspectorFdUser:id,name', 'inspectorUser:id,name', 'program',
            'elevation.elevationType:id,name', 'workOrder.businessJob:id,job_number,job_name', 'sample', 'faiRequirement'])
            ->where('result', 'fail')->whereBetween('inspected_at', [$from, $to])->orderBy('inspected_at')->get()
            ->map(function (QualityInspection $i) {
                $a = $this->inspections->toApi($i);

                return [
                    'id' => $i->id, 'kind' => $i->kind, 'inspected_at' => $a['inspected_at'], 'inspector' => $a['inspector'],
                    'what' => $i->kind === 'fai' ? 'Program '.$a['program'] : trim(($a['work_order'] ?? '').' '.($a['elevation_tag'] ?? '')),
                    'failed_items' => $i->items->map(fn ($it) => $it->label.($it->comment ? ": {$it->comment}" : ''))->values()->all(),
                    'quality_report_id' => $i->quality_report_id,
                    // Resolved once the line or program it was about has since passed (or been released / waived).
                    'resolved' => in_array($i->kind === 'fai' ? $i->faiRequirement?->status : $i->sample?->status, ['passed', 'overridden', 'waived', 'voided'], true),
                ];
            })->all();
    }
}
