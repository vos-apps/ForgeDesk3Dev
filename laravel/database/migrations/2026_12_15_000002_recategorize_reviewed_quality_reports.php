<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Recategorises the quality reports found misfiled in the 2026-12-15 review. Missing fasteners and small
 * parts (screws, bolts, shear clips, brackets) are missing accessories; Missing Hardware is door hardware only.
 * Each report changes only if it still has the type it was reviewed with, so a type
 * set by hand since then is kept.
 */
return new class extends Migration
{
    private const ACCESSORIES = 'Missing Accessories (Setting blocks, screws, ect)';

    /** id => [type at review, new type] */
    private const CHANGES = [
        // Missing fasteners (#29, 9 of 19 hinge screws, is already Missing Accessories)
        43 => ['Missing Hardware', self::ACCESSORIES],   // 8 hinge screws, need 12
        44 => ['Missing Hardware', self::ACCESSORIES],   // no hinge screws sent
        52 => ['Missing Hardware', self::ACCESSORIES],   // missing a door header screw, 2 loose
        58 => ['Missing Hardware', self::ACCESSORIES],   // no screws for continuous hinge
        140 => ['Missing Hardware', self::ACCESSORIES],  // missing fab screws for head
        136 => ['Missing Hardware', self::ACCESSORIES],  // bolts missing from brackets
        13 => ['Framing Assembly Issue', self::ACCESSORIES], // one screw missing on E4500 horizontals
        125 => ['Missing Hardware', self::ACCESSORIES],  // missing shear clip (description on page 2 of its PDF)
        // Misfiled
        7 => ['Framing Assembly Issue', 'Missing Vinyl'],                // verticals missing vinyl
        88 => ['Hardware Function Issue', 'Hardware Fitment Issue'],     // crash stop not notched enough
        89 => ['Length/Size Issue', 'Framing Assembly Issue'],           // holes punched in wrong location
        134 => ['Missing Stops', 'Missing Extrusion'],                   // missing 4" cap
        137 => ['Other', 'Framing Assembly Issue'],                      // poor exterior bead, reseal
    ];

    public function up(): void
    {
        foreach (self::CHANGES as $id => [$from, $to]) {
            DB::table('quality_reports')->where('id', $id)->where('problem_type', $from)
                ->update(['problem_type' => $to, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (self::CHANGES as $id => [$from, $to]) {
            DB::table('quality_reports')->where('id', $id)->where('problem_type', $to)->update(['problem_type' => $from]);
        }
    }
};
