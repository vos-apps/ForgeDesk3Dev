<?php

namespace App\Services\Quality;

use App\Models\FabProgram;
use App\Models\FaiRequirement;
use App\Models\FdWoElevation;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * CNC programs and the first article inspections they owe. A program is reusable across jobs; the first time
 * it runs on a job its first part is inspected (one FaiRequirement per program per job). The gate is soft: an
 * open FAI is flagged on the line and on the compliance report, it does not stop the CNC step.
 */
class FabProgramService
{
    /** Record that a line is cut with a program (created on first use), and open the job's FAI if it has none. */
    public function attach(FdWoElevation $elevation, string $number, ?string $revision, ?int $machineId, ?User $user): FabProgram
    {
        $number = FabProgram::normalizeNumber($number);
        $revision = mb_strtoupper(trim((string) $revision));
        if ($number === '') {
            throw new RuntimeException('Enter the program number.');
        }
        $jobId = $elevation->workOrder?->business_job_id;
        if (! $jobId) {
            throw new RuntimeException('This line has no job, so its first article cannot be tracked.');
        }

        return DB::transaction(function () use ($elevation, $number, $revision, $machineId, $user, $jobId) {
            $program = FabProgram::firstOrCreate(
                ['program_number' => $number, 'revision' => $revision],
                ['machine_id' => $machineId, 'created_by_user_id' => $user?->id],
            );
            if ($machineId && ! $program->machine_id) {
                $program->update(['machine_id' => $machineId]);
            }
            $elevation->programs()->syncWithoutDetaching([$program->id => ['recorded_by_user_id' => $user?->id]]);
            FaiRequirement::firstOrCreate(
                ['fab_program_id' => $program->id, 'business_job_id' => $jobId],
                ['first_elevation_id' => $elevation->id, 'status' => 'required'],
            );

            return $program;
        });
    }

    /**
     * Take a program off a line (entered by mistake). Its FAI on the job goes too when nothing else on the job
     * uses it and nobody has inspected or waived it yet.
     */
    public function detach(FdWoElevation $elevation, FabProgram $program): void
    {
        DB::transaction(function () use ($elevation, $program) {
            $elevation->programs()->detach($program->id);
            $jobId = $elevation->workOrder?->business_job_id;
            if (! $jobId) {
                return;
            }
            $stillUsed = DB::table('elevation_programs as ep')->join('fd_wo_elevations as e', 'e.id', '=', 'ep.elevation_id')
                ->join('fd_work_orders as w', 'w.id', '=', 'e.work_order_id')
                ->where('ep.fab_program_id', $program->id)->where('w.business_job_id', $jobId)->exists();
            if ($stillUsed) {
                return;
            }
            FaiRequirement::where('fab_program_id', $program->id)->where('business_job_id', $jobId)->where('status', 'required')
                ->whereDoesntHave('inspections')->delete();
        });
    }

    public function waive(FaiRequirement $requirement, User $user, string $reason): FaiRequirement
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new RuntimeException('Give a reason for waiving the first article inspection.');
        }
        if (! $requirement->isOpen()) {
            throw new RuntimeException('This first article inspection is not open.');
        }
        $requirement->update(['status' => 'waived', 'waived_by_user_id' => $user->id, 'waive_reason' => mb_substr($reason, 0, 2000), 'waived_at' => now()]);

        return $requirement;
    }

    /**
     * Open FAIs for these lines, keyed by elevation id: what the floor sees as "FAI pending" on a line.
     *
     * @return Collection<int, list<array{requirement_id: int, program: string, status: string}>>
     */
    public function pendingFor(Collection $elevationIds): Collection
    {
        if ($elevationIds->isEmpty()) {
            return collect();
        }

        return DB::table('elevation_programs as ep')
            ->join('fd_wo_elevations as e', 'e.id', '=', 'ep.elevation_id')
            ->join('fd_work_orders as w', 'w.id', '=', 'e.work_order_id')
            ->join('fab_programs as p', 'p.id', '=', 'ep.fab_program_id')
            ->join('fai_requirements as r', fn ($j) => $j->on('r.fab_program_id', '=', 'ep.fab_program_id')->on('r.business_job_id', '=', 'w.business_job_id'))
            ->whereIn('ep.elevation_id', $elevationIds->all())
            ->whereIn('r.status', FaiRequirement::OPEN)
            ->get(['ep.elevation_id', 'r.id as requirement_id', 'p.program_number', 'p.revision', 'r.status'])
            ->groupBy('elevation_id')
            ->map(fn ($rows) => $rows->map(fn ($r) => [
                'requirement_id' => (int) $r->requirement_id,
                'program' => $r->program_number.($r->revision !== '' ? " rev {$r->revision}" : ''),
                'status' => $r->status,
            ])->values()->all());
    }
}
