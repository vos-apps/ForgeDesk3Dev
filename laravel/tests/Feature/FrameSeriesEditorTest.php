<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\ConfiguratorFrameProfile;
use App\Models\ConfiguratorFrameSeries;
use App\Models\ConfiguratorFrameSystem;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameFrameConfig;
use App\Models\DoorFrameOpeningSpec;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Configurator\FrameBomGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FrameSeriesEditorTest extends TestCase
{
    use RefreshDatabase;

    private ConfiguratorFrameSeries $series;

    private Supplier $supplier;

    private Product $part;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $system = ConfiguratorFrameSystem::create(['name' => 'Storefront', 'code' => 'SF', 'manufacturer' => 'Kawneer']);
        $this->series = ConfiguratorFrameSeries::create(['frame_system_id' => $system->id, 'name' => 'Standard', 'code' => 'STD']);
        $this->supplier = Supplier::create(['name' => 'Kawneer']);
        $this->part = Product::create(['sku' => 'EX1-C2', 'part_number' => 'EX1', 'finish' => 'C2', 'description' => 'Extrusion',
            'supplier_id' => $this->supplier->id, 'unit_cost' => 0, 'quantity_on_hand' => 0, 'quantity_committed' => 0]);
    }

    private function profile(string $role, array $extra = []): array
    {
        return $extra + ['id' => null, 'role_label' => $role, 'product_id' => $this->part->id, 'formula' => [['sign' => 1, 'var' => 'H']],
            'condition' => null, 'glass_thicknesses' => null, 'section_height' => 2, 'qty_per_opening' => 1, 'components' => []];
    }

    private function load(): array
    {
        return $this->getJson("/api/v1/config/frame-series/{$this->series->id}/editor")->assertOk()->json();
    }

    private function save(array $profiles, ?string $version = null)
    {
        return $this->putJson("/api/v1/config/frame-series/{$this->series->id}/profiles",
            ['version' => $version ?? $this->load()['version'], 'profiles' => $profiles]);
    }

    public function test_save_adds_updates_reorders_and_removes_while_keeping_ids(): void
    {
        $component = ['label' => 'Gasket', 'product_id' => $this->part->id, 'qty_type' => 'per_length', 'qty_per' => 1, 'glass_thicknesses' => [0.25],
            'fasteners' => [['label' => 'Screw', 'product_id' => $this->part->id, 'qty_per' => 2]]];
        $saved = $this->save([$this->profile('Jamb', ['components' => [$component]]), $this->profile('Door Head')])->assertOk()->json('profiles');
        $this->assertSame(['Jamb', 'Door Head'], array_column($saved, 'role_label'));
        $this->assertSame('Screw', $saved[0]['components'][0]['fasteners'][0]['label']);

        // Saving what was loaded changes nothing: same ids, same version.
        $loaded = $this->load();
        $again = $this->save($loaded['profiles'], $loaded['version'])->assertOk()->json();
        $this->assertSame($loaded['version'], $again['version']);
        $this->assertSame([0.25], $again['profiles'][0]['components'][0]['glass_thicknesses']);

        // Reorder, drop the component, add a row.
        [$jamb, $head] = $again['profiles'];
        $jamb['components'] = [];
        $after = $this->save([$head, $this->profile('Sill'), $jamb])->assertOk()->json('profiles');
        $this->assertSame(['Door Head', 'Sill', 'Jamb'], array_column($after, 'role_label'));
        $this->assertSame($jamb['id'], $after[2]['id']);
        $this->assertDatabaseCount('configurator_frame_components', 0);
        $this->assertDatabaseCount('configurator_frame_fasteners', 0);

        $this->save([])->assertOk();
        $this->assertDatabaseCount('configurator_frame_profiles', 0);
    }

    public function test_stale_foreign_and_invalid_saves_change_nothing(): void
    {
        $stale = $this->load()['version'];
        $this->save([$this->profile('Jamb')])->assertOk();
        $this->save([], $stale)->assertStatus(409);

        $other = ConfiguratorFrameSeries::create(['frame_system_id' => $this->series->frame_system_id, 'name' => 'Other', 'code' => 'O']);
        $foreign = ConfiguratorFrameProfile::create(['frame_series_id' => $other->id, 'role_label' => 'Theirs', 'product_id' => $this->part->id, 'formula' => []]);
        $this->save([$this->profile('Stolen', ['id' => $foreign->id])])->assertStatus(422);
        $this->assertSame('Theirs', $foreign->fresh()->role_label);

        $this->save([$this->profile('New'), $this->profile('Bad', ['formula' => []])])->assertStatus(422);
        $this->assertSame(['Jamb'], ConfiguratorFrameProfile::where('frame_series_id', $this->series->id)->pluck('role_label')->all());
    }

    public function test_preview_uses_conditions_and_section_heights(): void
    {
        $rows = [
            $this->profile('Door Head', ['formula' => [['sign' => 1, 'var' => 'W']], 'section_height' => 2]),
            $this->profile('Jamb', ['formula' => [['sign' => 1, 'var' => 'TH']]]),
            $this->profile('Stop', ['formula' => [['sign' => 1, 'var' => 'H'], ['sign' => -1, 'var' => 'section:Door Head']], 'condition' => 'pair']),
        ];
        $opening = ['width' => 36, 'height' => 84, 'opening_type' => 'single', 'has_transom' => false, 'has_threshold' => false];

        $res = $this->postJson('/api/v1/config/frame-series-preview', ['opening' => $opening, 'profiles' => $rows])->assertOk();
        $this->assertEquals(86, $res->json('total_height'));
        $this->assertEquals([36, 86, null], array_column($res->json('rows'), 'length'));

        $pair = $this->postJson('/api/v1/config/frame-series-preview', ['opening' => ['opening_type' => 'pair'] + $opening, 'profiles' => $rows])->assertOk();
        $this->assertEquals(82, $pair->json('rows.2.length'));
        $this->assertDatabaseCount('configurator_frame_profiles', 0);
    }

    public function test_new_part_is_created_per_finish_and_never_duplicated(): void
    {
        $payload = ['part_number' => 'KW-100', 'description' => 'Jamb', 'supplier_id' => $this->supplier->id, 'finishes' => ['C2', 'DB'], 'stock_length' => 288];
        $this->postJson('/api/v1/config/frame-parts', $payload)->assertCreated()->assertJsonCount(2, 'products');
        $this->assertEquals(288, Product::where('part_number', 'KW-100')->where('finish', 'DB')->value('configurator_length'));

        $this->postJson('/api/v1/config/frame-parts', ['part_number' => 'kw-100'] + $payload)->assertStatus(422);
        $this->postJson('/api/v1/config/frame-parts', ['part_number' => 'GSK', 'finishes' => []] + $payload)->assertCreated()->assertJsonCount(1, 'products');
    }

    public function test_glazing_options_are_the_standard_four_plus_anything_already_used(): void
    {
        $this->assertEquals([0.25, 0.375, 0.5, 1], array_column($this->load()['glazing_options'], 'value'));

        $this->save([$this->profile('Jamb', ['glass_thicknesses' => [0.4375]])])->assertOk();
        $this->assertEquals([0.25, 0.375, 0.4375, 0.5, 1], array_column($this->load()['glazing_options'], 'value'));
    }

    public function test_hinge_side_is_both_pair_jambs_and_lock_side_is_singles_only(): void
    {
        $rows = [
            $this->profile('Hinge Jamb Stop', ['jamb_side' => 'hinge', 'section_height' => 0.5]),
            $this->profile('Lock Jamb Stop', ['jamb_side' => 'lock', 'section_height' => 0.5]),
            // Formulas may name the pair's pieces, or the profile that makes them.
            $this->profile('Door Head', ['formula' => [['sign' => 1, 'var' => 'W'], ['sign' => -1, 'var' => 'section:LH Jamb Stop'], ['sign' => -1, 'var' => 'section:Hinge Jamb Stop']]]),
        ];
        $this->save($rows)->assertOk()->assertJsonPath('profiles.0.jamb_side', 'hinge');

        $cut = fn (string $type) => $this->bom($type)->map(fn ($r) => $r['part_label'])->all();
        $this->assertSame(['Hinge Jamb Stop', 'Lock Jamb Stop', 'Door Head'], $cut('single'));
        $this->assertSame(['LH Jamb Stop', 'RH Jamb Stop', 'Door Head'], $cut('pair'));
        $this->assertEquals(35, $this->bom('pair')->firstWhere('part_label', 'Door Head')['calculated_length']);
    }

    public function test_one_part_can_carry_its_own_threshold_and_transom_lengths(): void
    {
        $less = fn (float $n) => [['sign' => 1, 'var' => 'H'], ['sign' => -1, 'var' => 'fixed', 'value' => $n]];
        $variants = ['threshold' => $less(1), 'transom' => $less(2), 'transom_threshold' => $less(3)];
        $this->save([$this->profile('Hinge Jamb', ['jamb_side' => 'hinge', 'formula_variants' => $variants])])->assertOk();

        foreach ([[false, false, 84], [false, true, 83], [true, false, 82], [true, true, 81]] as [$transom, $threshold, $length]) {
            $this->assertEquals([$length, $length], $this->bom('pair', $transom, $threshold)->pluck('calculated_length')->all());
        }

        $preview = $this->postJson('/api/v1/config/frame-series-preview', [
            'opening' => ['width' => 36, 'height' => 84, 'opening_type' => 'pair', 'has_transom' => false, 'has_threshold' => true],
            'profiles' => $this->load()['profiles'],
        ])->assertOk();
        $this->assertEquals(83, $preview->json('rows.0.length'));
        $this->assertSame('threshold', $preview->json('rows.0.variant'));
        $this->assertSame(['LH Jamb', 'RH Jamb'], $preview->json('rows.0.labels'));
    }

    public function test_contradictory_jamb_and_length_settings_are_refused(): void
    {
        $h = [['sign' => 1, 'var' => 'H']];
        foreach ([
            ['jamb_side' => 'hinge', 'condition' => 'pair'],
            ['jamb_side' => 'lock', 'condition' => 'transom_pair'],
            ['jamb_side' => 'middle'],
            ['formula_variants' => ['threshold' => $h, 'transom' => $h]],
            ['formula_variants' => ['sidelite' => $h]],
            ['formula_variants' => ['threshold' => []]],
        ] as $bad) {
            $this->save([$this->profile('Jamb', $bad)])->assertStatus(422);
        }
        $this->assertDatabaseCount('configurator_frame_profiles', 0);
    }

    public function test_catalog_list_counts_openings_and_a_duplicate_can_change_duty(): void
    {
        $this->bom('single');
        $series = $this->getJson('/api/v1/config/catalog/tree')->assertOk()->json('frame_systems.0.series.0');
        $this->assertSame(1, $series['openings_count']);

        $this->postJson("/api/v1/config/frame-series/{$this->series->id}/duplicate", ['name' => 'T', 'code' => 'T', 'duty' => 'Thermal'])
            ->assertCreated()->assertJsonPath('frame_series.duty', 'Thermal');
    }

    /** Frame parts for one throwaway opening on this series. */
    private function bom(string $openingType, bool $transom = false, bool $threshold = false): \Illuminate\Support\Collection
    {
        $config = DoorFrameConfiguration::create(['business_job_id' => BusinessJob::create(['job_number' => 'J'.uniqid(), 'job_name' => 'Test'])->id,
            'job_scope' => 'frame_only', 'quantity' => 1, 'status' => 'draft', 'created_by_id' => auth()->id()]);
        DoorFrameOpeningSpec::create(['configuration_id' => $config->id, 'opening_type' => $openingType,
            'door_opening_width' => 36, 'door_opening_height' => 84, 'hinging' => 'continuous', 'finish' => 'c2']
            + ($openingType === 'pair' ? ['hand_pair' => 'rhr_active'] : ['hand_single' => 'lhr']));
        DoorFrameFrameConfig::create(['configuration_id' => $config->id, 'frame_series_id' => $this->series->id,
            'has_transom' => $transom, 'has_threshold' => $threshold, 'total_frame_height' => $transom ? 108 : null]);

        return collect(app(FrameBomGenerator::class)->generate($config->fresh())['rows']);
    }

    public function test_standard_names_are_offered_and_custom_names_can_be_saved_and_measured(): void
    {
        $this->assertContains('Lock Jamb Stop', $this->load()['standard_roles']);

        $this->save([
            $this->profile('PVC Door Stop', ['section_height' => 0.75]),
            $this->profile('Door Head', ['formula' => [['sign' => 1, 'var' => 'W'], ['sign' => -1, 'var' => 'section:PVC Door Stop']]]),
        ])->assertOk();

        $this->assertEquals(35.25, $this->bom('single')->firstWhere('part_label', 'Door Head')['calculated_length']);
    }

    public function test_the_page_renders(): void
    {
        $this->get("/config/admin/series/{$this->series->id}")->assertOk()->assertSee('Frame series editor');
    }
}
