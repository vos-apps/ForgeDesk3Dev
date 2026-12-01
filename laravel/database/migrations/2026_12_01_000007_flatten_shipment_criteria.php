<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inspection criteria move from per-category checklists to one tagged list: a shipment is asked each matching
 * criterion once. Tags are load categories and elevation type + build (assembled / kitted).
 *
 * The old shipment_check_items rows are left in place, untouched: phones may still be holding answers keyed by
 * their ids, and `criterion_id` is how those are translated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipment_criteria', function (Blueprint $table) {
            $table->boolean('ask_pre')->default(true);
            $table->boolean('ask_post')->default(true);
            $table->boolean('every_shipment')->default(false);
            $table->json('load_type_ids')->nullable();
            $table->json('elevation_tags')->nullable(); // [{"type_id": 3|null (any type), "build": "assemble"|"kit"}]
            $table->unsignedInteger('sort_order')->default(0);
        });

        $this->convert();
    }

    /** Carry each category checklist over as load-category tags, so every shipment is asked what it was before. */
    private function convert(): void
    {
        $typeOrder = DB::table('shipment_types')->orderBy('sort_order')->orderBy('id')->pluck('id')->flip();
        $items = DB::table('shipment_check_items')->whereNotNull('criterion_id')->get()
            ->sortBy(fn ($i) => [$i->phase === 'pre' ? 0 : 1, $typeOrder[$i->shipment_type_id] ?? 0, $i->sort_order, $i->id]);

        $order = 0;
        foreach ($items->groupBy('criterion_id') as $criterionId => $rows) {
            $criterion = (array) DB::table('shipment_criteria')->find($criterionId);
            // Switched-off rows only decide anything when nothing about the criterion is switched on.
            $active = $rows->filter(fn ($r) => (bool) $r->is_active);
            $use = $active->isEmpty() ? $rows : $active;

            // One criterion has one set of categories and flags. If before-shipping and on-delivery differ in
            // either, it becomes two criteria so neither phase gains a question or changes how it is judged.
            $variants = [];
            foreach ($use->groupBy('phase') as $phase => $phaseRows) {
                $shape = [
                    'load_type_ids' => $phaseRows->pluck('shipment_type_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all(),
                    // Where categories disagreed, the stricter setting wins.
                    'required' => $phaseRows->contains(fn ($r) => (bool) $r->required),
                    'photo_required' => $phaseRows->contains(fn ($r) => (bool) $r->photo_required),
                    'critical' => $phaseRows->contains(fn ($r) => (bool) $r->critical),
                ];
                $key = json_encode($shape);
                $variants[$key] ??= $shape + ['phases' => [], 'rows' => []];
                $variants[$key]['phases'][] = $phase;
                array_push($variants[$key]['rows'], ...$phaseRows->pluck('id')->all());
            }

            foreach (array_values($variants) as $n => $v) {
                $values = [
                    'ask_pre' => in_array('pre', $v['phases'], true), 'ask_post' => in_array('post', $v['phases'], true),
                    'load_type_ids' => json_encode($v['load_type_ids']), 'required' => $v['required'],
                    'photo_required' => $v['photo_required'], 'critical' => $v['critical'],
                    'is_active' => $active->isNotEmpty(), 'sort_order' => $order += 10, 'updated_at' => now(),
                ];
                if ($n === 0) {
                    DB::table('shipment_criteria')->where('id', $criterionId)->update($values);

                    continue;
                }
                $copy = DB::table('shipment_criteria')->insertGetId($values + collect($criterion)->only(['label', 'input_type', 'unit', 'options'])->all() + ['created_at' => now()]);
                DB::table('shipment_check_items')->whereIn('id', $v['rows'])->update(['criterion_id' => $copy]);
            }
        }

        // Rows that were switched off in a phase their criterion is still asked in keep pointing at it.
        // Library criteria that no category used stay untagged: they are asked nowhere until someone tags them.
        foreach (DB::table('shipment_criteria')->whereNull('load_type_ids')->orderBy('label')->pluck('id') as $id) {
            DB::table('shipment_criteria')->where('id', $id)->update(['sort_order' => $order += 10]);
        }
    }

    public function down(): void
    {
        Schema::table('shipment_criteria', function (Blueprint $table) {
            $table->dropColumn(['ask_pre', 'ask_post', 'every_shipment', 'load_type_ids', 'elevation_tags', 'sort_order']);
        });
    }
};
