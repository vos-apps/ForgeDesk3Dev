<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FabProgram;
use App\Models\FdWoElevation;
use App\Services\Quality\FabProgramService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The CNC programs a line is cut with, recorded by the programmer. Recording a program the job has not run yet
 * opens its first article inspection.
 */
class FabProgramController extends Controller
{
    public function __construct(private FabProgramService $programs) {}

    /** Program numbers for the picker. */
    public function search(Request $request)
    {
        $q = FabProgram::with('machine:id,name')->orderBy('program_number')->orderBy('revision');
        if ($term = trim((string) $request->input('q'))) {
            $q->where('program_number', 'like', '%'.mb_strtoupper($term).'%');
        }

        return response()->json($q->limit(25)->get()->map(fn ($p) => [
            'id' => $p->id, 'program_number' => $p->program_number, 'revision' => $p->revision, 'label' => $p->label(),
            'machine_id' => $p->machine_id, 'machine' => $p->machine?->name,
        ]));
    }

    public function index(int $elevationId)
    {
        $elevation = FdWoElevation::with(['programs.machine:id,name', 'workOrder'])->findOrFail($elevationId);
        $fai = \App\Models\FaiRequirement::where('business_job_id', $elevation->workOrder?->business_job_id)
            ->whereIn('fab_program_id', $elevation->programs->pluck('id'))->get()->keyBy('fab_program_id');

        return response()->json($elevation->programs->map(fn ($p) => [
            'id' => $p->id, 'label' => $p->label(), 'program_number' => $p->program_number, 'revision' => $p->revision,
            'machine' => $p->machine?->name, 'fai_requirement_id' => $fai->get($p->id)?->id, 'fai_status' => $fai->get($p->id)?->status,
        ])->values());
    }

    public function store(Request $request, int $elevationId)
    {
        $data = $request->validate([
            'program_number' => 'required|string|max:80',
            'revision' => 'nullable|string|max:20',
            'machine_id' => 'nullable|integer|exists:machines,id',
        ]);
        try {
            $program = $this->programs->attach(FdWoElevation::with('workOrder')->findOrFail($elevationId), $data['program_number'], $data['revision'] ?? null, $data['machine_id'] ?? null, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->index($elevationId)->setStatusCode(201)->header('X-Program-Id', (string) $program->id);
    }

    public function destroy(int $elevationId, int $programId)
    {
        $this->programs->detach(FdWoElevation::with('workOrder')->findOrFail($elevationId), FabProgram::findOrFail($programId));

        return $this->index($elevationId);
    }
}
