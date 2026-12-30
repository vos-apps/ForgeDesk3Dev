<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marks a door reservation that closed by itself with the job's last door (dev item #76), so a reopened or added door can open it again. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_reservations', function (Blueprint $table) {
            $table->boolean('closed_with_doors')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('job_reservations', function (Blueprint $table) {
            $table->dropColumn('closed_with_doors');
        });
    }
};
