<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each fab user's label printer (e.g. station 1 or station 4): shop-floor labels go there while they are signed in
 * with their PIN. The ForgeDesk user's own printer defaults (users.door_label_printer_id) stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fd_users', function (Blueprint $table) {
            $table->foreignId('label_printer_id')->nullable()->constrained('label_printers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('fd_users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('label_printer_id');
        });
    }
};
