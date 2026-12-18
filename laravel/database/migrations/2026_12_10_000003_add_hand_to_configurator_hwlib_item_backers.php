<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configurator_hwlib_item_backers', function (Blueprint $table) {
            // Handed backers (shims): L = LH / RHR doors, R = RH / LHR doors, null = any hand.
            $table->string('hand', 1)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('configurator_hwlib_item_backers', fn (Blueprint $table) => $table->dropColumn('hand'));
    }
};
