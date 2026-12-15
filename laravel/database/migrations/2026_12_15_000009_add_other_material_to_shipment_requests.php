<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Other" material on a shipping request: something that isn't one of the shipment types, described in the notes.
 * A live hotfix (2026-12-15) recorded it as a "[Material: Other] " prefix on the notes; those become the flag.
 */
return new class extends Migration
{
    private const PREFIX = '[Material: Other] ';

    public function up(): void
    {
        Schema::table('shipment_requests', function (Blueprint $t) {
            $t->boolean('other_material')->default(false);
        });

        DB::table('shipment_requests')->where('notes', 'like', self::PREFIX.'%')->get(['id', 'notes'])
            ->each(fn ($r) => DB::table('shipment_requests')->where('id', $r->id)
                ->update(['other_material' => true, 'notes' => substr($r->notes, strlen(self::PREFIX))]));
    }

    public function down(): void
    {
        DB::table('shipment_requests')->where('other_material', true)->get(['id', 'notes'])
            ->each(fn ($r) => DB::table('shipment_requests')->where('id', $r->id)->update(['notes' => self::PREFIX.$r->notes]));

        Schema::table('shipment_requests', function (Blueprint $t) {
            $t->dropColumn('other_material');
        });
    }
};
