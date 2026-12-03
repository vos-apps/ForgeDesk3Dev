<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\ConfiguratorDoorType;
use App\Models\ConfiguratorRail;
use App\Models\ConfiguratorRailLug;
use App\Models\ConfiguratorTieRod;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameConfigurationDoor;
use App\Models\DoorFrameDoorConfig;
use App\Models\DoorFrameOpeningSpec;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Configurator\DoorBomGenerator;
use App\Services\Configurator\PackageReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A pair whose leaves aren't the same width, e.g. a 72" opening as 24" active + 48" inactive. */
class UnequalPairTest extends TestCase
{
    use RefreshDatabase;

    /** Rail length = leaf width - (two 3.5" stiles + 0.1875). */
    private const DEDUCT = 7.1875;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        \App\Models\ConfiguratorSetting::current()->update(['bottom_gap' => 0.6875]);

        $supplier = Supplier::create(['name' => 'Tubelite']);
        foreach (['UP-BEV', 'UP-RAB', 'UP-AST', 'UP-INA', 'UP-TOP', 'UP-BOT', 'E1152', 'UP-LUG'] as $pn) {
            Product::firstOrCreate(['part_number' => $pn, 'finish' => 'C2'], ['sku' => "{$pn}-C2", 'description' => $pn, 'supplier_id' => $supplier->id,
                'unit_cost' => 1, 'quantity_on_hand' => 0, 'quantity_committed' => 0]);
        }
        ConfiguratorDoorType::updateOrCreate(['series' => 'STANDARD', 'stile_name' => 'UP STILE'], ['stile_height' => 3.5,
            'bev_pn' => 'UP-BEV', 'rab_pn' => 'UP-RAB', 'ast_pn' => 'UP-AST', 'inact_pn' => 'UP-INA']);
        ConfiguratorRail::updateOrCreate(['rail_type' => 'top', 'label' => 'UPT'], ['std_pn' => 'UP-TOP', 'value_in' => 3.5]);
        ConfiguratorRail::updateOrCreate(['rail_type' => 'bot', 'label' => 'UPB'], ['std_pn' => 'UP-BOT', 'value_in' => 10]);
        ConfiguratorRailLug::updateOrCreate(['rail_pn' => 'UP-TOP'], ['lug_pn' => 'UP-LUG']);
    }

    private function pair(?float $activeWidth, array $tags = ['101']): DoorFrameConfiguration
    {
        $config = DoorFrameConfiguration::create(['business_job_id' => BusinessJob::create(['job_number' => 'U'.uniqid(), 'job_name' => 'U'])->id,
            'job_scope' => 'door_only', 'status' => 'draft', 'quantity' => count($tags), 'created_by_id' => auth()->id()]);
        foreach ($tags as $tag) {
            DoorFrameConfigurationDoor::create(['configuration_id' => $config->id, 'door_tag' => $tag]);
        }
        DoorFrameOpeningSpec::create(['configuration_id' => $config->id, 'opening_type' => 'pair', 'hand_pair' => 'rhr_active',
            'door_opening_width' => 72, 'door_opening_height' => 96, 'active_leaf_width' => $activeWidth, 'hinging' => 'continuous', 'finish' => 'c2']);
        DoorFrameDoorConfig::create(['configuration_id' => $config->id, 'door_series' => 'STANDARD', 'stile_width' => 'UP STILE',
            'top_rail_label' => 'UPT', 'bot_rail_label' => 'UPB', 'mid_qty' => 0, 'leaf_type' => 'single']);

        return $config->fresh();
    }

    private function rows(DoorFrameConfiguration $config): Collection
    {
        return collect(app(DoorBomGenerator::class)->generate($config->fresh(['doorConfigs', 'openingSpecs', 'doors']))['rows']);
    }

    public function test_each_leaf_is_cut_to_its_own_width_and_shared_pieces_stay_together(): void
    {
        $rows = $this->rows($this->pair(24));
        $rail = fn (string $leaf) => $rows->where('part_label', 'Top Rail')->firstWhere('part_leaf', $leaf);

        $this->assertEquals(24 - self::DEDUCT, $rail('active')['calculated_length']);
        $this->assertEquals(48 - self::DEDUCT, $rail('inactive')['calculated_length']);
        $this->assertEquals([1, 1], [$rail('active')['quantity'], $rail('inactive')['quantity']]);

        // The hinge stile doesn't depend on width: one row for the pair, no leaf.
        $hinge = $rows->where('part_label', 'Hinge Stile');
        $this->assertCount(1, $hinge);
        $this->assertNull($hinge->first()['part_leaf']);
        $this->assertEquals(2, $hinge->first()['quantity']);
        $this->assertSame('active', $rows->firstWhere('part_label', 'Astragal')['part_leaf']);
        $this->assertSame('inactive', $rows->firstWhere('part_label', 'Inactive Meeting Stile')['part_leaf']);
    }

    public function test_equal_pairs_are_built_exactly_as_before(): void
    {
        foreach ([null, 36.0] as $width) {
            $rows = $this->rows($this->pair($width));
            $this->assertCount(1, $rows->where('part_label', 'Top Rail'));
            $this->assertEquals([36 - self::DEDUCT, 2], [$rows->firstWhere('part_label', 'Top Rail')['calculated_length'], $rows->firstWhere('part_label', 'Top Rail')['quantity']]);
            $this->assertEmpty($rows->pluck('part_leaf')->filter());
        }
    }

    public function test_a_leaf_too_narrow_to_build_is_refused(): void
    {
        $this->expectExceptionMessage('The active leaf is too narrow');
        $this->rows($this->pair(6));
    }

    public function test_parts_are_saved_with_their_leaf_and_each_door_sheet_gets_only_its_own(): void
    {
        foreach ([['101'], ['101', '102']] as $tags) {
            $config = $this->pair(24, $tags);
            $this->postJson("/api/v1/door-frame-configurations/{$config->id}/door-parts/generate")->assertOk();
            $detail = $this->getJson("/api/v1/door-frame-configurations/{$config->id}")->json('configuration');
            $this->assertSame('Active 24" / Inactive 48"', $detail['opening_specs']['leaf_widths_label']);
            $this->assertEqualsCanonicalizing(['active', 'inactive'], collect($detail['door_config']['parts'])->where('part_label', 'Top Rail')->pluck('leaf')->all());

            $package = app(PackageReportService::class)->build(DoorFrameConfiguration::whereKey($config->id)->get());
            $sheets = collect($package['records'])->where('kind', 'door');
            foreach ($sheets as $sheet) {
                // RHR active: the RH leaf is the 24" one.
                $expected = str_contains($sheet['title'], 'RH LEAF') ? 24 : 48;
                $rails = collect($sheet['data']['extrusion'])->where(0, 'Top Rail');
                $this->assertCount(1, $rails, $sheet['title']);
                $this->assertStringContainsString(rtrim(rtrim(number_format($expected - self::DEDUCT, 4), '0'), '.'), $rails->first()[3]);
                $this->assertContains(['LEAF OPENING', $expected.'" (unequal pair)'], $sheet['pills']);
            }
            // Nothing lost or doubled between the sheets and the saved parts.
            $saved = $config->fresh('doorConfigs.parts')->doorConfigs->flatMap->parts->where('source_type', 'extrusion')->sum('quantity');
            $this->assertEquals($saved, $sheets->sum(fn ($s) => collect($s['data']['extrusion'])->sum(fn ($r) => (float) $r[2])), implode(',', $tags));
        }
    }

    public function test_a_leaf_without_a_tie_rod_is_reported(): void
    {
        $config = $this->pair(24);
        ConfiguratorDoorType::updateOrCreate(['series' => 'STANDARD', 'stile_name' => 'WIDE STILE'], ['stile_height' => 5, 'bev_pn' => 'UP-BEV', 'rab_pn' => 'UP-RAB']);
        ConfiguratorTieRod::create(['series' => 'WIDE STILE', 'pn' => 'P022R', 'min_len' => 42, 'max_len' => 48]);
        $config->doorConfigs()->update(['stile_width' => 'WIDE STILE']);
        $res = $this->postJson("/api/v1/door-frame-configurations/{$config->id}/door-parts/generate")->assertOk();
        $this->assertNotEmpty(preg_grep('/No tie rod covers the active leaf width of 24"/', $res->json('warnings')));

        $warnings = $this->getJson("/api/v1/door-frame-configurations/{$config->id}/release-preflight")->assertOk()->json('warnings');
        $this->assertNotEmpty(preg_grep('/missing tie rods/', $warnings));
    }

    public function test_a_door_built_without_tie_rods_gets_no_nuts_and_no_warnings(): void
    {
        $supplier = Supplier::first();
        foreach (['S081', 'P022V'] as $pn) {
            Product::firstOrCreate(['part_number' => $pn, 'finish' => '0R'], ['sku' => "{$pn}-0R", 'description' => $pn, 'supplier_id' => $supplier->id,
                'unit_cost' => 1, 'quantity_on_hand' => 0, 'quantity_committed' => 0]);
        }
        // Over 48" used to fall back to a rod for every stile.
        foreach ([[24, 72], [null, 72], [null, 110]] as [$active, $width]) {
            $config = $this->pair($active);
            $config->openingSpecs->update(['door_opening_width' => $width]);
            $res = $this->postJson("/api/v1/door-frame-configurations/{$config->id}/door-parts/generate")->assertOk();
            $this->assertEmpty(preg_grep('/Tie Rod/', array_column($res->json('parts'), 'part_label')));
            $this->assertEmpty(preg_grep('/tie rod/', $res->json('warnings')));
            $this->assertEmpty(preg_grep('/tie rod/', $this->getJson("/api/v1/door-frame-configurations/{$config->id}/release-preflight")->json('warnings')));
        }

        // A stile that does use them still gets two nuts per rod.
        ConfiguratorDoorType::updateOrCreate(['series' => 'STANDARD', 'stile_name' => 'WIDE STILE'], ['stile_height' => 5, 'bev_pn' => 'UP-BEV', 'rab_pn' => 'UP-RAB']);
        ConfiguratorTieRod::create(['series' => 'WIDE STILE', 'pn' => 'P022V', 'min_len' => 30, 'max_len' => 36]);
        $config = $this->pair(null);
        $config->doorConfigs()->update(['stile_width' => 'WIDE STILE']);
        $rows = $this->rows($config);
        $this->assertEquals([4, 8], [$rows->firstWhere('part_label', 'Tie Rod')['quantity'], $rows->firstWhere('part_label', 'Tie Rod Nuts')['quantity']]);
    }

    public function test_the_opening_form_saves_checks_and_clears_the_leaf_width(): void
    {
        $config = $this->pair(null);
        $save = fn (array $extra) => $this->putJson("/api/v1/door-frame-configurations/{$config->id}/opening-specs", $extra + [
            'opening_type' => 'pair', 'hand_pair' => 'rhr_active', 'door_opening_width' => 72, 'door_opening_height' => 96, 'hinging' => 'continuous', 'finish' => 'c2']);

        $save(['active_leaf_width' => 24])->assertOk();
        $this->assertEquals(48, $config->fresh()->openingSpecs->leafWidth('inactive'));
        $save([])->assertOk(); // a caller that doesn't send it leaves it alone
        $this->assertTrue($config->fresh()->openingSpecs->isUnequalPair());
        foreach ([72, 80, 0, -1] as $bad) {
            $save(['active_leaf_width' => $bad])->assertStatus(422);
        }
        // Narrowing the opening past the stored leaf is refused rather than silently changing it.
        $save(['door_opening_width' => 20])->assertStatus(422);
        $this->assertEquals(72, $config->fresh()->openingSpecs->door_opening_width);

        $save(['active_leaf_width' => null])->assertOk();
        $this->assertFalse($config->fresh()->openingSpecs->isUnequalPair());

        $save(['active_leaf_width' => 24])->assertOk();
        $save(['opening_type' => 'single', 'hand_single' => 'lhr', 'door_opening_width' => 36])->assertOk();
        $this->assertNull($config->fresh()->openingSpecs->active_leaf_width);
    }
}
