<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Panic trim gets its own category (dev item #86). Filed under Panic, a trim was asked for every panic prep
 * value and showed up as a second panic. Strikes also learn which panic types they fit, starting with what the
 * library already says: a panic's default strike fits that panic's type.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configurator_hwlib_items', function (Blueprint $table) {
            $table->json('strike_types')->nullable();
        });

        $panic = DB::table('configurator_hwlib_categories')->where('name', 'Panic')->first();
        if (! $panic) {
            return;
        }

        $trimId = DB::table('configurator_hwlib_categories')->where('name', 'Panic Trim')->value('id')
            ?? DB::table('configurator_hwlib_categories')->insertGetId([
                'name' => 'Panic Trim', 'sort_order' => $panic->sort_order, 'created_at' => now(), 'updated_at' => now(),
            ]);

        // Von Duprin's 98-series lever trim, the one trim in the library.
        DB::table('configurator_hwlib_items')->where('category_id', $panic->id)->where('name', 'M998L')
            ->update(['category_id' => $trimId, 'subcategory_id' => null, 'updated_at' => now()]);

        $types = DB::table('configurator_hwlib_items as p')
            ->join('configurator_hwlib_subcategories as s', 's.id', '=', 'p.subcategory_id')
            ->where('p.category_id', $panic->id)->whereNotNull('p.default_strike_item_id')
            ->whereIn('s.name', ['Rim', 'Mortise', 'CVR'])
            ->get(['p.default_strike_item_id as strike_id', 's.name as type'])->groupBy('strike_id');
        foreach ($types as $strikeId => $rows) {
            DB::table('configurator_hwlib_items')->where('id', $strikeId)
                ->update(['strike_types' => json_encode($rows->pluck('type')->unique()->values()->all())]);
        }
    }

    public function down(): void
    {
        $panicId = DB::table('configurator_hwlib_categories')->where('name', 'Panic')->value('id');
        $trimId = DB::table('configurator_hwlib_categories')->where('name', 'Panic Trim')->value('id');
        if ($panicId && $trimId) {
            DB::table('configurator_hwlib_items')->where('category_id', $trimId)->update(['category_id' => $panicId]);
            DB::table('configurator_hwlib_categories')->where('id', $trimId)->delete();
        }

        Schema::table('configurator_hwlib_items', function (Blueprint $table) {
            $table->dropColumn('strike_types');
        });
    }
};
