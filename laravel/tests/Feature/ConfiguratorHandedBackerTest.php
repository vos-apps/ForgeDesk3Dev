<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\ConfiguratorHwlibBacker;
use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibItem;
use App\Models\ConfiguratorHwlibItemBacker;
use App\Models\ConfiguratorHwlibLink;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameOpeningSpec;
use App\Models\User;
use App\Services\Configurator\BackerSelection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Shims that differ by hand: a Rixson 6-336's thermal frame shim is CP6TFL1 on LH / RHR doors, CP6TFR1 on RH / LHR. */
class ConfiguratorHandedBackerTest extends TestCase
{
    use RefreshDatabase;

    private BackerSelection $selection;

    private ConfiguratorHwlibItem $pivot;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Sanctum::actingAs($this->user, ['*']);
        $this->selection = new BackerSelection;
        $category = ConfiguratorHwlibCategory::create(['name' => 'Pivots']);
        $this->pivot = ConfiguratorHwlibItem::create(['category_id' => $category->id, 'name' => 'Rixson 6-336']);

        $this->shim('Standard', 'door', 'CP6D1X', 2);
        $this->shim('Standard', 'frame', 'CP6F1', 1);
        $this->shim('Thermal', 'door', 'CP6D1X', 2);
        $this->shim('Thermal', 'frame', 'CP6TFL1', 1, 'L');
        $this->shim('Thermal', 'frame', 'CP6TFR1', 1, 'R');
    }

    private function shim(string $duty, string $side, string $pn, float $qty, ?string $hand = null): void
    {
        $backer = ConfiguratorHwlibBacker::firstOrCreate(['pn' => $pn], ['manufacturer' => 'Tubelite']);
        ConfiguratorHwlibItemBacker::create(['item_id' => $this->pivot->id, 'side' => $side, 'series' => $duty,
            'manufacturer' => 'Tubelite', 'backer_id' => $backer->id, 'qty' => $qty, 'hand' => $hand]);
    }

    private function opening(array $hand, string $hinging = 'pivot_offset'): DoorFrameConfiguration
    {
        $config = DoorFrameConfiguration::create([
            'business_job_id' => BusinessJob::create(['job_number' => 'J'.uniqid(), 'job_name' => 'Test'])->id,
            'job_scope' => 'door_only', 'quantity' => 1, 'status' => 'draft', 'created_by_id' => $this->user->id,
        ]);
        DoorFrameOpeningSpec::create($hand + ['configuration_id' => $config->id, 'door_opening_width' => 72,
            'door_opening_height' => 84, 'hinging' => $hinging, 'finish' => 'c2']);

        return $config->fresh();
    }

    private function link(DoorFrameConfiguration $config, string $leaf = 'both'): ConfiguratorHwlibLink
    {
        return ConfiguratorHwlibLink::firstOrCreate(['configuration_id' => $config->id, 'item_id' => $this->pivot->id, 'leaf' => $leaf],
            ['quantity' => 1, 'series' => 'Thermal']);
    }

    /** @return array<string, float> pn => qty per link quantity */
    private function frame(DoorFrameConfiguration $config, ConfiguratorHwlibLink $link, ?string $leaf = null): array
    {
        return $this->selection->rows($config, $link, 'frame', $leaf)
            ->mapWithKeys(fn ($r) => [$r->backer->pn => (float) $r->qty])->all();
    }

    public function test_single_doors_get_the_frame_shim_for_their_hand(): void
    {
        foreach (['lh_inswing' => 'CP6TFL1', 'rhr' => 'CP6TFL1', 'rh_inswing' => 'CP6TFR1', 'lhr' => 'CP6TFR1'] as $hand => $pn) {
            $config = $this->opening(['opening_type' => 'single', 'hand_single' => $hand]);
            $link = $this->link($config);
            $this->assertSame([$pn => 1.0], $this->frame($config, $link), $hand);
            $this->assertNull($this->selection->missingWarning($config, $link, 'frame'));
            // Unhanded rows still go on every door.
            $this->assertSame(['CP6D1X'], $this->selection->rows($config, $link, 'door')->map(fn ($r) => $r->backer->pn)->all());
        }
    }

    public function test_a_pair_gets_one_of_each_hand_and_each_leaf_its_own(): void
    {
        $config = $this->opening(['opening_type' => 'pair', 'hand_pair' => 'rhr_active']);

        // Both leaves: callers multiply by the doubled link quantity, so each hand's share is halved.
        $this->assertSame(['CP6TFL1' => 0.5, 'CP6TFR1' => 0.5], $this->frame($config, $this->link($config)));
        // RHRA: the active leaf is RHR (LH / RHR shim), the inactive one LHR.
        $this->assertSame(['CP6TFL1' => 1.0], $this->frame($config, $this->link($config, 'active')));
        $this->assertSame(['CP6TFR1' => 1.0], $this->frame($config, $this->link($config, 'inactive')));
        $this->assertSame(['CP6TFR1' => 1.0], $this->frame($config, $this->link($config), 'inactive'));

        $lhra = $this->opening(['opening_type' => 'pair', 'hand_pair' => 'lhra_active']);
        $this->assertSame(['CP6TFR1' => 1.0], $this->frame($lhra, $this->link($lhra, 'active')));
    }

    public function test_a_missing_hand_warns(): void
    {
        ConfiguratorHwlibItemBacker::where('hand', 'R')->delete();

        $config = $this->opening(['opening_type' => 'pair', 'hand_pair' => 'rhr_active']);
        $link = $this->link($config);
        $this->assertSame(['CP6TFL1' => 0.5], $this->frame($config, $link));
        $this->assertStringContainsString('No RH / LHR Thermal frame backer', $this->selection->missingWarning($config, $link, 'frame'));

        $lhr = $this->opening(['opening_type' => 'single', 'hand_single' => 'lhr']);
        $this->assertSame([], $this->frame($lhr, $this->link($lhr)));
        $this->assertNotNull($this->selection->missingWarning($lhr, $this->link($lhr), 'frame'));
    }

    public function test_center_pivots_take_only_unhanded_backers(): void
    {
        $config = $this->opening(['opening_type' => 'single', 'hand_single' => 'lhr'], 'pivot_center');
        $link = $this->link($config);
        $this->assertSame([], $this->frame($config, $link));
        $this->assertSame(['CP6D1X'], $this->selection->rows($config, $link, 'door')->map(fn ($r) => $r->backer->pn)->all());
    }

    public function test_the_hand_is_saved_by_the_api_and_kept_on_resave(): void
    {
        $backer = ConfiguratorHwlibBacker::where('pn', 'CP6TFR1')->first();
        $row = ['side' => 'frame', 'series' => 'Thermal', 'backer_id' => $backer->id, 'qty' => 1, 'hand' => 'R'];

        $this->putJson("/api/v1/config/hwlib-items/{$this->pivot->id}/backers", ['backers' => [$row]])->assertOk();
        $this->assertSame('R', ConfiguratorHwlibItemBacker::where('item_id', $this->pivot->id)->sole()->hand);

        $this->putJson("/api/v1/config/hwlib-items/{$this->pivot->id}/backers", ['backers' => [['hand' => 'X'] + $row]])
            ->assertStatus(422);
    }
}
