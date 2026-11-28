<?php

namespace Tests\Feature;

use App\Models\ConfiguratorFrameProfile;
use App\Models\ConfiguratorFrameSeries;
use App\Models\ConfiguratorFrameSystem;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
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

    public function test_the_page_renders(): void
    {
        $this->get("/config/admin/series/{$this->series->id}")->assertOk()->assertSee('Frame series editor');
    }
}
