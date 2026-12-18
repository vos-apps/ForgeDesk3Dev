<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BusinessJob;
use App\Models\FdUser;
use App\Models\FdWoElevation;
use App\Models\QualityReport;
use App\Services\ElevationMatcherService;
use App\Services\QualityReportPdfExtractor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Quality-issue reports ingested from uploaded PDFs. store() extracts the
 * form fields and best-guesses the elevation immediately; a manager/admin
 * then reviews, edits, reassigns, and verifies/rejects from the queue.
 */
class QualityReportController extends Controller
{
    /**
     * Flat list of elevations on every work order (open, completed and archived), for the
     * manual elevation picker on upload/edit. Kept lightweight — no stage
     * detail — since it's only used to populate a dropdown. Also returns
     * every active, on-hold or completed business job (not just ones with a tracked
     * elevation) — a large job mid-flight may have no elevations entered
     * yet at all, and it still needs to be pickable so the report can be
     * pinned to the real job with a manually-typed elevation.
     */
    public function elevationOptions()
    {
        $elevations = FdWoElevation::query()
            ->whereHas('workOrder')
            ->with(['workOrder.businessJob'])
            ->orderBy('elevation_tag')
            ->get()
            ->map(fn (FdWoElevation $e) => [
                'id' => $e->id,
                'elevation_tag' => $e->elevation_tag,
                'work_order_id' => $e->work_order_id,
                'work_order_label' => $e->workOrder?->releaseLabel(),
                'work_order_status' => $e->workOrder?->status,
                'work_order_archived' => (bool) $e->workOrder?->archived,
                'business_job_id' => $e->workOrder?->business_job_id,
                'business_job_name' => $e->workOrder?->businessJob?->job_name,
            ])
            ->values();

        $jobs = BusinessJob::query()
            ->whereIn('status', ['active', 'on_hold', 'completed'])
            ->orderBy('job_name')
            ->get(['id', 'job_name'])
            ->map(fn (BusinessJob $j) => ['id' => $j->id, 'job_name' => $j->job_name]);

        return response()->json(['data' => $elevations, 'jobs' => $jobs]);
    }

    public function index(Request $request)
    {
        $reports = $this->filteredQuery($request)->get()->map(fn ($r) => $this->format($r));

        return response()->json(['data' => $reports]);
    }

    public function exportCsv(Request $request)
    {
        $reports = $this->filteredQuery($request)->get();

        $headers = ['Report Date', 'Job', 'Work Order', 'Elevation', 'Replacement Needed', 'Problem Type', 'Reported By', 'Status', 'Verified By', 'Verified At', 'Reviewed By', 'Reviewed At'];

        $rows = $reports->map(fn (QualityReport $r) => [
            $r->report_date?->toDateString(),
            $this->jobNameFor($r),
            $r->workOrder?->releaseLabel(),
            $this->elevationTagFor($r),
            $r->replacement_needed === true ? 'Yes' : ($r->replacement_needed === false ? 'No' : ''),
            $r->problem_type,
            $r->inspector_name,
            $r->status,
            $r->verifier?->name,
            $r->verified_at?->toDateTimeString(),
            $r->reviewer?->name,
            $r->reviewed_at?->toDateTimeString(),
        ]);

        return $this->generateCsv($rows, 'quality-reports', $headers);
    }

