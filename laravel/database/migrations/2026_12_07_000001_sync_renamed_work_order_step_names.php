<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Work-order steps are copies of their template, and renaming a template used to leave the copies behind (e.g.
 * "Programmed" still showing after the template became "Program"). Brings the copies up to date. Only steps still
 * carrying one of the original seeded names are touched, so a step renamed by hand on a work order keeps its name.
 */
return new class extends Migration
{
    private const SEEDED_NAMES = ['Programmed', 'CNC', 'Assembled'];

    public function up(): void
    {
        $templates = DB::table('fd_stage_templates')->get(['id', 'name']);

        foreach ($templates as $template) {
            DB::table('fd_wo_stages')
                ->where('template_id', $template->id)
                ->whereIn('name', self::SEEDED_NAMES)
                ->where('name', '!=', $template->name)
                ->update(['name' => $template->name, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // The old names aren't kept.
    }
};
