<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Starting check sheets, editable on the Quality page. Measurements take the nominal from the drawing at
 * inspection time; the tolerance here is the default (inches). Door / frame lines with a configured packet
 * are checked against the packet's own inspection points, so the Door/Frame lines here are for the rest.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('inspection_criteria')->exists()) {
            return;
        }

        $types = DB::table('fd_elevation_types')->get(['id', 'name', 'aliases']);
        $typeIds = function (array $terms) use ($types): array {
            return $types->filter(function ($t) use ($terms) {
                $names = collect([$t->name])->merge(json_decode((string) $t->aliases, true) ?: [])->map(fn ($s) => mb_strtolower(trim((string) $s)));

                return $names->intersect($terms)->isNotEmpty();
            })->pluck('id')->values()->all();
        };
        $sf = $typeIds(['sf', 'storefront', 'store front']);
        $cw = $typeIds(['cw', 'curtainwall', 'curtain wall']);
        $df = $typeIds(['door', 'frame']);

        // [section, label, input_type, unit, tol±, critical, photo, type ids]
        $fai = [
            ['Material', 'Correct profile / part number', 'pass_fail'],
            ['Material', 'Correct finish / color', 'pass_fail'],
            ['Material', 'Stock length as programmed', 'pass_fail'],
            ['Dimensions', 'Cut length', 'measurement', 'in', 0.0313, true],
            ['Dimensions', 'Miter / cut angle', 'measurement', 'deg', 0.5, true],
            ['Dimensions', 'Notch / cope location', 'measurement', 'in', 0.0313, true],
            ['Dimensions', 'Hole / prep locations', 'measurement', 'in', 0.0313, true],
            ['Machining', 'Burrs removed / deburred', 'pass_fail'],
            ['Machining', 'No tool marks, chips or scratches on finish surfaces', 'pass_fail'],
            ['Machining', 'Correct handing (LH / RH)', 'pass_fail', null, null, true],
            ['Fit', 'Test fit with mating part', 'pass_fail'],
            ['Record', 'Photo of the first part', 'pass_fail', null, null, false, true],
        ];
        $elevation = [
            ['Dimensions', 'Overall width', 'measurement', 'in', 0.0625, true],
            ['Dimensions', 'Overall height', 'measurement', 'in', 0.0625, true],
            ['Dimensions', 'Square (diagonals within tolerance)', 'measurement', 'in', 0.125, true],
            ['Assembly', 'Joints tight, sealed and fastened', 'pass_fail', null, null, true],
            ['Assembly', 'Matches the shop drawing', 'pass_fail', null, null, true],
            ['Finish', 'No finish damage', 'pass_fail'],
            ['Labeling', 'Tagged / labeled with job and elevation', 'pass_fail'],
            ['Storefront', 'Glazing pocket clear and correct', 'pass_fail', null, null, false, false, $sf],
            ['Storefront', 'Setting block / weep prep', 'pass_fail', null, null, false, false, $sf],
            ['Curtain wall', 'Anchors / clips correct and secured', 'pass_fail', null, null, true, false, $cw],
            ['Curtain wall', 'Pressure plate prep', 'pass_fail', null, null, false, false, $cw],
            ['Curtain wall', 'Weep / drainage path open', 'pass_fail', null, null, false, false, $cw],
            ['Door / frame', 'Hardware preps in the right place', 'pass_fail', null, null, true, false, $df],
            ['Door / frame', 'Hinge locations', 'measurement', 'in', 0.0313, true, false, $df],
            ['Door / frame', 'Swing / handing', 'pass_fail', null, null, true, false, $df],
            ['Door / frame', 'Reinforcements installed', 'pass_fail', null, null, false, false, $df],
            ['Record', 'Photo of the finished unit', 'pass_fail', null, null, false, true],
        ];

        $now = now();
        foreach (['fai' => $fai, 'elevation' => $elevation] as $kind => $rows) {
            foreach ($rows as $i => $r) {
                $tol = $r[4] ?? null;
                DB::table('inspection_criteria')->insert([
                    'kind' => $kind, 'section' => $r[0], 'label' => $r[1], 'input_type' => $r[2], 'unit' => $r[3] ?? null,
                    'tol_plus' => $tol, 'tol_minus' => $tol, 'required' => true, 'critical' => $r[5] ?? false,
                    'photo_required' => $r[6] ?? false,
                    'elevation_type_ids' => isset($r[7]) ? json_encode($r[7]) : null,
                    'is_active' => true, 'sort_order' => ($i + 1) * 10, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Seeded rows go with the table.
    }
};
