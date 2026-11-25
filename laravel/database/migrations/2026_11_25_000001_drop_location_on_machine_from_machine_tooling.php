<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('machine_tooling', function (Blueprint $table) {
            $table->dropColumn('location_on_machine');
        });
    }

    public function down(): void
    {
        // Nullable: the old values are gone and can't be restored.
        Schema::table('machine_tooling', function (Blueprint $table) {
            $table->string('location_on_machine')->nullable();
        });
    }
};
