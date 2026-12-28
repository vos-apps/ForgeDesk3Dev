<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibItem;
use App\Models\ConfiguratorHwlibItemValue;
use App\Models\ConfiguratorHwlibLink;
use App\Models\ConfiguratorHwlibVariable;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameConfigurationDoor;
use App\Models\DoorFrameDoorConfig;
use App\Models\DoorFrameOpeningSpec;
use App\Services\Configurator\PackageReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Overhead stop points on the door and frame sheets: the right side, and each leaf at its own opening angle. */
class OverheadStopSheetTest extends TestCase
{
    use RefreshDatabase;

    private function opening(string $type, int $angle, ?int $inactive, string $linkLeaf = 'both'): DoorFrameConfiguration
    {
        // T_A is measured on the door, T_B on the frame.
        $category = ConfiguratorHwlibCategory::firstOrCreate(['name' => 'Test Stop']);
        $item = ConfiguratorHwlibItem::create(['category_id' => $category->id, 'name' => 'Stop']);
        $defs = [
            'T_A' => ['degree_matrix', true, '{"90":"8.875","110":"7.4375"}'], 'T_A_DF' => ['select', false, 'Door'], 'T_A_DESC' => ['select', false, 'Track Start'],
            'T_B' => ['degree_matrix', true, '{"90":"7.25","110":"6"}'], 'T_B_DF' => ['select', false, 'Frame'], 'T_B_DESC' => ['select', false, 'Jamb Screw'],
        ];
        foreach ($defs as $code => [$varType, $printed, $value]) {
            $var = ConfiguratorHwlibVariable::firstOrCreate(['code' => $code], ['label' => $code, 'group_name' => 'Stop', 'var_type' => $varType,
                'unit' => $printed ? 'in' : null, 'options' => [], 'show_in_report' => $printed, 'is_inspection' => $printed]);
            $category->categoryVariables()->firstOrCreate(['variable_id' => $var->id]);
            ConfiguratorHwlibItemValue::create(['item_id' => $item->id, 'variable_id' => $var->id, 'value_text' => $value]);
        }

        $config = DoorFrameConfiguration::create(['business_job_id' => BusinessJob::create(['job_number' => 'S'.uniqid(), 'job_name' => 'S'])->id,
            'job_scope' => 'door_and_frame', 'status' => 'draft', 'quantity' => 1]);
        DoorFrameConfigurationDoor::create(['configuration_id' => $config->id, 'door_tag' => '101']);
        DoorFrameOpeningSpec::create(['configuration_id' => $config->id, 'opening_type' => $type, 'hand_pair' => $type === 'pair' ? 'rhr_active' : null,
            'hand_single' => $type === 'single' ? 'rh_inswing' : null, 'door_opening_width' => 72, 'door_opening_height' => 96,
            'hinging' => 'continuous', 'finish' => 'c2', 'opening_angle' => $angle, 'opening_angle_inactive' => $inactive]);
        DoorFrameDoorConfig::create(['configuration_id' => $config->id, 'door_series' => 'STANDARD', 'stile_width' => 'S', 'leaf_type' => 'single']);
        ConfiguratorHwlibLink::create(['configuration_id' => $config->id, 'item_id' => $item->id, 'quantity' => 1, 'series' => 'Standard', 'leaf' => $linkLeaf]);

        return $config;
    }

    /** @return array<string, array> sheet (active / inactive / door / frame) => inspection points as [label, value] */
    private function sheets(DoorFrameConfiguration $config): array
    {
        $out = [];
        foreach (app(PackageReportService::class)->build(DoorFrameConfiguration::whereKey($config->id)->get())['records'] as $sheet) {
            $key = match (true) {
                str_contains($sheet['title'], '(ACTIVE)') => 'active',
                str_contains($sheet['title'], '(INACTIVE)') => 'inactive',
                default => $sheet['kind'],
            };
            $points = collect($sheet['data']['hwlib_inspection']);
            $out[$key] = $points->map(fn ($p) => [$p['label'], $p['value']])->all();
            // Each point is signed off on its own, also when both leaves print the same one.
            $this->assertCount($points->count(), $points->pluck('key')->unique());
            // Prep dimensions list the same points as the sign-off (less the item heading).
            $this->assertCount(count($out[$key]), array_slice($sheet['data']['hwlib_variables'], 1));
        }

        return $out;
    }

    public function test_each_point_prints_only_on_the_side_it_is_measured_on(): void
    {
        $this->assertSame([
            'door' => [['Test Stop — Track Start (T_A)', '7 7/16"']],
            'frame' => [['Test Stop — Jamb Screw (T_B)', '6"']],
        ], $this->sheets($this->opening('single', 110, null)));
    }

    public function test_leaves_that_open_to_different_angles_each_get_their_own_values(): void
    {
        $sheets = $this->sheets($this->opening('pair', 90, 110));

        $this->assertSame([['Test Stop — Track Start (T_A)', '8 7/8"']], $sheets['active']);
        $this->assertSame([['Test Stop — Track Start (T_A)', '7 7/16"']], $sheets['inactive']);
        $this->assertSame([
            ['Test Stop — Jamb Screw — active leaf @ 90° (T_B)', '7 1/4"'],
            ['Test Stop — Jamb Screw — inactive leaf @ 110° (T_B)', '6"'],
        ], $sheets['frame']);
    }

    public function test_a_pair_with_one_angle_prints_each_point_once(): void
    {
        foreach ([null, 90] as $inactive) {
            $sheets = $this->sheets($this->opening('pair', 90, $inactive));
            $this->assertSame([['Test Stop — Track Start (T_A)', '8 7/8"']], $sheets['active']);
            $this->assertSame($sheets['active'], $sheets['inactive']);
            $this->assertSame([['Test Stop — Jamb Screw (T_B)', '7 1/4"']], $sheets['frame']);
        }
    }

    public function test_a_stop_on_one_leaf_uses_that_leafs_angle(): void
    {
        $sheets = $this->sheets($this->opening('pair', 90, 110, 'inactive'));

        $this->assertSame([], $sheets['active']);
        $this->assertSame([['Test Stop — Track Start (T_A)', '7 7/16"']], $sheets['inactive']);
        $this->assertSame([['Test Stop — Jamb Screw (T_B)', '6"']], $sheets['frame']);
    }
}
