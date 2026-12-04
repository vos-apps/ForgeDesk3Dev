<?php

use App\Services\Configurator\HwlibFormulaConverter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** How a strike mounts was three yes/no prep values of which only one can be true. It becomes one choice. */
return new class extends Migration
{
    private const CHOICES = ['STRIKEMNT_FRAME' => 'Frame', 'STRIKEMNT_STOP' => 'Stop', 'STRIKEMNT_MORTISE' => 'Mortise'];

    public function up(): void
    {
        $old = DB::table('configurator_hwlib_variables')->whereIn('code', array_keys(self::CHOICES))->get()->keyBy('code');
        // A rule that reads the old values would stop working.
        $usedByRule = DB::table('configurator_rules')->get()->contains(fn ($r) => str_contains(json_encode($r), 'STRIKEMNT_'));
        if ($old->count() !== 3 || $usedByRule || DB::table('configurator_hwlib_variables')->where('code', 'STRIKEMNT')->exists()) {
            return;
        }

        $first = (array) $old['STRIKEMNT_FRAME'];
        unset($first['id']);
        $id = DB::table('configurator_hwlib_variables')->insertGetId([
            'code' => 'STRIKEMNT', 'label' => 'Strike Mount', 'var_type' => 'select', 'options' => json_encode(array_values(self::CHOICES)),
            'default_value' => null, 'created_at' => now(), 'updated_at' => now(),
        ] + $first);

        foreach (DB::table('configurator_hwlib_category_variables')->where('variable_id', $old['STRIKEMNT_FRAME']->id)->get() as $row) {
            DB::table('configurator_hwlib_category_variables')->insert(['category_id' => $row->category_id, 'variable_id' => $id,
                'sort_order' => $row->sort_order, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (['configurator_hwlib_item_values' => 'item_id', 'configurator_hwlib_link_values' => 'link_id', 'configurator_hwlib_set_item_values' => 'set_item_id'] as $table => $owner) {
            foreach (self::CHOICES as $code => $choice) { // in the order the formula checked them
                foreach (DB::table($table)->where('variable_id', $old[$code]->id)->where('value_text', 'true')->pluck($owner) as $ownerId) {
                    DB::table($table)->insertOrIgnore([$owner => $ownerId, 'variable_id' => $id, 'value_text' => $choice, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }

        foreach (DB::table('configurator_hwlib_variables')->whereNotNull('formula_def')->get(['id', 'formula_def']) as $row) {
            $def = json_decode($row->formula_def, true);
            $changed = false;
            foreach ($def['branches'] ?? [] as $i => $branch) {
                if (($branch['when']['type'] ?? null) === 'var_true' && $choice = self::CHOICES[$branch['when']['var']] ?? null) {
                    $def['branches'][$i]['when'] = ['type' => 'var_is', 'var' => 'STRIKEMNT', 'value' => $choice];
                    $changed = true;
                }
            }
            if ($changed) {
                DB::table('configurator_hwlib_variables')->where('id', $row->id)->update(['formula_def' => json_encode($def), 'formula' => HwlibFormulaConverter::toText($def)]);
            }
        }
        DB::table('configurator_hwlib_variables')->whereIn('id', $old->pluck('id'))->delete();
    }

    public function down(): void
    {
        // One-way: the single choice carries everything the three yes/no values said.
    }
};
