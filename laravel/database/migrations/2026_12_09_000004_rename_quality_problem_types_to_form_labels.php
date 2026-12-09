<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Problem types follow the paper form's wording, which the PDF import reads verbatim ("Fitment Issue", not
 * "Hardware Fitment Issue"), so picked and imported reports land in the same category.
 */
return new class extends Migration
{
    private const RENAMES = [
        'Hardware Fitment Issue' => 'Fitment Issue',
        'Missing Accessories' => 'Missing Accessories (Setting blocks, screws, ect)',
    ];

    public function up(): void
    {
        foreach (self::RENAMES as $old => $new) {
            DB::table('quality_reports')->where('problem_type', $old)->update(['problem_type' => $new]);
        }
    }

    public function down(): void
    {
        foreach (self::RENAMES as $old => $new) {
            DB::table('quality_reports')->where('problem_type', $new)->update(['problem_type' => $old]);
        }
    }
};
