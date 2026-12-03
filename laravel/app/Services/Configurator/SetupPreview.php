<?php

namespace App\Services\Configurator;

use App\Models\BusinessJob;
use App\Models\ConfiguratorHwlibSet;
use App\Models\ConfiguratorSetting;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameDoorConfig;
use App\Models\DoorFrameFrameConfig;
use App\Models\DoorFrameOpeningSpec;
use App\Models\Product;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The parts one manufacturer / series / style / hardware set combination would produce, and what's wrong with
 * them. A real opening is created so the generators and rules behave exactly as they do in the Entry Builder,
 * and is always rolled back.
 */
class SetupPreview
{
    /** @var array<int, array{level: string, section: string, text: string, mill_part: ?string}> */
    private array $checks = [];

    /**
     * @param  array  $in  validated by ConfiguratorSetupController::preview()
     * @return array{sections: array<string, array>, checks: array<int, array>, rules: array<int, string>}
     */
    public function run(array $in): array
    {
        $this->checks = [];

        DB::beginTransaction();
        try {
            $config = $this->createOpening($in);

            $sections = [];
            if ($config->includesDoor()) {
                $sections['door'] = $this->section('door', fn () => app(DoorBomGenerator::class)->generate($config));
                if ($sections['door']) {
                    $this->checkDoor($sections['door'], $in);
                }
            }
            if ($config->includesFrame()) {
                $sections['frame'] = $this->section('frame', fn () => app(FrameBomGenerator::class)->generate($config));
                if ($sections['frame'] && ! empty($in['has_threshold']) && ! $this->has($sections['frame'], 'Threshold')) {
                    $this->add('warning', 'frame', 'A threshold is chosen, but this series has no threshold part.');
                }
            }
            if (! empty($in['hardware_set_id'])) {
                $sections['hardware'] = $this->section('hardware', fn () => app(HwlibBomGenerator::class)->generate($config));
            }

            $rules = app(ConfiguratorRuleEngine::class)->status($config);
            foreach ($rules['messages'] as $message) {
                $this->add($message['severity'] === 'error' ? 'error' : 'warning', 'rules', "{$message['rule']}: {$message['text']}");
            }
            if ($mismatch = (new BackerSelection)->dutyMismatchWarning($config)) {
                $this->add('warning', 'hardware', $mismatch);
            }
        } finally {
            DB::rollBack();
        }

        return [
            'sections' => $sections,
            'checks' => array_values(array_unique($this->checks, SORT_REGULAR)),
            'rules' => array_column($rules['fired'], 'name'),
        ];
    }

    private function createOpening(array $in): DoorFrameConfiguration
    {
        $job = BusinessJob::create(['job_number' => 'PREVIEW-'.uniqid(), 'job_name' => 'Preview', 'status' => 'active']);
        $config = DoorFrameConfiguration::create(['business_job_id' => $job->id, 'job_scope' => $in['job_scope'], 'status' => 'draft', 'quantity' => 1]);

        $specs = DoorFrameOpeningSpec::create(['configuration_id' => $config->id] + collect($in)->only([
            'manufacturer', 'opening_type', 'hand_single', 'hand_pair', 'door_opening_width', 'door_opening_height', 'hinging', 'finish', 'glazing',
        ])->all());

        if ($config->includesDoor() && ! empty($in['door_series'])) {
            DoorFrameDoorConfig::create([
                'configuration_id' => $config->id, 'leaf_type' => 'single', 'mid_qty' => ! empty($in['mid_rail_label']) ? 1 : 0,
                'handing' => $specs->deriveDoorHanding(), 'hinge_type' => $specs->deriveHingeType(),
                'bottom_gap' => (float) ConfiguratorSetting::current()->bottom_gap, 'glazing' => $specs->glazing,
            ] + collect($in)->only(['door_series', 'stile_width', 'top_rail_label', 'bot_rail_label', 'mid_rail_label', 'mid_loc1'])->all());
        }
        if ($config->includesFrame() && ! empty($in['frame_series_id'])) {
            $transom = ! empty($in['has_transom']);
            DoorFrameFrameConfig::create([
                'configuration_id' => $config->id, 'frame_series_id' => $in['frame_series_id'],
                'has_transom' => $transom, 'has_threshold' => ! empty($in['has_threshold']),
                'transom_glazing' => $transom ? $in['transom_glazing'] : null,
                'total_frame_height' => $transom ? $in['total_frame_height'] : null,
            ]);
        }
        if (! empty($in['hardware_set_id'])) {
            app(HwlibSetSync::class)->materialize(ConfiguratorHwlibSet::with('setItems.values', 'setItems.functions')->findOrFail($in['hardware_set_id']), $config);
        }

        return DoorFrameConfiguration::findOrFail($config->id);
    }

