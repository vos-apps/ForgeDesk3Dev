<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Manual order of a shipment within its ship date on the shipping queue; null sorts last. */
    public function up(): void
    {
        Schema::table('shipments', fn (Blueprint $t) => $t->unsignedInteger('queue_position')->nullable());
    }

    public function down(): void
    {
        Schema::table('shipments', fn (Blueprint $t) => $t->dropColumn('queue_position'));
    }
};
