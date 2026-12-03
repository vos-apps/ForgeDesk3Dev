<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kawneer doors. Every door catalog row belongs to a manufacturer (existing rows are all Tubelite), so the same
 * style, rail or glass name can exist once per manufacturer. Tie rods stay Tubelite only.
 */
return new class extends Migration
{
    private const UNIQUE = [
        'configurator_door_types' => ['series', 'stile_name'],
        'configurator_rails' => ['rail_type', 'label'],
        'configurator_rail_lugs' => ['rail_pn'],
        'configurator_mid_lugs' => ['rail_pn'],
        'configurator_glass_specs' => ['thickness'],
        'configurator_setting_block_kits' => ['series', 'glass_thickness'],
    ];

    public function up(): void
    {
        foreach (self::UNIQUE as $table => $columns) {
            Schema::table($table, fn (Blueprint $t) => $t->string('manufacturer', 40)->default('Tubelite'));
            Schema::table($table, function (Blueprint $t) use ($columns) {
                $t->dropUnique($columns);
                $t->unique(['manufacturer', ...$columns]);
            });
        }
        // Tubelite pairs always use the same astragal; other manufacturers name theirs per style.
        Schema::table('configurator_door_types', fn (Blueprint $t) => $t->string('astragal_pn', 20)->nullable());
        // Whose catalog the generated door parts came from (null: Tubelite, from before there was another).
        Schema::table('door_frame_door_configs', fn (Blueprint $t) => $t->string('parts_manufacturer', 40)->nullable());
    }

    public function down(): void
    {
        Schema::table('door_frame_door_configs', fn (Blueprint $t) => $t->dropColumn('parts_manufacturer'));
        Schema::table('configurator_door_types', fn (Blueprint $t) => $t->dropColumn('astragal_pn'));
        foreach (self::UNIQUE as $table => $columns) {
            // The old unique keys can't hold another manufacturer's rows.
            DB::table($table)->where('manufacturer', '!=', 'Tubelite')->delete();
            Schema::table($table, function (Blueprint $t) use ($columns) {
                $t->dropUnique(['manufacturer', ...$columns]);
                $t->unique($columns);
            });
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('manufacturer'));
        }
    }
};
