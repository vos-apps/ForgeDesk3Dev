<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * QC inspection rates are set per elevation type in Admin. A block now holds as many picks as the rate needs (75% =
 * 3 of 4), where it used to hold exactly one, so only 100/50/33/25/20...% came out right. Also records when a type's
 * sampling was last turned back on, so lines created while it was off are not drawn afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fd_elevation_types', function (Blueprint $table) {
            $table->timestamp('inspection_enabled_at')->nullable()->after('inspection_rate');
        });
        Schema::table('inspection_sampling_blocks', function (Blueprint $table) {
            $table->unsignedTinyInteger('rate')->default(0)->after('elevation_type_id');
            $table->unsignedSmallInteger('picks_left')->default(0)->after('position');   // picks still to make in this block
        });
        // Blocks under way carry on: their one pick is either still ahead or already made.
        foreach (DB::table('inspection_sampling_blocks')->get() as $b) {
            DB::table('inspection_sampling_blocks')->where('id', $b->id)->update([
                'rate' => (int) round(100 / max(1, $b->block_size)),
                'picks_left' => $b->selected_slot >= $b->position ? 1 : 0,
            ]);
        }
        Schema::table('inspection_sampling_blocks', fn (Blueprint $table) => $table->dropColumn('selected_slot'));
    }

    public function down(): void
    {
        // Blocks restart on the next draw.
        DB::table('inspection_sampling_blocks')->delete();
        Schema::table('inspection_sampling_blocks', function (Blueprint $table) {
            $table->unsignedSmallInteger('selected_slot')->default(0);
            $table->dropColumn(['rate', 'picks_left']);
        });
        Schema::table('fd_elevation_types', fn (Blueprint $table) => $table->dropColumn('inspection_enabled_at'));
    }
};
