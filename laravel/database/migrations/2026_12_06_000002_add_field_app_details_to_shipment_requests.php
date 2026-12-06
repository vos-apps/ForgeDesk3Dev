<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shipments created on the field app arrive as pending shipping requests, approved like any other.
 * They carry more than a web request: several jobs, a carrier, piece counts per load, and they may
 * have no ship date yet. Approval builds the shipment from all of it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipment_requests', function (Blueprint $t) {
            $t->date('requested_date')->nullable()->change();
            $t->string('source', 20)->nullable();     // null = ForgeDesk, 'field' = field app
            $t->json('job_ids')->nullable();          // every job, when there is more than job_id
            $t->string('carrier')->nullable();
            $t->json('load_counts')->nullable();      // {shipment_type_id: piece_count}
        });
    }

    public function down(): void
    {
        Schema::table('shipment_requests', function (Blueprint $t) {
            $t->dropColumn(['source', 'job_ids', 'carrier', 'load_counts']);
        });
    }
};