    public function exportPdf(Request $request)
    {
        $reports = $this->filteredQuery($request)->get();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdfs.quality-reports', [
            'reports' => $reports,
            'jobNames' => $reports->mapWithKeys(fn ($r) => [$r->id => $this->jobNameFor($r)]),
            'elevationTags' => $reports->mapWithKeys(fn ($r) => [$r->id => $this->elevationTagFor($r)]),
        ]);
        $pdf->setPaper('letter', 'landscape');

        return $pdf->stream('quality-reports-'.now()->format('Y-m-d').'.pdf');
    }

    private function filteredQuery(Request $request)
    {
        $query = QualityReport::with([
            'elevation.elevationType',
            'workOrder.businessJob',
            'businessJob',
            'uploader:id,name',
            'verifier:id,name',
            'reviewer:id,name',
        ]);

        if ($request->filled('status')) {
            $query->whereIn('status', explode(',', $request->input('status')));
        }
        if ($request->filled('elevation_id')) {
            $query->where('elevation_id', $request->input('elevation_id'));
        }
        if ($request->filled('work_order_id')) {
            $query->where('work_order_id', $request->input('work_order_id'));
        }
        if ($request->filled('uploaded_by')) {
            $query->where('uploaded_by', $request->input('uploaded_by'));
        }
        if ($request->filled('verified_by')) {
            $query->where('verified_by', $request->input('verified_by'));
        }
        if ($request->filled('date_from')) {
            $query->where('report_date', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->where('report_date', '<=', $request->input('date_to'));
        }

        return $query->orderByDesc('created_at');
    }

    private function generateCsv($rows, string $filename, array $headers)
    {
        $filename = $filename.'_'.date('Y-m-d_His').'.csv';

        $callback = function () use ($rows, $headers) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $headers);
            foreach ($rows as $row) {
                fputcsv($file, $row);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function show(int $id)
    {
        $report = QualityReport::with([
            'elevation.elevationType',
            'elevation.stages.assignees',
            'workOrder.businessJob',
            'businessJob',
            'uploader:id,name',
            'matchedByUser:id,name',
            'verifier:id,name',
            'reviewer:id,name',
            'files',
        ])->findOrFail($id);

        return response()->json($this->format($report, detailed: true));
    }

    public function store(Request $request, QualityReportPdfExtractor $extractor, ElevationMatcherService $matcher)
    {
        $request->validate([
            'file' => 'required|file|mimes:pdf|max:20480',
            'elevation_id' => 'nullable|integer|exists:fd_wo_elevations,id',
        ]);

        try {
            $file = $request->file('file');

            $report = QualityReport::create([
                'status' => 'pending_review',
                'auto_matched' => false,
                'uploaded_by' => $request->user()?->id,
            ]);

            $safeName = Str::uuid().'.'.strtolower($file->getClientOriginalExtension() ?: 'pdf');
            $path = $file->storeAs("quality_reports/{$report->id}", $safeName, 'local');

            $report->files()->create([
                'original_name' => $file->getClientOriginalName(),
                'file_path' => $path,
                'file_size' => $file->getSize(),
                'file_mime' => $file->getMimeType(),
                'uploaded_by' => $request->user()?->id,
            ]);

            $extracted = $extractor->extract(Storage::disk('local')->path($path));

            $report->update([
                'report_date' => $extracted['report_date'],
                'completed_at' => $extracted['completed_at'],
                'inspector_name' => $extracted['inspector_name'],
                'problem_type' => $extracted['problem_type'],
                'replacement_needed' => $extracted['replacement_needed'],
                'issue_description' => $extracted['issue_description'],
                'elevation_tag_guess' => $extracted['elevation_tag_guess'],
                'job_text_guess' => $extracted['job_text'] ?? null,
                'raw_extracted_text' => $extracted['raw_extracted_text'],
                'extracted_fields' => $extracted,
            ]);

            if ($request->filled('elevation_id')) {
                $report->reassignElevation((int) $request->input('elevation_id'), $request->user()->id);
            } else {
                $this->applyMatch($report, $matcher, $extracted);
            }

            $report->load(['elevation.elevationType', 'elevation.stages.assignees', 'workOrder.businessJob', 'businessJob', 'uploader:id,name', 'files']);

            return response()->json($this->format($report, detailed: true), 201);
        } catch (\Exception $e) {
            Log::error('QualityReportController@store failed', ['message' => $e->getMessage()]);

            return response()->json(['error' => 'Upload failed'], 500);
        }
    }

    public function rematch(int $id, ElevationMatcherService $matcher)
    {
        $report = QualityReport::findOrFail($id);

        $this->applyMatch($report, $matcher, [
            'job_text' => $report->job_text_guess ?? ($report->extracted_fields['job_text'] ?? null),
            'elevation_tag_guess' => $report->elevation_tag_guess,
            'report_date' => $report->report_date?->toDateString(),
        ]);

        $report->load(['elevation.elevationType', 'elevation.stages.assignees', 'workOrder.businessJob', 'businessJob', 'uploader:id,name', 'files']);

        return response()->json($this->format($report, detailed: true));
    }

    /**
     * A match below AUTO_MATCH_CONFIDENCE_THRESHOLD isn't treated as a real
     * job — the report is flagged Pre-Forge instead, keeping the PDF's own
     * parsed job/elevation text (already saved on the report by the caller)
     * as the starting point for manual entry rather than pinning it to a
     * low-confidence guess.
     */
    private function applyMatch(QualityReport $report, ElevationMatcherService $matcher, array $extracted): void
    {
        $match = $matcher->match(
            $extracted['job_text'] ?? null,
            $extracted['elevation_tag_guess'] ?? null,
            $extracted['report_date'] ?? null,
        );

        $isPreForge = $match['confidence'] === null || $match['confidence'] < QualityReport::AUTO_MATCH_CONFIDENCE_THRESHOLD;

        $report->update([
            'elevation_id' => $isPreForge ? null : $match['elevation_id'],
            'work_order_id' => $isPreForge ? null : $match['work_order_id'],
            'is_pre_forge' => $isPreForge,
            'match_confidence' => $match['confidence'],
            'match_candidates' => $match['candidates'],
            'auto_matched' => true,
            'matched_by_user_id' => null,
        ]);
    }

    public function update(Request $request, int $id)
    {
        $report = QualityReport::findOrFail($id);

        $data = $request->validate([
            'elevation_id' => 'nullable|integer|exists:fd_wo_elevations,id',
            'business_job_id' => 'sometimes|nullable|integer|exists:business_jobs,id',
            'is_pre_forge' => 'sometimes|boolean',
            'elevation_tag_guess' => 'sometimes|nullable|string|max:255',
            'job_text_guess' => 'sometimes|nullable|string|max:255',
            'pre_forge_completed_date' => 'sometimes|nullable|date',
            'report_date' => 'nullable|date',
            'completed_at' => 'nullable|date',
            'inspector_name' => 'nullable|string|max:255',
            'problem_type' => ['nullable', 'string', \Illuminate\Validation\Rule::in(QualityReport::PROBLEM_TYPES)],
            'replacement_needed' => 'nullable|boolean',
            'issue_description' => 'nullable|string',
        ]);

        if ($request->boolean('is_pre_forge')) {
            // Manually flagged Pre-Forge (or kept as such) — no real elevation applies.
            $report->update([
                'elevation_id' => null,
                'work_order_id' => null,
                'business_job_id' => null,
                'is_pre_forge' => true,
                'auto_matched' => false,
                'matched_by_user_id' => $request->user()->id,
            ]);
        } elseif ($request->has('elevation_id')) {
            if ($request->filled('elevation_id')) {
                if ((int) $request->input('elevation_id') !== $report->elevation_id) {
                    $report->reassignElevation((int) $request->input('elevation_id'), $request->user()->id);
                }
                // A real elevation makes the direct job link redundant (job is read via elevation -> work order).
                $report->update(['is_pre_forge' => false, 'business_job_id' => null]);
            } else {
                // No real elevation — a real, tracked job may still be pinned directly
                // (a large job mid-flight, not yet broken into elevations); elevation_tag_guess
                // carries the manually-typed elevation text for it (see qr-d-elevation-text-guess).
                if ($report->elevation_id !== null || $report->is_pre_forge) {
                    $report->update([
                        'elevation_id' => null,
                        'work_order_id' => null,
                        'auto_matched' => false,
                        'matched_by_user_id' => $request->user()->id,
                    ]);
                }
                $report->update([
                    'business_job_id' => $data['business_job_id'] ?? null,
                    'is_pre_forge' => false,
                ]);
            }
        }

        $report->update(array_diff_key($data, ['elevation_id' => null, 'business_job_id' => null, 'is_pre_forge' => null]));

        $report->load(['elevation.elevationType', 'elevation.stages.assignees', 'workOrder.businessJob', 'businessJob', 'uploader:id,name', 'files']);

        return response()->json($this->format($report, detailed: true));
    }

    public function verify(Request $request, int $id)
    {
        $report = QualityReport::findOrFail($id);

        if ($report->status !== 'pending_review') {
            return response()->json(['error' => 'Only a pending report can be verified.'], 422);
        }

        $report->verify($request->user()->id);

        return response()->json($this->format($report->fresh(), detailed: true));
    }

    public function reject(Request $request, int $id)
    {
        $report = QualityReport::findOrFail($id);

        if ($report->status !== 'pending_review') {
            return response()->json(['error' => 'Only a pending report can be rejected.'], 422);
        }

        $data = $request->validate(['reason' => 'nullable|string']);
        $report->reject($request->user()->id, $data['reason'] ?? null);

        return response()->json($this->format($report->fresh(), detailed: true));
    }

    public function review(Request $request, int $id)
    {
        $report = QualityReport::findOrFail($id);

        if ($report->status !== 'verified') {
            return response()->json(['error' => 'Only a verified report can be marked reviewed.'], 422);
        }

        $report->review($request->user()->id);

        return response()->json($this->format($report->fresh(), detailed: true));
    }

    public function destroy(int $id)
    {
        $report = QualityReport::with('files')->findOrFail($id);

        if (in_array($report->status, ['verified', 'reviewed'], true)) {
            return response()->json(['error' => 'A verified or reviewed report cannot be deleted.'], 422);
        }

        foreach ($report->files as $file) {
            Storage::disk('local')->delete($file->file_path);
        }
        $report->delete();

        return response()->json(['deleted' => $id]);
    }

    public function downloadFile(int $id, int $fileId)
    {
        $report = QualityReport::findOrFail($id);
        $file = $report->files()->findOrFail($fileId);

        if (! Storage::disk('local')->exists($file->file_path)) {
            return response()->json(['error' => 'File not found'], 404);
        }

        return Storage::disk('local')->download($file->file_path, $file->original_name);
    }

    /** Same file as downloadFile(), but served inline for the in-app PDF viewer instead of forcing a download. */
    public function viewFile(int $id, int $fileId)
    {
        $report = QualityReport::findOrFail($id);
        $file = $report->files()->findOrFail($fileId);

        if (! Storage::disk('local')->exists($file->file_path)) {
            return response()->json(['error' => 'File not found'], 404);
        }

        return response()->file(Storage::disk('local')->path($file->file_path), [
            'Content-Type' => $file->file_mime ?: 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.addslashes($file->original_name).'"',
        ]);
    }

    private function format(QualityReport $r, bool $detailed = false): array
    {
        $data = [
            'id' => $r->id,
            'status' => $r->status,
            'elevation_id' => $r->elevation_id,
            'is_pre_forge' => $r->is_pre_forge,
            'elevation_tag' => $this->elevationTagFor($r),
            'elevation_type' => $r->elevation?->elevationType?->name,
            'work_order_id' => $r->work_order_id,
            'work_order_label' => $r->workOrder?->releaseLabel(),
            'business_job_id' => $r->workOrder?->business_job_id ?? $r->business_job_id,
            'business_job_name' => $this->jobNameFor($r),
            'report_date' => $r->report_date?->toDateString(),
            'pre_forge_completed_date' => $r->pre_forge_completed_date?->toDateString(),
            'completed_at' => $r->completed_at?->toIso8601String(),
            'inspector_name' => $r->inspector_name,
            'problem_type' => $r->problem_type,
            'replacement_needed' => $r->replacement_needed,
            'issue_description' => $r->issue_description,
            'elevation_tag_guess' => $r->elevation_tag_guess,
            'job_text_guess' => $r->job_text_guess,
            'auto_matched' => $r->auto_matched,
            'match_confidence' => $r->match_confidence,
            'uploaded_by_name' => $r->uploader?->name,
            'verified_by_name' => $r->verifier?->name,
            'verified_at' => $r->verified_at?->toIso8601String(),
            'reviewed_by_name' => $r->reviewer?->name,
            'reviewed_at' => $r->reviewed_at?->toIso8601String(),
            'rejected_reason' => $r->rejected_reason,
            'created_at' => $r->created_at->toIso8601String(),
        ];

        if ($detailed) {
            $data['raw_extracted_text'] = $r->raw_extracted_text;
            $data['extracted_fields'] = $r->extracted_fields;
            $data['match_candidates'] = $r->match_candidates;
            $data['employee_initials'] = $this->employeeInitials($r->elevation);
            $data['files'] = $r->files->map(fn ($f) => [
                'id' => $f->id,
                'original_name' => $f->original_name,
                'file_size' => $f->file_size,
                'file_mime' => $f->file_mime,
                'download_url' => "/api/v1/quality-reports/{$r->id}/files/{$f->id}/download",
            ]);
        }

        return $data;
    }

    /**
     * Every fd_user who touched the elevation (completed it, was assigned to
     * a stage, or completed a stage) — a single set of initials if it's one
     * person throughout, otherwise "Mixed" since attributing the issue to
     * any one of them would be misleading.
     */
    /** Real elevation tag when matched, else the reference text kept from ingestion/import (never blank for a historical, unmatched report). */
    private function elevationTagFor(QualityReport $r): ?string
    {
        return $r->elevation?->elevation_tag ?? $r->elevation_tag_guess;
    }

    /** Real business job name when matched via elevation, else a directly-linked job (real job, no tracked elevation yet), else the reference job text kept from ingestion/import. */
    private function jobNameFor(QualityReport $r): ?string
    {
        return $r->workOrder?->businessJob?->job_name
            ?? $r->businessJob?->job_name
            ?? $r->job_text_guess
            ?? ($r->extracted_fields['job_text'] ?? null);
    }

    private function employeeInitials(?FdWoElevation $elevation): ?string
    {
        if (! $elevation) {
            return null;
        }

        $userIds = collect([$elevation->completed_by_id]);
        foreach ($elevation->stages as $stage) {
            $userIds->push($stage->completed_by_id);
            $userIds = $userIds->merge($stage->assignees->pluck('id'));
        }

        $ids = $userIds->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return null;
        }
        if ($ids->count() === 1) {
            return FdUser::find($ids->first())?->initials;
        }

        return 'Mixed';
    }
}
