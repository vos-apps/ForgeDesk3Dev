<?php

use App\Models\ConfiguratorHwlibSubcategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Panics and cylinders were told apart by yes/no prep values (Panic - Rim, Cylinder - Core…). Those are kinds of
 * hardware, so they become subcategories and the checkboxes go.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (ConfiguratorHwlibSubcategory::REPLACES_VARIABLES as $category => $names) {
            $categoryId = DB::table('configurator_hwlib_categories')->where('name', $category)->value('id');
            $variables = DB::table('configurator_hwlib_variables')->whereIn('code', array_keys($names))->pluck('id', 'code');
            if (! $categoryId || $variables->isEmpty()) {
                continue;
            }
            $order = 0;
            foreach ($names as $code => $name) {
                DB::table('configurator_hwlib_subcategories')->insertOrIgnore(['category_id' => $categoryId, 'name' => $name, 'sort_order' => $order++, 'created_at' => now(), 'updated_at' => now()]);
                $subcategoryId = DB::table('configurator_hwlib_subcategories')->where(['category_id' => $categoryId, 'name' => $name])->value('id');
                $items = DB::table('configurator_hwlib_item_values')->where('variable_id', $variables[$code] ?? 0)->where('value_text', 'true')->pluck('item_id');
                DB::table('configurator_hwlib_items')->whereIn('id', $items)->where('category_id', $categoryId)->whereNull('subcategory_id')->update(['subcategory_id' => $subcategoryId]);
            }
            // A value some formula reads has to stay.
            $formulas = DB::table('configurator_hwlib_variables')->get(['formula', 'formula_def'])->map(fn ($v) => $v->formula.' '.$v->formula_def)->implode(' ');
            DB::table('configurator_hwlib_variables')->whereIn('id', $variables->reject(fn ($id, $code) => preg_match("/\b{$code}\b/", $formulas))->values())->delete();
        }
    }

    public function down(): void
    {
        foreach (ConfiguratorHwlibSubcategory::REPLACES_VARIABLES as $category => $names) {
            $categoryId = DB::table('configurator_hwlib_categories')->where('name', $category)->value('id');
            foreach ($categoryId ? $names : [] as $code => $name) {
                $subcategoryId = DB::table('configurator_hwlib_subcategories')->where(['category_id' => $categoryId, 'name' => $name])->value('id');
                if (! $subcategoryId) {
                    continue;
                }
                DB::table('configurator_hwlib_variables')->insertOrIgnore(['code' => $code, 'label' => "{$category} - {$name}", 'group_name' => $category,
                    'var_type' => 'boolean', 'show_in_report' => false, 'created_at' => now(), 'updated_at' => now()]);
                $variableId = DB::table('configurator_hwlib_variables')->where('code', $code)->value('id');
                DB::table('configurator_hwlib_category_variables')->insertOrIgnore(['category_id' => $categoryId, 'variable_id' => $variableId, 'created_at' => now(), 'updated_at' => now()]);
                foreach (DB::table('configurator_hwlib_items')->where('subcategory_id', $subcategoryId)->pluck('id') as $itemId) {
                    DB::table('configurator_hwlib_item_values')->insertOrIgnore(['item_id' => $itemId, 'variable_id' => $variableId, 'value_text' => 'true', 'created_at' => now(), 'updated_at' => now()]);
                }
                DB::table('configurator_hwlib_subcategories')->where('id', $subcategoryId)->delete();
            }
        }
    }
};
