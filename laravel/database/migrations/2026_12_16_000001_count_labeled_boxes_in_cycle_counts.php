<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cycle counting of labeled boxes. A count line for a box's stock names the box and says how it was settled:
 * sealed (confirmed unopened), counted (contents counted) or missing (not where it should be).
 * A box approved as missing keeps its stock, flagged with missing_at, until it is found or written off.
 *
 * stock_at_count is the bin's exact quantity (eaches) when a line was counted, so approving applies the difference
 * found then and keeps anything moved since. Lines for box stock created before this stay ordinary lines.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cycle_count_items', function (Blueprint $table) {
            $table->foreignId('box_label_id')->nullable()->constrained('box_labels')->nullOnDelete();
            $table->string('box_result', 20)->nullable();
            $table->decimal('stock_at_count', 12, 1)->nullable();
        });

        Schema::table('box_labels', function (Blueprint $table) {
            $table->timestamp('missing_at')->nullable();
            $table->foreignId('missing_session_id')->nullable()->constrained('cycle_count_sessions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('box_labels', function (Blueprint $table) {
            $table->dropConstrainedForeignId('missing_session_id');
            $table->dropColumn('missing_at');
        });

        Schema::table('cycle_count_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('box_label_id');
            $table->dropColumn(['box_result', 'stock_at_count']);
        });
    }
};
