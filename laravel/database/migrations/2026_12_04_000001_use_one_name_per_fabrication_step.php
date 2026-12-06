<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Templates spelled the same step two ways, so progress counts and bulk complete (both go by name) treated
 * them as different steps. Not reversible: afterwards nothing says which rows had the old spelling.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['Assembled' => 'Assemble', 'Subsill Prep' => 'Sub-Sill Prep'] as $old => $new) {
            foreach (['fd_stage_templates', 'fd_wo_stages'] as $table) {
                DB::table($table)->where('name', $old)->update(['name' => $new]);
            }
        }
    }

    public function down(): void {}
};
