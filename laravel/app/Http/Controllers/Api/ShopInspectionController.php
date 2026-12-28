<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ElevationInspectionSample;
use App\Models\FaiRequirement;
use App\Models\FdUser;
use App\Models\FdWoElevation;
use App\Services\KioskToken;
use App\Services\Quality\FabProgramService;
use App\Services\Quality\QcCompletionGuard;
use App\Services\Quality\QualityInspectionService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * QC and first article inspections on the shop floor display. Recording needs the PIN-signed-in fab user's
 * kiosk token. Which lines were picked for QC is listed only to admin fab users (as a QC step on each line);
 * everyone else meets a picked line when they go to complete it, and is asked to inspect it then
 * (QcCompletionGuard). First articles are open to every fab user. An inspector who worked on the line may
 * still inspect it, but it is flagged as a self-inspection and shows on the compliance report.
 */
class ShopInspectionController extends Controller
{
    public function __construct(private QualityInspectionService $inspections, private FabProgramService $programs) {}

    /** Picked lines that are now finished, and open first articles. Picked lines stay hidden until complete. */
    public function due(Request $request)
    {
        $admin = $this->kioskAdmin($request) !== null;
        $elevations = ! $admin ? collect() : ElevationInspectionSample::due()
            ->with(['elevation.elevationType:id,name', 'elevation.workOrder.businessJob:id,job_number,job_name'])
            ->orderBy('revealed_at')->get()
            ->filter(fn ($s) => $s->elevation)
            ->map(fn ($s) => [
                'elevation_id' => $s->elevation_id, 'status' => $s->status, 'tag' => $s->elevation->elevation_tag,
                'type' => $s->elevation->elevationType?->name, 'quantity' => $s->elevation->quantity, 'packet' => $s->elevation->hasPacket(),
                'job_number' => $s->elevation->workOrder?->businessJob?->job_number, 'job_name' => $s->elevation->workOrder?->businessJob?->job_name,
                'work_order' => $s->elevation->workOrder?->release_token, 'completed_on' => $s->elevation->date_completed?->toDateString(),
            ])->values();

        $fai = FaiRequirement::whereIn('status', FaiRequirement::OPEN)
            ->with(['program.machine:id,name', 'businessJob:id,job_number,job_name', 'firstElevation.workOrder'])
            ->orderBy('created_at')->get()
            ->map(fn ($r) => [
                'requirement_id' => $r->id, 'status' => $r->status, 'program' => $r->program?->label(), 'machine_id' => $r->program?->machine_id,
                'machine' => $r->program?->machine?->name, 'job_number' => $r->businessJob?->job_number, 'job_name' => $r->businessJob?->job_name,
                'elevation_id' => $r->first_elevation_id, 'tag' => $r->firstElevation?->elevation_tag, 'work_order' => $r->firstElevation?->workOrder?->release_token,
            ])->values();

        // For the admin's QC step on each line: every open pick on live work, finished or not.
        $picked = ! $admin ? [] : ElevationInspectionSample::open()->whereNotNull('elevation_id')
            ->get(['elevation_id', 'status', 'revealed_at'])
            ->map(fn ($s) => ['elevation_id' => $s->elevation_id, 'status' => $s->status, 'complete' => $s->revealed_at !== null])->values();

        return response()->json(['elevations' => $elevations, 'fai' => $fai, 'picked' => $picked, 'qc_visible' => $admin]);
    }

