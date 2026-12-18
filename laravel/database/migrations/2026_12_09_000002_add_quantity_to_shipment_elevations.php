<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How many of an elevation's units ride on this trip; null = all of them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipment_elevations', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->nullable()->after('elevation_id');
        });
    }

    public function down(): void
    {
        Schema::table('shipment_elevations', function (Blueprint $table) {
            $table->dropColumn('quantity');
        });
    }
};
