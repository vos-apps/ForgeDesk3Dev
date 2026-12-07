<?php

namespace Tests\Feature;

use App\Models\ConfiguratorFrameSeries;
use App\Models\ConfiguratorFrameSystem;
use App\Models\ConfiguratorHwlibBacker;
use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibItem;
use App\Models\ConfiguratorHwlibItemBacker;
use App\Models\ConfiguratorHwlibLink;
use App\Models\ConfiguratorHwlibSet;
use App\Models\ConfiguratorHwlibSetItem;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameDoorConfig;
use App\Models\DoorFrameFrameConfig;
use App\Models\DoorFrameOpeningSpec;
use App\Models\User;
use App\Services\Configurator\BackerSelection;
use App\Services\Configurator\DoorBomGenerator;
use App\Services\Configurator\HwlibSetSync;
use App\Services\Configurator\PackageReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/** Which manufacturer's and duty's backers an opening gets. */
class ConfiguratorBackerSelectionTest extends TestCase
{
    use RefreshDatabase;

    private BackerSelection $selection;

    private ConfiguratorHwlibItem $hinge;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Sanctum::actingAs($this->user, ['*']);
        $this->selection = new BackerSelection;
        $category = ConfiguratorHwlibCategory::create(['name' => 'Hinges']);
        $this->hinge = ConfiguratorHwlibItem::create(['category_id' => $category->id, 'name' => 'Butt Hinge']);

