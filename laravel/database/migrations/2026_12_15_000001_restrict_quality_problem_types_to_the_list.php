<?php

use App\Models\QualityReport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every report's problem type becomes one of QualityReport::PROBLEM_TYPES. "Fitment Issue" (the paper form's
 * wording) becomes "Hardware Fitment Issue". A type that isn't on the list becomes "Other", and its old label is
 * kept at the start of the description, e.g. "[Problem type: Workmanship] …".
 */
return new class extends Migration
{
    public function up(): void
    {
        $types = DB::table('quality_reports')->whereNotNull('problem_type')->distinct()->pluck('problem_type');

        foreach ($types as $old) {
            $new = QualityReport::normalizeProblemType($old);
            if ($new === $old) {
                continue;
            }
            $rows = DB::table('quality_reports')->where('problem_type', $old);
            if ($new === 'Other' && trim($old) !== '') {
                $label = '[Problem type: '.trim($old).']';
                foreach ((clone $rows)->get(['id', 'issue_description']) as $r) {
                    DB::table('quality_reports')->where('id', $r->id)->update([
                        'issue_description' => trim($label.' '.($r->issue_description ?? '')),
                    ]);
                }
            }
            $rows->update(['problem_type' => $new]);
        }
    }

    /** The old labels are not restored (the ones turned into "Other" are still in the description). */
    public function down(): void {}
};
