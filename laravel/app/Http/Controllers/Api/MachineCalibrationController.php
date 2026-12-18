<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MachineCalibration;
use App\Models\MachineCalibrationRun;
use App\Models\MaintenanceTask;
use App\Support\Dimension;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Scheduled machine calibrations and their measured dimensions. */
class MachineCalibrationController extends Controller
{
    /** "48.375", "48 3/8", "3/8" or "-0.5". */
    private const DIMENSION = 'regex:#^(-?\d{0,6}\.?\d+|\d{1,6}\.|(\d{1,6}\s+)?\d{1,3}/[1-9]\d{0,2})$#';

    public function index()
    {
        return response()->json([
            // Machines are soft deleted; their calibrations go out of sight with them.
            'calibrations' => MachineCalibration::whereHas('machine')->with(['machine:id,name', 'latestRun.readings', 'latestRun.performer:id,name'])
                ->withCount('runs')->get()
                ->sortBy(fn ($c) => [$c->next_due_date ?? '9999', $c->name])->values(),
        ]);
    }

    public function show(MachineCalibration $calibration)
    {
        $calibration->load(['machine:id,name', 'latestRun']);

        return response()->json(['calibration' => $calibration->toArray() + [
            'runs' => $calibration->runs()->with(['readings', 'performer:id,name'])->orderBy('performed_on')->orderBy('id')->get(),
        ]]);
    }

    public function store(Request $request)
    {
        $calibration = MachineCalibration::create($this->validated($request));

        return response()->json(['calibration' => $calibration->load('machine:id,name')], 201);
    }

    public function update(Request $request, MachineCalibration $calibration)
    {
        $calibration->update($this->validated($request));

        return response()->json(['calibration' => $calibration->load('machine:id,name')]);
    }

    /** Takes its history with it, so a calibration that has been done is paused instead. */
    public function destroy(MachineCalibration $calibration)
    {
        if ($calibration->runs()->exists()) {
            return response()->json(['message' => 'This calibration has recorded results. Pause it instead, so they are kept.'], 422);
        }
        $calibration->delete();

        return response()->json(['message' => 'Calibration deleted']);
    }

    public function storeRun(Request $request, MachineCalibration $calibration)
    {
        return response()->json(['run' => $this->saveRun($request, new MachineCalibrationRun(['calibration_id' => $calibration->id, 'performed_by' => $request->user()->id]))], 201);
    }

    public function updateRun(Request $request, MachineCalibration $calibration, int $runId)
    {
        return response()->json(['run' => $this->saveRun($request, $calibration->runs()->findOrFail($runId))]);
    }

    public function destroyRun(MachineCalibration $calibration, int $runId)
    {
        $calibration->runs()->findOrFail($runId)->delete();

        return response()->json(['message' => 'Result deleted']);
    }

    private function saveRun(Request $request, MachineCalibrationRun $run): MachineCalibrationRun
    {
        $data = $request->validate([
            // Tomorrow in UTC is still today at the shop, never the other way round.
            'performed_on' => 'required|date_format:Y-m-d|before_or_equal:today',
            'performed_by' => 'nullable|integer|exists:users,id',
            'notes' => 'nullable|string|max:5000',
            'readings' => 'required|array|min:1|max:100',
            'readings.*.label' => 'required|string|max:120',
            'readings.*.expected' => ['required', self::DIMENSION],
            'readings.*.actual' => ['required', self::DIMENSION],
            'readings.*.tolerance' => ['nullable', self::DIMENSION],
        ], $this->messages(), ['performed_on' => 'date']);

        return DB::transaction(function () use ($run, $data) {
            $run->fill(['performed_on' => $data['performed_on'], 'notes' => $data['notes'] ?? null]);
            if (! empty($data['performed_by'])) {
                $run->performed_by = $data['performed_by'];
            }
            $run->save();
            $run->readings()->delete();
            $run->readings()->createMany(array_map($this->dimensions(...), $data['readings']));

            return $run->load(['readings', 'performer:id,name']);
        });
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'machine_id' => ['required', 'integer', Rule::exists('machines', 'id')->whereNull('deleted_at')],
            'name' => 'required|string|max:255',
            'instructions' => 'nullable|string|max:5000',
            'interval_count' => 'required|integer|min:1|max:365',
            'interval_unit' => ['required', Rule::in(MaintenanceTask::UNITS)],
            'start_date' => 'required|date_format:Y-m-d',
            'unit' => ['required', Rule::in(MachineCalibration::UNITS)],
            'active' => 'boolean',
            'points' => 'required|array|min:1|max:100',
            'points.*.label' => 'required|string|max:120|distinct:ignore_case',
            'points.*.expected' => ['required', self::DIMENSION],
            'points.*.tolerance' => ['nullable', self::DIMENSION],
        ], $this->messages() + ['points.*.label.distinct' => 'Each dimension needs its own name.']);
        $data['points'] = array_map($this->dimensions(...), array_values($data['points']));

        return $data;
    }

    /** Typed dimensions ("48 3/8") to numbers; a tolerance is a distance either way, so never negative. */
    private function dimensions(array $row): array
    {
        $out = ['label' => trim($row['label'])];
        foreach (['expected', 'actual'] as $key) {
            if (isset($row[$key])) {
                $out[$key] = round(Dimension::parse((string) $row[$key]), 4);
            }
        }
        $out['tolerance'] = isset($row['tolerance']) && $row['tolerance'] !== '' ? abs(round(Dimension::parse((string) $row['tolerance']), 4)) : null;

        return $out;
    }

    private function messages(): array
    {
        return [
            '*.*.*.regex' => 'Enter dimensions as a number or a fraction, like 48.375 or 48 3/8.',
            '*.*.expected.required' => 'Every dimension needs an expected value.',
            '*.*.actual.required' => 'Every dimension needs an actual value.',
            '*.*.label.required' => 'Every dimension needs a name.',
            'points.required' => 'Add at least one dimension to check.',
            'performed_on.before_or_equal' => 'The date can\'t be in the future.',
        ];
    }
}
