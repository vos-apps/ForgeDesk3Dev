<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\ConfiguratorDoorType;
use App\Models\ConfiguratorFrameProfile;
use App\Models\ConfiguratorFrameSeries;
use App\Models\ConfiguratorFrameSystem;
use App\Models\ConfiguratorHwlibBacker;
use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibItem;
use App\Models\ConfiguratorHwlibSet;
use App\Models\ConfiguratorHwlibVariable;
use App\Models\ConfiguratorRail;
use App\Models\DoorFrameConfiguration;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Configurator Admin beta: preview what a setup would produce. */
class ConfiguratorSetupTest extends TestCase
{
    use RefreshDatabase;

    private ConfiguratorFrameSeries $series;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        $supplier = Supplier::create(['name' => 'S']);
        foreach (['SP-BEV', 'SP-RAB', 'SP-TOP', 'SP-HEAD'] as $pn) {
            Product::create(['sku' => "{$pn}-C2", 'part_number' => $pn, 'finish' => 'C2', 'description' => $pn, 'supplier_id' => $supplier->id,
                'unit_cost' => 1, 'quantity_on_hand' => 0, 'quantity_committed' => 0]);
        }
        ConfiguratorDoorType::create(['series' => 'STANDARD', 'stile_name' => 'SP STILE', 'stile_height' => 3.5, 'bev_pn' => 'SP-BEV', 'rab_pn' => 'SP-RAB']);
        ConfiguratorRail::create(['rail_type' => 'top', 'label' => 'SPT', 'std_pn' => 'SP-TOP', 'value_in' => 3.5]);
        $system = ConfiguratorFrameSystem::create(['name' => 'SP', 'code' => 'SP', 'manufacturer' => 'Tubelite']);
        $this->series = ConfiguratorFrameSeries::create(['frame_system_id' => $system->id, 'name' => 'SP', 'code' => 'SP']);
        ConfiguratorFrameProfile::create(['frame_series_id' => $this->series->id, 'role_label' => 'Door Head', 'formula' => [['sign' => 1, 'var' => 'W']],
            'product_id' => Product::where('part_number', 'SP-HEAD')->value('id'), 'section_height' => 2, 'qty_per_opening' => 1]);
    }

    private function preview(array $extra = [])
    {
        return $this->postJson('/api/v1/config/admin/preview', $extra + [
            'manufacturer' => 'Tubelite', 'job_scope' => 'door_and_frame', 'door_series' => 'STANDARD', 'stile_width' => 'SP STILE',
            'top_rail_label' => 'SPT', 'bot_rail_label' => 'none such', 'frame_series_id' => $this->series->id, 'opening_type' => 'single',
            'hand_single' => 'lhr', 'door_opening_width' => 36, 'door_opening_height' => 84, 'hinging' => 'continuous', 'finish' => 'c2',
        ]);
    }

    public function test_shows_the_parts_and_what_is_missing_and_saves_nothing(): void
    {
        $res = $this->preview()->assertOk();

        $this->assertContains('Top Rail', array_column($res->json('sections.door'), 'label'));
        $this->assertSame(['SP-HEAD'], array_column($res->json('sections.frame'), 'part_number'));
        $this->assertContains('No Bottom Rail comes out of this setup.', array_column($res->json('checks'), 'text'));
        $this->assertNotContains('No Top Rail comes out of this setup.', array_column($res->json('checks'), 'text'));
        $this->assertSame(0, DoorFrameConfiguration::withTrashed()->count());
        $this->assertSame(0, BusinessJob::withTrashed()->where('job_number', 'like', 'PREVIEW-%')->count());
    }

    public function test_a_hardware_set_is_included(): void
    {
        $item = ConfiguratorHwlibItem::create(['category_id' => ConfiguratorHwlibCategory::create(['name' => 'SP', 'code' => 'SP'])->id, 'name' => 'SP Closer', 'manufacturer' => 'M']);
        $set = ConfiguratorHwlibSet::create(['name' => 'H1', 'is_pair' => false,
            'business_job_id' => BusinessJob::create(['job_number' => 'SP1', 'job_name' => 'SP'])->id]);
        $set->setItems()->create(['item_id' => $item->id, 'quantity' => 2]);

        $this->preview(['hardware_set_id' => $set->id])->assertOk()
            ->assertJsonPath('sections.hardware.0.label', 'SP Closer')->assertJsonPath('sections.hardware.0.quantity', 2);
        $this->preview(['hardware_set_id' => $set->id, 'opening_type' => 'pair', 'hand_pair' => 'rhr_active'])->assertStatus(422);
        $this->assertSame(0, \App\Models\ConfiguratorHwlibLink::count());
    }

    public function test_manufacturers_are_kept_apart(): void
    {
        $this->preview(['manufacturer' => 'Kawneer'])->assertStatus(422)->assertJsonValidationErrors('frame_series_id');

        $checks = $this->preview(['manufacturer' => 'Kawneer', 'job_scope' => 'door_only', 'frame_series_id' => null, 'door_series' => null])->assertOk()->json('checks');
        $this->assertSame('error', $checks[0]['level']);
        $this->assertStringContainsString('no Kawneer doors in the door catalog yet', $checks[0]['text']);

        $makers = collect($this->getJson('/api/v1/config/admin/options')->assertOk()->json('manufacturers'))->keyBy('name');
        $this->assertSame([], $makers['Kawneer']['door_types']);
        $this->assertContains('SP', array_column($makers['Tubelite']['frame_systems'], 'name'));
    }

    public function test_kawneer_doors_use_their_own_catalog_with_lugs_and_no_tie_rods(): void
    {
        $add = fn (string $path, array $row) => $this->postJson("/api/v1/config/{$path}", $row)->assertCreated();
        $supplier = Supplier::first();
        foreach (['KW-STILE', 'KW-RAIL', 'KW-LUG'] as $pn) {
            Product::create(['sku' => "{$pn}-C2", 'part_number' => $pn, 'finish' => 'C2', 'description' => $pn, 'supplier_id' => $supplier->id,
                'unit_cost' => 1, 'quantity_on_hand' => 0, 'quantity_committed' => 0]);
        }
        foreach (['S081', 'P022B'] as $pn) {
            Product::firstOrCreate(['part_number' => $pn, 'finish' => '0R'], ['sku' => "{$pn}-0R", 'description' => $pn, 'supplier_id' => $supplier->id,
                'unit_cost' => 1, 'quantity_on_hand' => 0, 'quantity_committed' => 0]);
        }
        // Same names as Tubelite's, which must not get in the way: NARROW STILE has tie rods there.
        \App\Models\ConfiguratorTieRod::create(['series' => 'NARROW STILE', 'pn' => 'P022B', 'min_len' => 30, 'max_len' => 36]);
        $type = ['series' => 'STANDARD', 'stile_name' => 'NARROW STILE', 'stile_height' => 3.5, 'bev_pn' => 'SP-BEV', 'rab_pn' => 'SP-RAB'];
        $add('door-types', $type);
        $add('door-types', ['manufacturer' => 'Kawneer', 'bev_pn' => 'KW-STILE', 'rab_pn' => 'KW-STILE'] + $type);
        $this->postJson('/api/v1/config/door-types', ['manufacturer' => 'Kawneer'] + $type)->assertStatus(422);
        foreach (['top', 'bot'] as $position) {
            $add('rails', ['manufacturer' => 'Kawneer', 'rail_type' => $position, 'label' => 'SPT', 'std_pn' => 'KW-RAIL', 'value_in' => 3.5]);
        }
        $add('rail-lugs', ['manufacturer' => 'Kawneer', 'rail_pn' => 'KW-RAIL', 'lug_pn' => 'KW-LUG']);

        $door = ['job_scope' => 'door_only', 'frame_series_id' => null, 'stile_width' => 'NARROW STILE', 'bot_rail_label' => 'SPT'];
        $tubelite = collect($this->preview($door)->assertOk()->json('sections.door'));
        $kawneer = collect($this->preview(['manufacturer' => 'Kawneer'] + $door)->assertOk()->json('sections.door'));

        $this->assertContains('Tie Rod Nuts', $tubelite->pluck('label'));
        $this->assertSame(['KW-RAIL', 'KW-STILE', 'KW-LUG'], $kawneer->pluck('part_number')->unique()->values()->all());
        $this->assertSame($tubelite->firstWhere('label', 'Top Rail')['length'], $kawneer->firstWhere('label', 'Top Rail')['length']);
        $this->assertEquals([2, 2], [$kawneer->firstWhere('label', 'Top Rail Lug')['quantity'], $kawneer->firstWhere('label', 'Bottom Rail Lug')['quantity']]);

        // The current admin only ever sees Tubelite's rows.
        $this->assertSame(['Tubelite'], collect($this->getJson('/api/v1/config/door-catalog')->json('door_types'))->pluck('manufacturer')->unique()->all());
        $add('rail-lugs', ['manufacturer' => 'Kawneer', 'rail_pn' => 'KW-RAIL2', 'lug_pn' => 'KW-LUG-0R']);
        $this->getJson('/api/v1/config/admin/missing-parts?manufacturer=Kawneer')->assertOk()->assertExactJson(['missing' => ['KW-RAIL2']]);
    }

    public function test_parts_generated_for_another_manufacturer_block_release(): void
    {
        $config = DoorFrameConfiguration::create(['business_job_id' => BusinessJob::create(['job_number' => 'SP2', 'job_name' => 'SP'])->id,
            'job_scope' => 'door_only', 'status' => 'draft', 'quantity' => 1]);
        $specs = $config->openingSpecs()->create(['opening_type' => 'single', 'hand_single' => 'lhr', 'door_opening_width' => 36, 'door_opening_height' => 84, 'hinging' => 'continuous', 'finish' => 'c2']);
        $config->doorConfigs()->create(['door_series' => 'STANDARD', 'stile_width' => 'SP STILE', 'leaf_type' => 'single', 'top_rail_label' => 'SPT', 'mid_qty' => 0]);
        $this->postJson("/api/v1/door-frame-configurations/{$config->id}/door-parts/generate")->assertOk();
        $blockers = fn () => preg_grep('/door catalog/', $this->getJson("/api/v1/door-frame-configurations/{$config->id}/release-preflight")->assertOk()->json('blockers'));

        $this->assertEmpty($blockers());
        $specs->update(['manufacturer' => 'Kawneer']);
        $this->assertNotEmpty($blockers());
    }

    public function test_a_part_tagged_always_mill_is_used_in_mill_without_a_warning(): void
    {
        Product::where('part_number', 'SP-HEAD')->update(['finish' => '0R']);
        $mill = fn () => collect($this->preview()->assertOk()->json('checks'))->pluck('mill_part')->filter()->values()->all();
        $this->assertSame(['SP-HEAD'], $mill());

        $this->postJson('/api/v1/config/admin/mill-parts', ['part_number' => 'SP-TOP'])->assertStatus(422); // not stocked in mill
        $id = $this->postJson('/api/v1/config/admin/mill-parts', ['part_number' => 'SP-HEAD'])->assertOk()->json('parts.0.id');
        $this->assertSame([], $mill());
        $this->assertStringNotContainsString('SP-HEAD', json_encode($this->preview()->json('checks')));

        // Also when the opening's finish is stocked.
        Product::where('part_number', 'SP-HEAD')->first()->replicate()->fill(['finish' => 'C2', 'sku' => 'SP-HEAD-X'])->save();
        $this->assertSame('0R', $this->preview()->json('sections.frame.0.finish'));

        $this->deleteJson("/api/v1/config/admin/mill-parts/{$id}")->assertOk();
        $this->assertSame('C2', $this->preview()->json('sections.frame.0.finish'));
    }

    public function test_an_electric_strike_splits_the_stop_and_replaces_the_standard_strike(): void
    {
        $product = fn (string $pn) => Product::create(['sku' => $pn, 'part_number' => $pn, 'description' => $pn, 'supplier_id' => Supplier::first()->id, 'unit_cost' => 1, 'quantity_on_hand' => 0, 'quantity_committed' => 0]);
        $product('SP-BACKER');
        foreach ([['Threshold', [['sign' => 1, 'var' => 'W']], 0.5, 'threshold'], ['Lock Jamb Stop', [['sign' => 1, 'var' => 'H'], ['sign' => -1, 'var' => 'if_threshold']], 1, null]] as [$role, $formula, $height, $condition]) {
            ConfiguratorFrameProfile::create(['frame_series_id' => $this->series->id, 'role_label' => $role, 'formula' => $formula, 'condition' => $condition,
                'product_id' => Product::where('part_number', 'SP-HEAD')->value('id'), 'section_height' => $height, 'qty_per_opening' => 1]);
        }
        $category = fn (string $name) => ConfiguratorHwlibCategory::firstOrCreate(['name' => $name]);
        $height = ConfiguratorHwlibVariable::updateOrCreate(['code' => 'SP_CL_AFF'], ['label' => 'SP CL AFF', 'var_type' => 'number', 'group_name' => 'SP', 'default_value' => '40']);
        $item = fn (string $name, string $cat, array $extra = []) => ConfiguratorHwlibItem::create($extra + ['name' => $name, 'category_id' => $category($cat)->id]);
        $standard = $item('SP Standard Strike', 'SP Strikes');
        $electric = $item('SP Electric Strike', 'SP Strikes');
        $panic = $item('SP Panic', 'SP Panics', ['default_strike_item_id' => $standard->id]);
        $bolt = $item('SP Bolt', 'SP Bolts', ['default_strike_item_id' => $item('SP Bolt Strike', 'SP Strikes')->id]);
        $set = ConfiguratorHwlibSet::create(['name' => 'H1', 'is_pair' => false, 'business_job_id' => BusinessJob::create(['job_number' => 'SP3', 'job_name' => 'SP'])->id]);
        foreach ([$panic, $electric, $bolt] as $i) {
            $set->setItems()->create(['item_id' => $i->id, 'quantity' => 1]);
        }
        $run = fn () => $this->preview(['hardware_set_id' => $set->id, 'has_threshold' => true])->assertOk();
        $hardware = fn () => array_column($run()->json('sections.hardware'), 'label');
        $stops = fn () => collect($run()->json('sections.frame'))->filter(fn ($r) => str_starts_with($r['label'], 'Lock Jamb Stop'))->mapWithKeys(fn ($r) => [$r['label'] => (float) $r['length']])->all();

        $this->assertContains('SP Standard Strike', $hardware());
        $this->assertSame(['Lock Jamb Stop' => 83.5], $stops());

        $url = "/api/v1/config/admin/hardware/{$electric->id}";
        $this->putJson($url, ['replaces_strike_for' => [$panic->category_id]])->assertOk();
        $this->assertNotContains('SP Standard Strike', $hardware());
        $this->assertContains('SP Electric Strike', $hardware());
        $this->assertContains('SP Bolt Strike', $hardware());

        $backer = ConfiguratorHwlibBacker::create(['pn' => 'SP-BACKER', 'description' => 'SP Backer']);
        $saveBackers = fn () => $this->putJson("/api/v1/config/hwlib-items/{$electric->id}/backers", ['backers' => [
            ['side' => 'frame', 'series' => 'Standard', 'backer_id' => $backer->id, 'qty' => 1], ['side' => 'frame', 'series' => 'Thermal', 'backer_id' => $backer->id, 'qty' => 1]]])->assertOk();
        $cuts = ['manufacturer' => 'Tubelite', 'backer_id' => $backer->id, 'cuts_into' => ['Lock Jamb Stop'], 'centered_on' => $height->code];
        $this->putJson("{$url}/cuts", $cuts + ['length' => 7])->assertNotFound();
        $saveBackers();
        $this->putJson("{$url}/cuts", $cuts)->assertStatus(422)->assertJsonValidationErrors('length');
        $this->putJson("{$url}/cuts", $cuts + ['length' => 7])->assertOk();
        // 40" from the floor: the lower piece stands on the 1/2" threshold, and the top ends at 84".
        $this->assertSame(['Lock Jamb Stop — Lower' => 36.0, 'Lock Jamb Stop — Upper' => 40.5], $stops());
        $this->assertContains('SP Backer', $hardware());

        $choices = $this->getJson('/api/v1/config/admin/hardware?manufacturer=Tubelite')->assertOk();
        $this->assertContains('Lock Jamb Stop', $choices->json('parts'));
        $this->assertContains($electric->category_id, $choices->json('strike_categories'));

        // Saving the item's backers again, which doesn't send the cuts, keeps them.
        $saveBackers();
        $this->assertCount(2, $stops());

        // No room for it: the stop stays whole, with a warning.
        $height->update(['default_value' => '83']);
        $this->assertSame(['Lock Jamb Stop' => 83.5], $stops());
        $this->assertStringContainsString('it was not split', json_encode($run()->json('checks')));
    }

    public function test_adding_an_electric_strike_flags_the_frame_parts_as_out_of_date(): void
    {
        $category = ConfiguratorHwlibCategory::create(['name' => 'SP Strikes']);
        ConfiguratorHwlibVariable::create(['code' => 'SP_CL_AFF', 'label' => 'SP', 'var_type' => 'number', 'group_name' => 'SP', 'default_value' => '40']);
        $strike = ConfiguratorHwlibItem::create(['name' => 'SP Electric Strike', 'category_id' => $category->id]);
        $strike->backers()->create(['side' => 'frame', 'series' => 'Standard', 'manufacturer' => 'Tubelite', 'qty' => 1, 'cuts_into' => ['Door Head'], 'centered_on' => 'SP_CL_AFF',
            'backer_id' => ConfiguratorHwlibBacker::create(['pn' => 'SP-BACKER', 'length' => 7])->id]);
        $config = DoorFrameConfiguration::create(['business_job_id' => BusinessJob::create(['job_number' => 'SP4', 'job_name' => 'SP'])->id, 'job_scope' => 'frame_only', 'status' => 'draft', 'quantity' => 1]);
        $config->openingSpecs()->create(['opening_type' => 'single', 'hand_single' => 'lhr', 'door_opening_width' => 36, 'door_opening_height' => 84, 'hinging' => 'continuous', 'finish' => 'c2']);
        $config->frameConfig()->create(['frame_series_id' => $this->series->id]);
        $url = "/api/v1/door-frame-configurations/{$config->id}";
        $stale = fn () => $this->getJson("{$url}/rule-status")->assertOk()->json('stale.frame');

        $this->postJson("{$url}/frame-parts/generate")->assertOk();
        $this->assertFalse($stale());
        $config->hardwareLinks()->create(['item_id' => $strike->id, 'quantity' => 1, 'series' => 'Standard', 'leaf' => 'both']);
        $this->assertTrue($stale());
        $this->postJson("{$url}/frame-parts/generate")->assertOk();
        $this->assertFalse($stale());
    }

    public function test_parts_that_would_come_out_differently_now_are_flagged_but_hand_edits_are_not(): void
    {
        $config = DoorFrameConfiguration::create(['business_job_id' => BusinessJob::create(['job_number' => 'SP5', 'job_name' => 'SP'])->id, 'job_scope' => 'frame_only', 'status' => 'draft', 'quantity' => 1]);
        $config->openingSpecs()->create(['opening_type' => 'single', 'hand_single' => 'lhr', 'door_opening_width' => 36, 'door_opening_height' => 84, 'hinging' => 'continuous', 'finish' => 'c2']);
        $config->frameConfig()->create(['frame_series_id' => $this->series->id]);
        $url = "/api/v1/door-frame-configurations/{$config->id}";
        $outdated = fn () => $this->getJson("{$url}/rule-status")->assertOk()->json('outdated.frame');

        $this->assertFalse($outdated()); // nothing generated yet
        $part = $this->postJson("{$url}/frame-parts/generate")->assertOk()->json('parts.0.id');
        $this->putJson("{$url}/frame-parts/{$part}", ['quantity' => 5])->assertOk();
        $this->assertFalse($outdated());

        $config->openingSpecs()->update(['door_opening_width' => 42]);
        $this->assertTrue($outdated());
        $this->assertStringContainsString('Frame parts are out of date', json_encode($this->getJson("{$url}/release-preflight")->json('warnings')));
        $this->postJson("{$url}/frame-parts/generate")->assertOk();
        $this->assertFalse($outdated());

        // Generated before this was tracked: compared with the saved parts.
        $config->update(['rule_signatures' => null]);
        $this->assertFalse($outdated());
        $config->update(['quantity' => 2]);
        $this->assertTrue($outdated());
    }

    public function test_panic_type_checkboxes_become_subcategories(): void
    {
        $panics = ConfiguratorHwlibCategory::firstOrCreate(['name' => 'Panic']);
        $variable = ConfiguratorHwlibVariable::firstOrCreate(['code' => 'PANIC_CVR'], ['label' => 'Panic - CVR', 'var_type' => 'boolean', 'group_name' => 'Panic']);
        $item = ConfiguratorHwlibItem::create(['name' => 'SP CVR', 'category_id' => $panics->id]);
        $other = ConfiguratorHwlibItem::create(['name' => 'SP Other', 'category_id' => $panics->id]);
        $item->values()->create(['variable_id' => $variable->id, 'value_text' => 'true']);
        $other->values()->create(['variable_id' => $variable->id, 'value_text' => 'false']);

        (require database_path('migrations/2026_12_03_000004_turn_hardware_type_checkboxes_into_subcategories.php'))->up();

        $this->assertSame(['CVR', null], [$item->fresh()->subcategory?->name, $other->fresh()->subcategory?->name]);
        $this->assertModelMissing($variable);
        $this->assertSame(['Rim', 'CVR', 'Mortise', 'Dummy'], $panics->subcategories()->pluck('name')->all());
    }

    public function test_the_strike_mount_becomes_one_choice_with_the_same_result(): void
    {
        $variable = fn (string $code, array $extra = []) => ConfiguratorHwlibVariable::updateOrCreate(['code' => $code], $extra + ['label' => $code, 'var_type' => 'boolean', 'group_name' => 'Strike']);
        [$frame, $stop, $mortise] = [$variable('STRIKEMNT_FRAME'), $variable('STRIKEMNT_STOP'), $variable('STRIKEMNT_MORTISE')];
        $term = fn (float $value) => [['sign' => 1, 'kind' => 'fixed', 'value' => $value]];
        $add = $variable('STRIKEMNT_ADD', ['var_type' => 'number', 'is_calculated' => true, 'formula_def' => ['branches' => [
            ['when' => ['type' => 'var_true', 'var' => 'STRIKEMNT_FRAME'], 'terms' => $term(1)], ['when' => ['type' => 'var_true', 'var' => 'STRIKEMNT_STOP'], 'terms' => $term(2)]]]]);
        $category = ConfiguratorHwlibCategory::create(['name' => 'SP Strikes']);
        $category->variables()->sync([$frame->id, $stop->id, $mortise->id, $add->id]);
        $item = ConfiguratorHwlibItem::create(['name' => 'SP Strike', 'category_id' => $category->id]);
        $item->values()->createMany([['variable_id' => $frame->id, 'value_text' => 'false'], ['variable_id' => $stop->id, 'value_text' => 'true']]);
        $config = DoorFrameConfiguration::create(['business_job_id' => BusinessJob::create(['job_number' => 'SP6', 'job_name' => 'SP'])->id, 'job_scope' => 'frame_only', 'status' => 'draft', 'quantity' => 1]);
        $link = $config->hardwareLinks()->create(['item_id' => $item->id, 'quantity' => 1, 'series' => 'Standard', 'leaf' => 'both']);
        $resolve = fn (string $code) => (new \App\Services\Configurator\HwlibResolver($config->fresh()))->resolveVar($code, $link->id)['value'];
        $this->assertSame('2', $resolve('STRIKEMNT_ADD'));

        (require database_path('migrations/2026_12_03_000006_make_strike_mount_a_single_choice.php'))->up();

        $this->assertSame('Stop', $resolve('STRIKEMNT'));
        $this->assertSame('2', $resolve('STRIKEMNT_ADD'));
        $this->assertModelMissing($frame);
        $this->putJson("/api/v1/config/hwlib-variables/{$add->id}", $add->fresh()->only(['code', 'label', 'group_name', 'var_type', 'is_calculated', 'formula_def']))->assertOk();
    }

    public function test_only_catalog_managers_get_in(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $this->assertTrue($manager->hasPermission('configurator.catalog.manage'));
        $this->actingAs($manager);
        $this->get('/config/admin')->assertOk()->assertSee('Test opening');
        $this->get('/config/admin-beta')->assertRedirect('/config/admin');
        $this->preview()->assertOk();

        $this->actingAs(User::factory()->create(['role' => 'viewer', 'is_active' => true]));
        $this->get('/config/admin')->assertNotFound();
        $this->getJson('/api/v1/config/admin/options')->assertForbidden();
        $this->preview()->assertForbidden();
    }
}
