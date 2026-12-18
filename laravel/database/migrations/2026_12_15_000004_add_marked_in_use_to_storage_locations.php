<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets someone mark a storage location in use when nothing tracked is stored there
 * (e.g. "Fab D 4 is stock touch-up paint"). The note goes in the existing `notes` column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storage_locations', function (Blueprint $table) {
            $table->boolean('marked_in_use')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('storage_locations', function (Blueprint $table) {
            $table->dropColumn('marked_in_use');
        });
    }
};
