<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configurator_hwlib_item_backers', function (Blueprint $table) {
            // Frame parts (by name) this backer interrupts, and the prep value (e.g. PANIC_CL_AFF) it is centered on.
            $table->json('cuts_into')->nullable();
            $table->string('centered_on', 100)->nullable();
        });
        Schema::table('configurator_hwlib_items', function (Blueprint $table) {
            // Hardware category ids whose standard strike isn't needed when this strike is on the opening.
            $table->json('replaces_strike_for')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('configurator_hwlib_item_backers', fn (Blueprint $table) => $table->dropColumn(['cuts_into', 'centered_on']));
        Schema::table('configurator_hwlib_items', fn (Blueprint $table) => $table->dropColumn('replaces_strike_for'));
    }
};