    public function elevationChecklist(Request $request, int $id)
    {
        $fabUser = $this->kioskUser($request);
        if (! $fabUser) {
            return $this->signInRequired();
        }
        $elevation = FdWoElevation::with(['elevationType:id,name', 'workOrder.businessJob:id,job_number,job_name'])->findOrFail($id);
        $sample = ElevationInspectionSample::where('elevation_id', $id)->first();
        if (! QcCompletionGuard::mayInspect($sample, $fabUser->role === 'admin')) {
            return $this->notWaiting();
        }
        try {
            $sheet = $this->inspections->elevationChecklist($elevation);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'target' => [
                'elevation_id' => $elevation->id, 'tag' => $elevation->elevation_tag, 'type' => $elevation->elevationType?->name,
                'quantity' => $elevation->quantity, 'job_number' => $elevation->workOrder?->businessJob?->job_number,
                'job_name' => $elevation->workOrder?->businessJob?->job_name, 'work_order' => $elevation->workOrder?->release_token,
                'status' => $sample->status,
            ],
            ...$sheet,
        ]);
    }

    public function recordElevation(Request $request, int $id)
    {
        $fabUser = $this->kioskUser($request);
        if (! $fabUser) {
            return $this->signInRequired();
        }
        if (! QcCompletionGuard::mayInspect(ElevationInspectionSample::where('elevation_id', $id)->first(), $fabUser->role === 'admin')) {
            return $this->notWaiting();
        }
        [$answers, $photos, $meta] = QualityInspectionController::submission($request);
        try {
            $i = $this->inspections->recordElevation(FdWoElevation::findOrFail($id), $answers, $photos, $meta, $fabUser, null);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['id' => $i->id, 'result' => $i->result, 'self_inspected' => $i->self_inspected], 201);
    }

    /** Whether the signed-in fab user worked on the line, so the kiosk can suggest someone else inspects it. */
    public function selfCheck(Request $request, int $id)
    {
        $fabUser = $this->kioskUser($request);

        return response()->json(['worked_on' => $fabUser ? $this->inspections->workedOn(FdWoElevation::findOrFail($id), $fabUser) : false]);
    }

    public function faiChecklist(int $id)
    {
        $r = FaiRequirement::with(['program.machine:id,name', 'businessJob:id,job_number,job_name', 'firstElevation.workOrder'])->findOrFail($id);
        if (! $r->isOpen()) {
            return response()->json(['message' => 'This first article inspection is not open.'], 422);
        }

        return response()->json([
            'target' => [
                'requirement_id' => $r->id, 'program' => $r->program?->label(), 'machine_id' => $r->program?->machine_id, 'machine' => $r->program?->machine?->name,
                'job_number' => $r->businessJob?->job_number, 'job_name' => $r->businessJob?->job_name, 'elevation_id' => $r->first_elevation_id,
                'tag' => $r->firstElevation?->elevation_tag, 'work_order' => $r->firstElevation?->workOrder?->release_token, 'status' => $r->status,
            ],
            'source' => 'checklist',
            'items' => $this->inspections->faiChecklist(),
            'machines' => \App\Models\Machine::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function recordFai(Request $request, int $id)
    {
        $fabUser = $this->kioskUser($request);
        if (! $fabUser) {
            return $this->signInRequired();
        }
        [$answers, $photos, $meta] = QualityInspectionController::submission($request);
        try {
            $i = $this->inspections->recordFai(FaiRequirement::findOrFail($id), $answers, $photos, $meta, $fabUser, null);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['id' => $i->id, 'result' => $i->result], 201);
    }

    private function kioskUser(Request $request): ?FdUser
    {
        $user = FdUser::where('active', true)->find((int) $request->input('fab_user_id'));

        return $user && KioskToken::verify($request->header('X-Kiosk-Token'), $user) ? $user : null;
    }

    /** The signed-in fab user when they are an admin (read from fab_user_id plus the kiosk token header). */
    private function kioskAdmin(Request $request): ?FdUser
    {
        $user = $this->kioskUser($request);

        return $user?->role === 'admin' ? $user : null;
    }

    private function notWaiting()
    {
        return response()->json(['message' => 'This line is not waiting for a QC inspection.'], 422);
    }

    private function signInRequired()
    {
        return response()->json(['message' => 'Sign in with your PIN to record inspections.', 'code' => 'kiosk_sign_in'], 401);
    }
}
