<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Inspection is the last step on every Door and Frame tier: the fabricator confirms the packet's inspection
 * points on the shop floor display and signs off, which completes it. Open work order lines (ones with a
 * step still to do) get the step too, so the current work goes through it; finished lines are left alone.
 */
return new class extends Migration
{
    private const NAME = 'Inspection';

    public function up(): void
    {
        $typeIds = DB::table('fd_elevation_types')->whereIn('name', ['Door', 'Frame'])->pluck('id', 'name');

        foreach ($typeIds as $typeName => $typeId) {
            $sets = DB::table('fd_stage_template_sets')->where('elevation_type_id', $typeId)->get(['id', 'is_default']);
            // Tier-less templates (from before tiers) still drive lines with no tier.
            $setIds = $sets->pluck('id')->all();
            $hasTierless = DB::table('fd_stage_templates')->where('elevation_type_id', $typeId)->whereNull('template_set_id')->exists();
            $templateBySet = [];

            foreach ([...$setIds, ...($hasTierless ? [null] : [])] as $setId) {
                $existing = DB::table('fd_stage_templates')->where('elevation_type_id', $typeId)
                    ->where('template_set_id', $setId)->whereRaw('LOWER(name) = ?', [strtolower(self::NAME)])->value('id');
                if ($existing) {
                    $templateBySet[$setId ?? 0] = $existing;

                    continue;
                }
                $last = DB::table('fd_stage_templates')->where('elevation_type_id', $typeId)->where('template_set_id', $setId)
                    ->selectRaw('MAX(sort_order) AS s, MAX(phase) AS p')->first();
                $templateBySet[$setId ?? 0] = DB::table('fd_stage_templates')->insertGetId([
                    'elevation_type_id' => $typeId,
                    'template_set_id' => $setId,
                    'job_type' => $typeName,
                    'name' => self::NAME,
                    'description' => 'Confirm the packet inspection points and sign off on the shop floor display',
                    'sort_order' => ((int) $last->s) + 1,
                    'phase' => $last->p !== null ? ((int) max($last->p, $last->s)) + 1 : null,
                    'blocks_next' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $defaultSetId = $sets->firstWhere('is_default', true)?->id;

            // Open lines on live work orders that have at least one step left and no inspection step yet.
            $elevations = DB::table('fd_wo_elevations as e')
                ->join('fd_work_orders as w', 'w.id', '=', 'e.work_order_id')
                ->where('e.elevation_type_id', $typeId)
                ->whereNull('e.date_completed')
                ->where('w.archived', false)
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('fd_wo_stages as s')->whereColumn('s.elevation_id', 'e.id')
                    ->whereNotIn('s.status', ['complete', 'not_required']))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fd_wo_stages as s')->whereColumn('s.elevation_id', 'e.id')
                    ->whereRaw('LOWER(s.name) = ?', [strtolower(self::NAME)]))
                ->get(['e.id', 'e.work_order_id', 'e.template_set_id']);

            foreach ($elevations as $e) {
                $last = DB::table('fd_wo_stages')->where('elevation_id', $e->id)->selectRaw('MAX(sort_order) AS s, MAX(phase) AS p')->first();
                DB::table('fd_wo_stages')->insert([
                    'work_order_id' => $e->work_order_id,
                    'elevation_id' => $e->id,
                    'template_id' => $templateBySet[$e->template_set_id ?? 0] ?? $templateBySet[$defaultSetId ?? 0] ?? null,
                    'name' => self::NAME,
                    'sort_order' => ((int) $last->s) + 1,
                    'phase' => $last->p !== null ? ((int) max($last->p, $last->s)) + 1 : null,
                    'blocks_next' => true,
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        $typeIds = DB::table('fd_elevation_types')->whereIn('name', ['Door', 'Frame'])->pluck('id');
        $templateIds = DB::table('fd_stage_templates')->whereIn('elevation_type_id', $typeIds)->where('name', self::NAME)->pluck('id');
        DB::table('fd_wo_stages')->whereIn('template_id', $templateIds)->where('status', 'pending')->delete();
        DB::table('fd_stage_templates')->whereIn('id', $templateIds)->delete();
    }
};
