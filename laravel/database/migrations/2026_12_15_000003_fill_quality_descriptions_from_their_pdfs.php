<?php

use App\Services\QualityReportPdfExtractor;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Reports imported from a PDF whose description was on a page with photos came in with no description: the
 * parser threw that page's text away (fixed in QualityReportPdfExtractor::quietly()). This reads the description
 * from each such report's stored PDF again. Only empty descriptions are filled; nothing typed in is replaced,
 * and a PDF that's missing or unreadable is skipped.
 */
return new class extends Migration
{
    public function up(): void
    {
        $extractor = app(QualityReportPdfExtractor::class);
        $reports = DB::table('quality_reports')
            ->where(fn ($q) => $q->whereNull('issue_description')->orWhere('issue_description', ''))
            ->pluck('id');

        foreach ($reports as $id) {
            $file = DB::table('quality_report_files')->where('quality_report_id', $id)->orderBy('id')->first();
            if (! $file || ! Storage::disk('local')->exists($file->file_path)) {
                continue;
            }
            try {
                $description = $extractor->extract(Storage::disk('local')->path($file->file_path))['issue_description'] ?? null;
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            if ($description) {
                DB::table('quality_reports')->where('id', $id)->update(['issue_description' => $description, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void {}
};