    /** One generator's rows, or an empty list (with the reason as an error) when it can't build them. */
    private function section(string $name, Closure $generate): array
    {
        try {
            $result = $generate();
        } catch (RuntimeException $e) {
            // Database errors are RuntimeExceptions too, and aren't a catalog problem.
            if ($e instanceof \PDOException) {
                throw $e;
            }
            $this->add('error', $name, $e->getMessage());

            return [];
        }

        if (! $result['rows']) {
            $this->add('error', $name, 'No parts come out of this setup.');
        }

        $products = Product::whereIn('id', array_filter(array_column($result['rows'], 'product_id')))->get()->keyBy('id');
        foreach ($result['warnings'] as $warning) {
            // A mill finish stand-in can be tagged as always mill right from its warning.
            $mill = str_contains($warning, 'substituted 0R') ? $products->first(fn ($p) => str_contains($warning, "\"{$p->part_number}\"")) : null;
            $this->add('warning', $name, $warning, $mill?->part_number);
        }

        return array_map(function (array $row) use ($products, $name) {
            $product = $products->get($row['product_id'] ?? null);
            $length = $row['calculated_length'] ?? null;
            if ($length !== null && $length <= 0) {
                $this->add('error', $name, "{$row['part_label']} comes out at {$length}\" long.");
            }

            return [
                'label' => $row['part_label'],
                'part_number' => $product?->part_number ?? $row['model_number'] ?? null,
                'finish' => $product?->finish,
                'description' => $product?->description ?? $row['manufacturer'] ?? null,
                'length' => $length,
                'quantity' => $row['quantity'],
                'source' => $row['source_type'],
            ];
        }, array_values($result['rows']));
    }

    /** The door generator leaves out any piece the catalog has no part number for, without saying so. */
    private function checkDoor(array $rows, array $in): void
    {
        $expected = ['Top Rail', 'Bottom Rail', 'Hinge Stile', 'Top Rail Lug', 'Bottom Rail Lug'];
        array_push($expected, ...($in['opening_type'] === 'pair' ? ['Active Astragal Stile', 'Inactive Meeting Stile'] : ['Lock Stile']));
        if (! empty($in['mid_rail_label'])) {
            array_push($expected, 'Midrail', 'Midrail Lug');
        }
        if (! empty($in['glazing'])) {
            array_push($expected, 'Vertical Glass Stops #1', 'Horizontal Glass Stops', 'Gasket');
            if (! collect($rows)->contains(fn ($r) => preg_match('/^(Setting Block Kit|Glass Block)/', $r['label']))) {
                $this->add('warning', 'door', 'No setting blocks come out of this setup.');
            }
        }
        foreach ($expected as $label) {
            if (! $this->has($rows, $label)) {
                $this->add('warning', 'door', "No {$label} comes out of this setup.");
            }
        }
    }

    private function has(array $rows, string $label): bool
    {
        return in_array($label, array_column($rows, 'label'), true);
    }

    private function add(string $level, string $section, string $text, ?string $mill_part = null): void
    {
        $this->checks[] = compact('level', 'section', 'text', 'mill_part');
    }
}
