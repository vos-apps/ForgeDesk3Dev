<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configurator_frame_profiles', function (Blueprint $t) {
            // 'hinge': singles get it under its own name, pairs get it twice as LH and RH. 'lock': singles only.
            $t->string('jamb_side', 10)->nullable();
            // Cut lengths that replace `formula`: {"threshold": [...], "transom": [...], "transom_threshold": [...]}
            $t->json('formula_variants')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('configurator_frame_profiles', fn (Blueprint $t) => $t->dropColumn(['jamb_side', 'formula_variants']));
    }
};
