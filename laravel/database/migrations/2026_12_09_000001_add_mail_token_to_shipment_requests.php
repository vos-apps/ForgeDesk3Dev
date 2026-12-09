<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The latest change's token: a held request email goes out only if no newer change replaced it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipment_requests', function (Blueprint $table) {
            $table->string('mail_token', 36)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shipment_requests', function (Blueprint $table) {
            $table->dropColumn('mail_token');
        });
    }
};
