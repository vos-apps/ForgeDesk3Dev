<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Post-Trip from the field app carries the receiver's signature (drawn on the phone) and their printed name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipment_inspections', function (Blueprint $table) {
            $table->string('signed_by_name', 120)->nullable();
            $table->string('signature_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shipment_inspections', function (Blueprint $table) {
            $table->dropColumn(['signed_by_name', 'signature_path']);
        });
    }
};