        foreach ([['Tubelite', 'Standard', 'TU-STD'], ['Tubelite', 'Thermal', 'TU-THM'], ['Kawneer', 'Standard', 'KW-STD']] as [$maker, $duty, $pn]) {
            foreach (BackerSelection::SIDES as $side) {
                $this->addBacker($maker, $duty, $side, "{$pn}-{$side}");
            }
        }
    }

    private function addBacker(string $maker, string $duty, string $side, string $pn): void
    {
        $backer = ConfiguratorHwlibBacker::create(['pn' => $pn, 'manufacturer' => $maker]);
        ConfiguratorHwlibItemBacker::create(['item_id' => $this->hinge->id, 'side' => $side, 'series' => $duty,
            'manufacturer' => $maker, 'backer_id' => $backer->id, 'qty' => 3]);
    }

    private function opening(string $scope, ?array $system = null, ?string $doorSeries = null, array $specs = []): DoorFrameConfiguration
    {
        $config = DoorFrameConfiguration::create([
            'business_job_id' => \App\Models\BusinessJob::create(['job_number' => 'J'.uniqid(), 'job_name' => 'Test'])->id,
            'job_scope' => $scope, 'quantity' => 1, 'status' => 'draft', 'created_by_id' => $this->user->id,
        ]);
        DoorFrameOpeningSpec::create($specs + ['configuration_id' => $config->id, 'opening_type' => 'single', 'hand_single' => 'lhr',
            'door_opening_width' => 36, 'door_opening_height' => 84, 'hinging' => 'continuous', 'finish' => 'c2']);
        if ($system) {
            $sys = ConfiguratorFrameSystem::create(['name' => 'Sys', 'code' => 'S'.uniqid(), 'manufacturer' => $system['manufacturer'] ?? 'Tubelite']);
            $series = ConfiguratorFrameSeries::create(['frame_system_id' => $sys->id, 'name' => 'Standard', 'code' => 'STD', 'duty' => $system['duty'] ?? 'Standard']);
            DoorFrameFrameConfig::create(['configuration_id' => $config->id, 'frame_series_id' => $series->id, 'has_transom' => false, 'has_threshold' => false]);
        }
        if ($doorSeries) {
            DoorFrameDoorConfig::create(['configuration_id' => $config->id, 'door_series' => $doorSeries, 'stile_width' => 'NARROW STILE', 'leaf_type' => 'single']);
        }

        return $config->fresh();
    }

    private function link(DoorFrameConfiguration $config, array $extra = []): ConfiguratorHwlibLink
    {
        return ConfiguratorHwlibLink::create($extra + ['configuration_id' => $config->id, 'item_id' => $this->hinge->id,
            'quantity' => 1, 'series' => 'Standard', 'leaf' => 'both']);
    }

    /** @return array<int, string> */
    private function pns(DoorFrameConfiguration $config, ConfiguratorHwlibLink $link, string $side): array
    {
        return $this->selection->rows($config->fresh(), $link->fresh(), $side)->map(fn ($r) => $r->backer->pn)->all();
    }

    public function test_existing_style_opening_gets_tubelite_standard(): void
    {
        $config = $this->opening('door_and_frame', ['duty' => 'Standard'], 'STANDARD');

        $this->assertSame(['TU-STD-door'], $this->pns($config, $this->link($config), 'door'));
    }

    public function test_frame_sets_manufacturer_and_each_side_uses_its_own_duty(): void
    {
        $config = $this->opening('door_and_frame', ['manufacturer' => 'Tubelite', 'duty' => 'Standard'], 'THERMAL');
        $link = $this->link($config);

        $this->assertSame(['TU-THM-door'], $this->pns($config, $link, 'door'));
        $this->assertSame(['TU-STD-frame'], $this->pns($config, $link, 'frame'));
        $this->assertStringContainsString('Thermal', $this->selection->dutyMismatchWarning($config));

        $kawneer = $this->opening('door_and_frame', ['manufacturer' => 'Kawneer'], 'STANDARD', ['manufacturer' => 'Tubelite']);
        $this->assertSame('Kawneer', $this->selection->manufacturer($kawneer));
        $this->assertSame(['KW-STD-frame'], $this->pns($kawneer, $this->link($kawneer), 'frame'));
    }

    public function test_series_in_one_system_carry_their_own_duty(): void
    {
        $config = $this->opening('frame_only', ['duty' => 'Standard']);
        $link = $this->link($config);
        $this->assertSame(['TU-STD-frame'], $this->pns($config, $link, 'frame'));

        $thermal = ConfiguratorFrameSeries::create(['frame_system_id' => $config->frameConfig->frameSeries->frame_system_id,
            'name' => 'Thermal', 'code' => 'THM', 'duty' => 'Thermal']);
        $config->frameConfig->update(['frame_series_id' => $thermal->id]);

        $this->assertSame(['TU-THM-frame'], $this->pns($config, $link, 'frame'));
    }

    public function test_tubelite_backers_can_be_chosen_per_opening_and_overridden_per_item(): void
    {
        $config = $this->opening('door_only', null, 'STANDARD', ['manufacturer' => 'Kawneer', 'backer_manufacturer' => 'Tubelite']);
        $link = $this->link($config);
        $this->assertSame(['TU-STD-door'], $this->pns($config, $link, 'door'));

        $link->update(['backer_manufacturer' => 'Kawneer']);
        $this->assertSame(['KW-STD-door'], $this->pns($config, $link, 'door'));
    }

    public function test_kawneer_if_available_falls_back_to_tubelite(): void
    {
        $config = $this->opening('door_only', null, 'STANDARD', ['backer_manufacturer' => BackerSelection::KAWNEER_IF_AVAILABLE]);
        $link = $this->link($config);
        $this->assertSame(['KW-STD-door'], $this->pns($config, $link, 'door'));

        // Kawneer has no Thermal backer for this item, so Tubelite's is used.
        $config = $this->opening('door_only', null, 'THERMAL', ['backer_manufacturer' => BackerSelection::KAWNEER_IF_AVAILABLE]);
        $link = $this->link($config);
        $this->assertSame(['TU-THM-door'], $this->pns($config, $link, 'door'));

        // Neither has a Heavy Duty one.
        $config = $this->opening('door_only', null, 'MONUMENTAL', ['backer_manufacturer' => BackerSelection::KAWNEER_IF_AVAILABLE]);
        $link = $this->link($config);
        $this->assertSame([], $this->pns($config, $link, 'door'));
        $this->assertStringContainsString('No Kawneer or Tubelite Heavy Duty door backer', $this->selection->missingWarning($config, $link, 'door'));

        $this->putJson("/api/v1/door-frame-configurations/{$config->id}/hardware-links/{$link->id}", ['backer_manufacturer' => BackerSelection::KAWNEER_IF_AVAILABLE])
            ->assertOk();
    }

    public function test_kawneer_openings_default_to_kawneer_if_available(): void
    {
        $config = $this->opening('door_only', null, 'THERMAL', ['manufacturer' => 'Kawneer']);
        $link = $this->link($config);
        $this->assertSame(BackerSelection::KAWNEER_IF_AVAILABLE, $this->selection->backerManufacturer($config, $link));
        $this->assertSame(['TU-THM-door'], $this->pns($config, $link, 'door'));

        $config = $this->opening('door_and_frame', ['manufacturer' => 'Kawneer'], 'STANDARD');
        $this->assertSame(['KW-STD-frame'], $this->pns($config, $this->link($config), 'frame'));
    }

    public function test_printed_package_builds_and_lists_the_chosen_backers(): void
    {
        // An item with no side-specific prep values is placed on a sheet by its backers.
        $config = $this->opening('door_and_frame', ['manufacturer' => 'Kawneer'], 'STANDARD');
        $this->link($config);

        $package = app(PackageReportService::class)->build(DoorFrameConfiguration::whereKey($config->id)->get());

        foreach ($package['records'] as $sheet) {
            $this->assertSame("KW-STD-{$sheet['kind']}", $sheet['data']['hwlib_backers'][0][1]);
        }
        $this->assertCount(2, $package['records']);
        $this->assertSame(['KW-STD-door', 'KW-STD-frame'], collect($package['bom'])->where(0, 'Backer')->pluck(4)->all());
    }

    public function test_missing_backer_warns_and_is_not_substituted(): void
    {
        $config = $this->opening('door_only', null, 'THERMAL', ['manufacturer' => 'Kawneer']);
        $link = $this->link($config);

        $link->update(['backer_manufacturer' => 'Kawneer']);
        $this->assertSame([], $this->pns($config, $link, 'door'));
        $this->assertStringContainsString('No Kawneer Thermal door backer', $this->selection->missingWarning($config, $link, 'door'));

        // An item that takes no backer on a side at all is left alone.
        ConfiguratorHwlibItemBacker::where('side', 'frame')->delete();
        $this->assertNull($this->selection->missingWarning($config, $link, 'frame'));
    }

    public function test_door_bom_is_refused_for_a_manufacturer_without_a_door_catalog(): void
    {
        $config = $this->opening('door_only', null, 'STANDARD', ['manufacturer' => 'Kawneer']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("There are no Kawneer doors in the door catalog yet");
        app(DoorBomGenerator::class)->generate($config);
    }

    public function test_per_item_choice_saves_without_detaching_a_set_and_survives_resync(): void
    {
        $config = $this->opening('door_only', null, 'STANDARD');
        $set = ConfiguratorHwlibSet::create(['name' => 'A', 'business_job_id' => $config->business_job_id]);
        ConfiguratorHwlibSetItem::create(['set_id' => $set->id, 'item_id' => $this->hinge->id, 'quantity' => 1, 'series' => 'Standard', 'leaf' => 'both']);
        $link = $this->link($config, ['source_set_id' => $set->id]);

        $this->putJson("/api/v1/door-frame-configurations/{$config->id}/hardware-links/{$link->id}", ['backer_manufacturer' => 'Kawneer'])
            ->assertOk()->assertJsonPath('hardware_link.source_set_id', $set->id);

        app(HwlibSetSync::class)->materialize($set->load('setItems.values', 'setItems.functions'), $config);
        $this->assertSame('Kawneer', ConfiguratorHwlibLink::where('configuration_id', $config->id)->sole()->backer_manufacturer);
    }

    public function test_item_backers_and_frame_tags_are_saved_by_the_api(): void
    {
        $backer = ConfiguratorHwlibBacker::first();
        $row = ['side' => 'door', 'series' => 'Monumental', 'backer_id' => $backer->id, 'qty' => 2];

        $this->putJson("/api/v1/config/hwlib-items/{$this->hinge->id}/backers", ['backers' => [$row + ['manufacturer' => 'Kawneer']]])->assertOk();
        $this->assertSame('Kawneer', ConfiguratorHwlibItemBacker::where('item_id', $this->hinge->id)->sole()->manufacturer);
        $this->putJson("/api/v1/config/hwlib-items/{$this->hinge->id}/backers", ['backers' => [$row + ['manufacturer' => 'Acme']]])->assertStatus(422);

        $systemId = $this->postJson('/api/v1/config/frame-systems', ['name' => 'KW', 'code' => 'KW', 'manufacturer' => 'Kawneer'])
            ->assertCreated()->assertJsonPath('frame_system.manufacturer', 'Kawneer')->json('frame_system.id');
        $series = ['frame_system_id' => $systemId, 'name' => 'Thermal', 'code' => 'THM'];
        $this->postJson('/api/v1/config/frame-series', $series + ['duty' => 'Cold'])->assertStatus(422);
        $id = $this->postJson('/api/v1/config/frame-series', $series + ['duty' => 'Thermal'])
            ->assertCreated()->assertJsonPath('frame_series.duty', 'Thermal')->json('frame_series.id');

        // A duplicate keeps the duty unless another is chosen.
        $this->postJson("/api/v1/config/frame-series/{$id}/duplicate", ['name' => 'Copy', 'code' => 'CPY'])
            ->assertCreated()->assertJsonPath('frame_series.duty', 'Thermal');
        $this->postJson("/api/v1/config/frame-series/{$id}/duplicate", ['name' => 'HD', 'code' => 'HD', 'duty' => 'Monumental'])
            ->assertCreated()->assertJsonPath('frame_series.duty', 'Monumental');
    }
}
