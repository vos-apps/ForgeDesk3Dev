<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tubelite + Kawneer support. Frame systems are tagged with a manufacturer and a duty, item backers are kept per
 * manufacturer, and an opening can choose whose backers it uses. Duty is stored with the existing series values
 * (Standard / Thermal / Monumental, where Monumental is Heavy Duty). Existing rows are all Tubelite / Standard;
 * non-Tubelite frame systems are re-tagged in Configurator Admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configurator_frame_systems', function (Blueprint $t) {
            $t->string('manufacturer', 40)->default('Tubelite');
            $t->string('duty', 20)->default('Standard');
        });
        Schema::table('configurator_hwlib_backers', fn (Blueprint $t) => $t->string('manufacturer', 40)->default('Tubelite'));
        Schema::table('configurator_hwlib_item_backers', fn (Blueprint $t) => $t->string('manufacturer', 40)->default('Tubelite'));
        Schema::table('door_frame_opening_specs', function (Blueprint $t) {
            // `manufacturer` only applies to openings with no frame (otherwise the frame system decides);
            // a null `backer_manufacturer` means "same as the opening's manufacturer".
            $t->string('manufacturer', 40)->nullable();
            $t->string('backer_manufacturer', 40)->nullable();
        });
        Schema::table('configurator_hwlib_links', fn (Blueprint $t) => $t->string('backer_manufacturer', 40)->nullable());
    }

    public function down(): void
    {
        Schema::table('configurator_frame_systems', fn (Blueprint $t) => $t->dropColumn(['manufacturer', 'duty']));
        Schema::table('configurator_hwlib_backers', fn (Blueprint $t) => $t->dropColumn('manufacturer'));
        Schema::table('configurator_hwlib_item_backers', fn (Blueprint $t) => $t->dropColumn('manufacturer'));
        Schema::table('door_frame_opening_specs', fn (Blueprint $t) => $t->dropColumn(['manufacturer', 'backer_manufacturer']));
        Schema::table('configurator_hwlib_links', fn (Blueprint $t) => $t->dropColumn('backer_manufacturer'));
    }
};
