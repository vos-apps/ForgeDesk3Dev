<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A frame system has one manufacturer, but each of its series has its own duty. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configurator_frame_series', fn (Blueprint $t) => $t->string('duty', 20)->default('Standard'));
        DB::statement('UPDATE configurator_frame_series SET duty = (SELECT duty FROM configurator_frame_systems WHERE configurator_frame_systems.id = configurator_frame_series.frame_system_id)');
        Schema::table('configurator_frame_systems', fn (Blueprint $t) => $t->dropColumn('duty'));
    }

    /** A system can't hold its series' differing duties, so it comes back as Standard. */
    public function down(): void
    {
        Schema::table('configurator_frame_systems', fn (Blueprint $t) => $t->string('duty', 20)->default('Standard'));
        Schema::table('configurator_frame_series', fn (Blueprint $t) => $t->dropColumn('duty'));
    }
};
