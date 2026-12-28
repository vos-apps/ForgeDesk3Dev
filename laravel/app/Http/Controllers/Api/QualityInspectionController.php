<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ElevationInspectionSample;
use App\Models\FaiRequirement;
use App\Models\FdWoElevation;
use App\Models\InspectionCriterion;
use App\Models\QualityInspection;
use App\Models\QualityReport;
use App\Models\Shipment;
use App\Services\Quality\FabProgramService;
use App\Services\Quality\QcCompletionGuard;
use App\Services\Quality\QualityInspectionService;
use App\Services\Quality\ShipmentInspectionGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Fabrication inspections from the office: what is due, the log, recording, the shipping-hold override, FAI
 * waivers and the check sheet editor. The shop floor records the same inspections through
 * ShopInspectionController with a PIN.
 */
class QualityInspectionController extends Controller
{
    public function __construct(
        private QualityInspectionService $inspections,
        private FabProgramService $programs,
        private ShipmentInspectionGate $gate,
    ) {}

    /** QC inspections due (finished picked lines), open first articles, and shipments held for QC. */
    public function due(Request $request)
    {
        $admin = (bool) $request->user()?->isAdmin();
        $samples = ElevationInspectionSample::due()
            ->with(['elevation.elevationType:id,name', 'elevation.workOrder.businessJob:id,job_number,job_name', 'elevation.shipments:id,shipment_number,ship_date,status'])
            ->get()
            ->filter(fn ($s) => $s->elevation)
            ->map(fn ($s) => $this->sampleRow($s))
            ->sortBy(fn ($r) => [$r['ship_date'] ?? '9999-12-31', $r['revealed_at']])
            ->values();

        $fai = FaiRequirement::whereIn('status', FaiRequirement::OPEN)
            ->with(['program.machine:id,name', 'businessJob:id,job_number,job_name', 'firstElevation.workOrder', 'firstElevation.elevationType:id,name'])
            ->orderBy('created_at')->get()
            ->map(fn ($r) => $this->faiRow($r))->values();

        $holds = Shipment::whereIn('status', ['draft', 'pre_check_done'])
            ->whereExists(fn ($q) => $q->from('shipment_elevations as se')->join('elevation_inspection_samples as s', 's.elevation_id', '=', 'se.elevation_id')
                ->whereColumn('se.shipment_id', 'shipments.id')->where('se.partial', false)->where('s.selected', true)->whereIn('s.status', ElevationInspectionSample::OPEN))
            ->orderBy('ship_date')->get()
            ->map(fn ($s) => ['id' => $s->id, 'shipment_number' => $s->shipment_number, 'ship_date' => $s->ship_date?->toDateString(), 'status' => $s->status,
                'reason' => $this->gate->holdReason($s, $admin), 'blockers' => $this->gate->blockers($s, $admin)->values()])
            ->filter(fn ($s) => $s['reason'])->values();

        // Admins only: picked lines that are not complete yet (nobody else sees which lines were picked).
        $upcoming = $admin ? ElevationInspectionSample::open()->whereNull('revealed_at')
            ->with(['elevation.elevationType:id,name', 'elevation.workOrder.businessJob:id,job_number,job_name', 'elevation.shipments:id,shipment_number,ship_date,status'])
            ->orderBy('created_at')->get()->filter(fn ($s) => $s->elevation)->map(fn ($s) => $this->sampleRow($s))->values() : null;

        return response()->json(['elevations' => $samples, 'upcoming' => $upcoming, 'fai' => $fai, 'qc_holds' => $holds, 'enforced' => $this->gate->enforced(), 'is_admin' => $admin]);
    }

    /** The inspection log, newest first. */
    public function index(Request $request)
    {
        $q = $this->filtered($request)->with(['inspectorFdUser:id,name', 'inspectorUser:id,name', 'program', 'machine:id,name',
            'elevation.elevationType:id,name', 'workOrder.businessJob:id,job_number,job_name']);
        $page = $q->orderByDesc('inspected_at')->orderByDesc('id')->paginate(min(200, max(10, (int) $request->input('per_page', 50))));

        return response()->json([
            'data' => collect($page->items())->map(fn ($i) => $this->inspections->toApi($i))->values(),
            'total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(),
        ]);
    }

