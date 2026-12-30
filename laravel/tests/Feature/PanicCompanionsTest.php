<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibItem;
use App\Models\ConfiguratorHwlibLink;
use App\Models\ConfiguratorHwlibSet;
use App\Models\ConfiguratorHwlibSubcategory;
use App\Models\DoorFrameConfiguration;
use App\Models\User;
use App\Services\Configurator\StandardStrikes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Adding a panic brings the strike and trim chosen with it, and never a second strike (dev item #86). */
class PanicCompanionsTest extends TestCase
{
    use RefreshDatabase;

    private array $categories;

    private ConfiguratorHwlibItem $panic;

    private ConfiguratorHwlibItem $default;

    private ConfiguratorHwlibItem $other;

    private ConfiguratorHwlibItem $trim;

    private DoorFrameConfiguration $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        foreach (['Panic', 'Panic Trim', 'Strike'] as $name) {
            $this->categories[$name] = ConfiguratorHwlibCategory::firstOrCreate(['name' => $name]);
        }
        $this->default = $this->item('Strike', '299', 'VonDuprin');
        $this->other = $this->item('Strike', '1439', 'Von Duprin');
        $this->trim = $this->item('Panic Trim', '998L', 'VonDuprin');
        $this->panic = $this->item('Panic', '98', 'VonDuprin', ['default_strike_item_id' => $this->default->id]);
        $this->config = DoorFrameConfiguration::create([
            'business_job_id' => BusinessJob::create(['job_number' => 'PC1', 'job_name' => 'PC'])->id,
            'job_scope' => 'door_and_frame', 'quantity' => 1, 'status' => 'draft',
        ]);
    }

    private function item(string $category, string $name, string $maker, array $extra = []): ConfiguratorHwlibItem
    {
        return ConfiguratorHwlibItem::create(['category_id' => $this->categories[$category]->id, 'name' => $name, 'manufacturer' => $maker] + $extra);
    }

    private function add(array $data)
    {
        return $this->postJson("/api/v1/door-frame-configurations/{$this->config->id}/hardware-links", $data);
    }

    private function linked(): array
    {
        return ConfiguratorHwlibLink::with('item')->where('configuration_id', $this->config->id)->get()->pluck('item.name')->sort(SORT_STRING)->values()->all();
    }

    private function partsList(): array
    {
        $links = ConfiguratorHwlibLink::with('item')->where('configuration_id', $this->config->id)->get();

        return StandardStrikes::withDefaults($this->config, $links)->pluck('item.name')->sort(SORT_STRING)->values()->all();
    }

    public function test_the_chosen_strike_and_trim_replace_the_default(): void
    {
        $this->add(['item_id' => $this->panic->id, 'strike_item_id' => $this->other->id, 'trim_item_id' => $this->trim->id])->assertCreated();

        $this->assertSame(['1439', '98', '998L'], $this->linked());
        $this->assertSame($this->linked(), $this->partsList());
    }

    public function test_the_default_strike_is_still_added_when_nothing_is_chosen(): void
    {
        $this->add(['item_id' => $this->panic->id])->assertCreated();

        $this->assertSame(['299', '98'], $this->linked());
    }

    public function test_choosing_the_default_adds_it_once(): void
    {
        $this->add(['item_id' => $this->panic->id, 'strike_item_id' => $this->default->id])->assertCreated();

        $this->assertSame(['299', '98'], $this->linked());
    }

    public function test_another_makers_strike_replaces_the_default_only_when_picked_with_the_panic(): void
    {
        $electric = $this->item('Strike', '9400', 'HES');
        foreach ([$this->panic, $electric] as $item) {
            ConfiguratorHwlibLink::create(['configuration_id' => $this->config->id, 'item_id' => $item->id, 'quantity' => 1, 'series' => 'Standard', 'leaf' => 'both']);
        }
        $this->assertSame(['299', '9400', '98'], $this->partsList());

        ConfiguratorHwlibLink::where('item_id', $this->panic->id)->delete();
        $this->add(['item_id' => $this->panic->id, 'strike_item_id' => $electric->id])->assertCreated(); // already there, now picked
        $this->assertSame(['9400', '98'], $this->partsList());

        ConfiguratorHwlibLink::query()->delete();
        $this->add(['item_id' => $this->panic->id, 'strike_item_id' => $electric->id])->assertCreated();
        $this->assertSame(['9400', '98'], $this->linked());
        $this->assertSame(['9400', '98'], $this->partsList());
    }

    public function test_a_set_remembers_another_makers_strike_through_edits_and_copies(): void
    {
        $electric = $this->item('Strike', '9400', 'HES');
        $set = ConfiguratorHwlibSet::create(['business_job_id' => $this->config->business_job_id, 'name' => 'S']);
        $row = fn ($item) => ['item_id' => $item->id, 'quantity' => 1, 'series' => 'Standard', 'leaf' => 'both'];
        $url = "/api/v1/config/hwlib-sets/{$set->id}";
        $this->putJson("{$url}/items", ['items' => [$row($this->panic), $row($electric) + ['for_panic' => true]]])->assertOk();
        $this->putJson("{$url}/items", ['items' => [$row($this->panic), $row($electric)]])->assertOk(); // saved again by an editor

        $copy = ConfiguratorHwlibSet::find($this->postJson("{$url}/duplicate")->assertCreated()->json('set.id'));
        foreach ([$set, $copy] as $applied) {
            $this->postJson("/api/v1/config/hwlib-sets/{$applied->id}/apply", ['configuration_ids' => [$this->config->id]])->assertOk();
            $this->assertSame(['9400', '98'], $this->partsList());
        }
    }

    public function test_a_strike_on_the_other_leaf_leaves_this_leafs_default(): void
    {
        foreach ([[$this->panic, 'active'], [$this->panic, 'inactive'], [$this->other, 'active']] as [$item, $leaf]) {
            ConfiguratorHwlibLink::create(['configuration_id' => $this->config->id, 'item_id' => $item->id, 'quantity' => 1, 'series' => 'Standard', 'leaf' => $leaf]);
        }
        $links = StandardStrikes::withDefaults($this->config, ConfiguratorHwlibLink::with('item')->where('configuration_id', $this->config->id)->get());

        $this->assertSame(['inactive'], $links->where('item_id', $this->default->id)->pluck('leaf')->values()->all());
    }

    public function test_rejects_a_companion_from_the_wrong_category_and_adds_nothing(): void
    {
        $this->add(['item_id' => $this->panic->id, 'trim_item_id' => $this->other->id])->assertUnprocessable()->assertJsonValidationErrors('trim_item_id');
        $this->add(['item_id' => $this->trim->id, 'strike_item_id' => $this->other->id])->assertUnprocessable()->assertJsonValidationErrors('item_id');

        $this->assertSame([], $this->linked());
    }

    public function test_strike_types_are_saved_and_checked(): void
    {
        $url = "/api/v1/config/hwlib-items/{$this->other->id}";
        $data = ['category_id' => $this->categories['Strike']->id, 'name' => '1439'];

        $this->putJson($url, $data + ['strike_types' => ['Rim', 'Mortise']])->assertOk();
        $this->assertSame(['Rim', 'Mortise'], $this->other->fresh()->strike_types);
        $this->putJson($url, $data + ['strike_types' => ['Bogus']])->assertUnprocessable();
    }

    public function test_the_migration_moves_the_trim_and_types_the_default_strikes(): void
    {
        $migration = require database_path('migrations/2026_12_30_000002_separate_panic_trim_and_type_strikes.php');
        $migration->down();
        $panics = ConfiguratorHwlibCategory::where('name', 'Panic')->value('id');
        $rim = ConfiguratorHwlibSubcategory::firstOrCreate(['category_id' => $panics, 'name' => 'Rim']);
        $this->panic->update(['subcategory_id' => $rim->id]);
        $this->trim->update(['name' => 'M998L']);
        $this->assertSame($panics, $this->trim->fresh()->category_id);

        $migration->up();

        $this->assertSame('Panic Trim', $this->trim->fresh()->category->name);
        $this->assertSame('Panic', $this->panic->fresh()->category->name);
        $this->assertSame('["Rim"]', DB::table('configurator_hwlib_items')->where('id', $this->default->id)->value('strike_types'));
        $this->assertNull($this->other->fresh()->strike_types);
    }
}
