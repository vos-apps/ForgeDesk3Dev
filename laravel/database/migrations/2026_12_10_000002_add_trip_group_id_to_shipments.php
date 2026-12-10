<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trips split off one load by the field app's partial-load button share a group (the first trip's id), so they are
 * numbered "Trip n of m" even when the shipment has no work order to group them by.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->unsignedBigInteger('trip_group_id')->nullable()->after('work_order_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropIndex(['trip_group_id']);
            $table->dropColumn('trip_group_id');
        });
    }
};