    public function show(int $id)
    {
        $i = QualityInspection::findOrFail($id);
        $out = $this->inspections->toApi($i, true);
        $out['superseded_by_id'] = QualityInspection::where('supersedes_id', $i->id)->value('id');

        return response()->json($out);
    }

    public function photo(int $id, int $photoId)
    {
        $photo = QualityInspection::findOrFail($id)->photos()->findOrFail($photoId);
        abort_unless(Storage::disk('local')->exists($photo->file_path), 404);

        return response(Storage::disk('local')->get($photo->file_path), 200, ['Content-Type' => $photo->file_mime, 'Cache-Control' => 'private, max-age=86400']);
    }

    public function signature(int $id)
    {
        $i = QualityInspection::findOrFail($id);
        abort_unless($i->signature_path && Storage::disk('local')->exists($i->signature_path), 404);

        return response(Storage::disk('local')->get($i->signature_path), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400']);
    }

    // ── Recording (office) ───────────────────────────────────────────────────

    public function elevationChecklist(int $elevationId)
    {
        $elevation = FdWoElevation::with(['elevationType:id,name', 'workOrder.businessJob:id,job_number,job_name'])->findOrFail($elevationId);
        $sample = ElevationInspectionSample::where('elevation_id', $elevationId)->first();
        // Reached by id: from the due list, the admin's QC step, or the prompt before a picked line is completed.
        if (! QcCompletionGuard::mayInspect($sample, (bool) request()->user()?->isAdmin())) {
            return response()->json(['message' => 'This line is not waiting for a QC inspection.'], 422);
        }
        try {
            $sheet = $this->inspections->elevationChecklist($elevation);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['target' => $this->sampleRow($sample->setRelation('elevation', $elevation)), ...$sheet]);
    }

    public function recordElevation(Request $request, int $elevationId)
    {
        if (! QcCompletionGuard::mayInspect(ElevationInspectionSample::where('elevation_id', $elevationId)->first(), (bool) $request->user()?->isAdmin())) {
            return response()->json(['message' => 'This line is not waiting for a QC inspection.'], 422);
        }
        [$answers, $photos, $meta] = $this->submission($request);
        try {
            $i = $this->inspections->recordElevation(FdWoElevation::findOrFail($elevationId), $answers, $photos, $meta, null, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->inspections->toApi($i, true), 201);
    }

    public function faiChecklist(int $requirementId)
    {
        $r = FaiRequirement::with(['program.machine:id,name', 'businessJob:id,job_number,job_name', 'firstElevation.workOrder', 'firstElevation.elevationType:id,name'])->findOrFail($requirementId);
        if (! $r->isOpen()) {
            return response()->json(['message' => 'This first article inspection is not open.'], 422);
        }

        return response()->json(['target' => $this->faiRow($r), 'source' => 'checklist', 'items' => $this->inspections->faiChecklist(),
            'machines' => \App\Models\Machine::orderBy('name')->get(['id', 'name'])]);
    }

    public function recordFai(Request $request, int $requirementId)
    {
        [$answers, $photos, $meta] = $this->submission($request);
        try {
            $i = $this->inspections->recordFai(FaiRequirement::findOrFail($requirementId), $answers, $photos, $meta, null, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->inspections->toApi($i, true), 201);
    }

    public function waiveFai(Request $request, int $requirementId)
    {
        $data = $request->validate(['reason' => 'required|string|max:2000']);
        try {
            $r = $this->programs->waive(FaiRequirement::findOrFail($requirementId), $request->user(), $data['reason']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['id' => $r->id, 'status' => $r->status]);
    }

    /** Admin: let a held elevation ship without a passed QC inspection. */
    public function override(Request $request, int $sampleId)
    {
        $data = $request->validate(['reason' => 'required|string|max:2000']);
        try {
            $s = $this->gate->override(ElevationInspectionSample::findOrFail($sampleId), $request->user()->id, $data['reason']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['id' => $s->id, 'status' => $s->status]);
    }

    /** Open a quality report (pending review) from a failed inspection, so it joins the issue tracking. */
    public function raiseQualityReport(Request $request, int $id)
    {
        $i = QualityInspection::with(['items', 'program'])->findOrFail($id);
        if ($i->result !== 'fail') {
            return response()->json(['message' => 'Only a failed inspection raises a quality report.'], 422);
        }
        if ($i->quality_report_id) {
            return response()->json(['message' => 'A quality report was already raised.', 'quality_report_id' => $i->quality_report_id], 422);
        }
        $failed = $i->items->where('result', 'fail')
            ->map(fn ($it) => '- '.$it->label.($it->measured !== null ? " (measured {$it->measured}, nominal {$it->nominal})" : '').($it->comment ? ": {$it->comment}" : ''));
        $what = $i->kind === 'fai' ? 'First article inspection'.($i->program ? ' of program '.$i->program->label() : '') : 'QC inspection';

        $report = DB::transaction(function () use ($i, $failed, $what, $request) {
            $report = QualityReport::create([
                'elevation_id' => $i->elevation_id, 'work_order_id' => $i->work_order_id, 'business_job_id' => $i->business_job_id,
                'status' => 'pending_review', 'report_date' => $i->inspected_at->toDateString(), 'completed_at' => $i->inspected_at,
                'inspector_name' => $i->inspectorName(), 'auto_matched' => false, 'uploaded_by' => $request->user()->id,
                'issue_description' => "{$what} #{$i->id} failed:\n".$failed->implode("\n").($i->notes ? "\n\n{$i->notes}" : ''),
            ]);
            $i->update(['quality_report_id' => $report->id]);

            return $report;
        });

        return response()->json(['quality_report_id' => $report->id], 201);
    }

    // ── Check sheets ─────────────────────────────────────────────────────────

    public function criteria()
    {
        return response()->json(InspectionCriterion::orderBy('kind')->orderBy('sort_order')->orderBy('id')->get());
    }

    public function storeCriterion(Request $request)
    {
        return response()->json(InspectionCriterion::create($this->criterionData($request)), 201);
    }

    public function updateCriterion(Request $request, int $id)
    {
        $c = InspectionCriterion::findOrFail($id);
        $c->update($this->criterionData($request, $c));

        return response()->json($c);
    }

    /** Retired, not deleted: past inspections keep their own copy of each line, but the link stays meaningful. */
    public function destroyCriterion(int $id)
    {
        InspectionCriterion::findOrFail($id)->update(['is_active' => false]);

        return response()->json(['message' => 'Removed from the check sheet']);
    }

    private function criterionData(Request $request, ?InspectionCriterion $existing = null): array
    {
        $data = $request->validate([
            'kind' => [$existing ? 'sometimes' : 'required', Rule::in(InspectionCriterion::KINDS)],
            'section' => 'nullable|string|max:60',
            'label' => [$existing ? 'sometimes' : 'required', 'string', 'max:255'],
            'input_type' => ['sometimes', Rule::in(InspectionCriterion::INPUT_TYPES)],
            'unit' => 'nullable|string|max:20',
            'tol_plus' => 'nullable|numeric|min:0',
            'tol_minus' => 'nullable|numeric|min:0',
            'required' => 'sometimes|boolean',
            'critical' => 'sometimes|boolean',
            'photo_required' => 'sometimes|boolean',
            'elevation_type_ids' => 'nullable|array',
            'elevation_type_ids.*' => 'integer|exists:fd_elevation_types,id',
            'is_active' => 'sometimes|boolean',
            'sort_order' => 'sometimes|integer|min:0',
        ]);
        if (array_key_exists('elevation_type_ids', $data) && $data['elevation_type_ids'] === []) {
            $data['elevation_type_ids'] = null;
        }
        if (! $existing && ! isset($data['sort_order'])) {
            $data['sort_order'] = (int) InspectionCriterion::where('kind', $data['kind'])->max('sort_order') + 10;
        }

        return $data;
    }

    // ── Shared ───────────────────────────────────────────────────────────────

    /**
     * Multipart so phone photos can ride along: `answers` is JSON {itemKey: {result, nominal, measured, value,
     * comment, photos: [n]}}, `photos[]` the image files those indexes refer to, `signature` a PNG of the drawn
     * signature.
     *
     * @return array{0: array, 1: array, 2: array}
     */
    public static function submission(Request $request): array
    {
        $request->validate([
            'answers' => 'required|string',
            'notes' => 'nullable|string|max:5000',
            'photos' => 'nullable|array|max:'.QualityInspectionService::MAX_PHOTOS,
            'photos.*' => 'file|max:15360|mimes:jpg,jpeg,png,webp',
            'signature' => 'nullable|file|max:2048|mimes:png',
            'signed_by' => 'nullable|string|max:120',
            'machine_id' => 'nullable|integer|exists:machines,id',
            'part' => 'nullable|string|max:120',
            'finish' => 'nullable|string|max:60',
            'operator' => 'nullable|string|max:120',
            'elevation_id' => 'nullable|integer|exists:fd_wo_elevations,id',
        ]);
        $answers = json_decode($request->input('answers'), true);
        if (! is_array($answers)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['answers' => 'The answers could not be read.']);
        }
        $photos = collect($request->file('photos', []))->map(fn ($f) => ['bytes' => (string) file_get_contents($f->getRealPath()), 'name' => $f->getClientOriginalName()])->values()->all();
        $meta = $request->only(['notes', 'signed_by', 'machine_id', 'part', 'finish', 'operator', 'elevation_id']);
        if ($sig = $request->file('signature')) {
            $meta['signature'] = (string) file_get_contents($sig->getRealPath());
        }

        return [$answers, $photos, $meta];
    }

    private function filtered(Request $request)
    {
        $q = QualityInspection::query();
        if ($kind = $request->input('kind')) {
            $q->where('kind', $kind);
        }
        if ($result = $request->input('result')) {
            $q->where('result', $result);
        }
        if ($from = $request->input('from')) {
            $q->where('inspected_at', '>=', \Carbon\Carbon::parse($from)->startOfDay());
        }
        if ($to = $request->input('to')) {
            $q->where('inspected_at', '<=', \Carbon\Carbon::parse($to)->endOfDay());
        }
        if ($job = $request->input('business_job_id')) {
            $q->where('business_job_id', $job);
        }
        if ($wo = $request->input('work_order_id')) {
            $q->where('work_order_id', $wo);
        }
        if ($type = $request->input('elevation_type_id')) {
            $q->whereHas('elevation', fn ($e) => $e->where('elevation_type_id', $type));
        }
        if ($request->boolean('self_inspected')) {
            $q->where('self_inspected', true);
        }

        return $q;
    }

    private function sampleRow(ElevationInspectionSample $s): array
    {
        $e = $s->elevation;
        $wo = $e?->workOrder;
        $ship = $e?->relationLoaded('shipments') ? $e->shipments->whereIn('status', ['draft', 'pre_check_done'])->sortBy('ship_date')->first() : null;

        return [
            'sample_id' => $s->id, 'elevation_id' => $s->elevation_id, 'status' => $s->status, 'tag' => $e?->elevation_tag,
            'type' => $e?->elevationType?->name, 'quantity' => $e?->quantity, 'packet' => (bool) $e?->hasPacket(),
            'work_order_id' => $wo?->id, 'work_order' => $wo ? ($wo->businessJob?->job_number ? $wo->businessJob->job_number.'-' : '').$wo->release_token : null,
            'job_name' => $wo?->businessJob?->job_name, 'completed_on' => $e?->date_completed?->toDateString(),
            'revealed_at' => $s->revealed_at?->toIso8601String(), 'rate' => $s->rate,
            'shipment_id' => $ship?->id, 'shipment_number' => $ship?->shipment_number, 'ship_date' => $ship?->ship_date?->toDateString(),
        ];
    }

    private function faiRow(FaiRequirement $r): array
    {
        $e = $r->firstElevation;

        return [
            'requirement_id' => $r->id, 'status' => $r->status, 'program' => $r->program?->label(), 'program_number' => $r->program?->program_number,
            'revision' => $r->program?->revision, 'machine_id' => $r->program?->machine_id, 'machine' => $r->program?->machine?->name,
            'business_job_id' => $r->business_job_id, 'job_number' => $r->businessJob?->job_number, 'job_name' => $r->businessJob?->job_name,
            'elevation_id' => $e?->id, 'tag' => $e?->elevation_tag, 'type' => $e?->elevationType?->name, 'work_order' => $e?->workOrder?->release_token,
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }
}
