<?php

namespace App\Services\Configurator;

use App\Models\ConfiguratorFrameProfile;
use App\Models\ConfiguratorFrameSeries;
use App\Models\DoorFrameConfiguration;
use App\Models\Product;
use RuntimeException;

/**
 * Builds the frame parts BOM (extrusions + their attached components) for a
 * door/frame configuration from the selected catalog frame series.
 */
class FrameBomGenerator
{
    /** @var array<int, string> Notices about finish substitutions or unresolved PNs. */
    private array $warnings = [];

    public function __construct(
        private FrameFormulaEvaluator $evaluator = new FrameFormulaEvaluator,
        private FinishFallbackResolver $finishResolver = new FinishFallbackResolver,
    ) {}

    /**
     * @param  bool  $honorSwaps  Use the section height of any profile part that has been swapped to a
     *                            different extrusion, so dimensions that depend on it (other profiles'
     *                            cut lengths, total frame height) follow the swap. Off for a normal
     *                            generate, which always produces the standard parts.
     * @return array{rows: array<int, array>, warnings: array<int, string>}
     */
    public function generate(DoorFrameConfiguration $config, bool $honorSwaps = false): array
    {
        $this->warnings = [];

        $dims = $this->dimensions($config, $honorSwaps);
        [$series, $sectionHeights, $context, $openingQty] = [$dims['series'], $dims['section_heights'], $dims['context'], $dims['opening_qty']];
        [$openingType, $hasTransom, $hasThreshold, $transomGlazing] = [$dims['opening_type'], $dims['has_transom'], $dims['has_threshold'], $dims['transom_glazing']];
        $finish = strtoupper($config->openingSpecs->finish ?? '');

        $applicable = $series->profiles->filter(
            fn ($profile) => $profile->appliesTo($openingType, $hasTransom, $hasThreshold, $transomGlazing)
        )->values();

        $rows = [];
        $sortOrder = 0;

        // One entry per piece name: a hinge-side profile on a pair is cut as both the LH and RH piece.
        $pieces = $applicable->flatMap(fn ($profile) => array_map(fn ($label) => [$profile, $label], $profile->labelsFor($openingType)));

        foreach ($pieces as [$profile, $label]) {
            $length = $this->evaluator->evaluate($profile->formulaFor($hasTransom, $hasThreshold), $context, $sectionHeights);
            $profileQty = max(1, (int) $profile->qty_per_opening) * $openingQty;

            $rows[] = [
                'part_label' => $label,
                'product_id' => $this->resolveProductId($profile->product, $profile->product_id, $finish),
                'calculated_length' => $length,
                'quantity' => $profileQty,
                'unit_type' => 'length',
                'source_type' => 'profile',
                'is_auto_generated' => true,
                'sort_order' => $sortOrder++,
            ];

            foreach ($profile->components as $component) {
                // Same rule as fab_utils' accessory glass filter: a component limited to
                // certain glazings is skipped when the (transom) glazing isn't one of them.
                if ($transomGlazing !== null && ! empty($component->glass_thicknesses)
                    && ! in_array(round($transomGlazing, 4), array_map(fn ($v) => round((float) $v, 4), $component->glass_thicknesses), true)) {
                    continue;
                }

                $isLengthComponent = $component->qty_type === 'per_length';

                // Linear-feet items (gaskets, weatherstrip): total footage needed, rounded up.
                // Kept in feet (not the inches used below) because fasteners are priced "per foot
                // of gasket", and this is also the qty fallback if the component's product isn't
                // flagged length-based stock.
                $feetNeeded = $isLengthComponent
                    ? (int) ceil((float) $component->qty_per * $profileQty * $length / 12)
                    : null;

                $componentQty = match ($component->qty_type) {
                    'per_length' => $feetNeeded,
                    'per_door' => (float) $component->qty_per * $profileQty,
                    default => (float) $component->qty_per * $openingQty,
                };

                // A per_length component is cut from roll/reel stock, not counted as
                // individual eaches — carry the precise inches needed as calculated_length
                // (quantity=1), the same shape $addExtrusion uses, so
                // ConfigurationReservationBridge::quantityContribution() can reserve it as a
                // fraction of a roll (once the product's is_length_based/configurator_length
                // are set) instead of reserving N feet as N eaches.
                $rows[] = $isLengthComponent ? [
                    'part_label' => $component->label,
                    'product_id' => $this->resolveProductId($component->product, $component->product_id, $finish),
                    'calculated_length' => round((float) $component->qty_per * $profileQty * $length, 4),
                    'quantity' => 1,
                    'unit_type' => 'length',
                    'source_type' => 'component',
                    'is_auto_generated' => true,
                    'sort_order' => $sortOrder++,
                ] : [
                    'part_label' => $component->label,
                    'product_id' => $this->resolveProductId($component->product, $component->product_id, $finish),
                    'calculated_length' => null,
                    'quantity' => round($componentQty, 3),
                    'unit_type' => 'qty',
                    'source_type' => 'component',
                    'is_auto_generated' => true,
                    'sort_order' => $sortOrder++,
                ];

                foreach ($component->fasteners as $fastener) {
                    $rows[] = [
                        'part_label' => $fastener->label,
                        'product_id' => $this->resolveProductId($fastener->product, $fastener->product_id, $finish),
                        'calculated_length' => null,
                        'quantity' => round((float) $fastener->qty_per * ($feetNeeded ?? $componentQty), 3),
                        'unit_type' => 'qty',
                        'source_type' => 'fastener',
                        'is_auto_generated' => true,
                        'sort_order' => $sortOrder++,
                    ];
                }
            }
        }

        $rows = app(KitExpander::class)->expand($rows, $this->warnings);
        $rows = app(ConfiguratorRuleEngine::class)->apply('frame', $config, $rows, $this->warnings, $dims);
        $rows = app(BackerCuts::class)->apply($config, $rows, $this->warnings, $dims);

        return ['rows' => $rows, 'warnings' => $this->warnings];
    }

    /**
     * The frame's resolved dimensions: every role's section height, total frame height and the
     * formula context. Shared with ConfiguratorRuleEngine, whose expressions use the same numbers.
     *
     * @return array{series: ConfiguratorFrameSeries, section_heights: array<string, float>, context: array, opening_qty: int, opening_type: ?string, has_transom: bool, has_threshold: bool, transom_glazing: ?float}
     *
     * @throws RuntimeException when the frame series or opening specs are missing
     */
    public function dimensions(DoorFrameConfiguration $config, bool $honorSwaps = false): array
    {
        $frameConfig = $config->frameConfig;
        $openingSpecs = $config->openingSpecs;

        if (! $frameConfig || ! $frameConfig->frame_series_id) {
            throw new RuntimeException('Frame configuration requires a selected frame series.');
        }
        if (! $openingSpecs) {
            throw new RuntimeException('Opening specifications are required before generating parts.');
        }

        $series = ConfiguratorFrameSeries::with('profiles.product', 'profiles.components.product', 'profiles.components.fasteners.product')
            ->findOrFail($frameConfig->frame_series_id);

        $width = (float) $openingSpecs->door_opening_width;
        $height = (float) $openingSpecs->door_opening_height;
        $openingType = $openingSpecs->opening_type;
        $hasTransom = (bool) $frameConfig->has_transom;
        $hasThreshold = (bool) $frameConfig->has_threshold;
        $transomGlazing = $frameConfig->transom_glazing !== null ? (float) $frameConfig->transom_glazing : null;
        // Quantity counts door tags, and a pair's two leaves are tagged separately (LH / RH) but hang
        // in ONE frame — so a pair needs half as many frames as it has tags.
        $openingQty = max(1, (int) $config->quantity);
        if ($openingType === 'pair') {
            $openingQty = max(1, (int) ceil($openingQty / 2));
        }

        $sectionHeights = $this->sectionHeights($series->profiles, $openingType, $hasTransom, $hasThreshold, $transomGlazing);

        if ($honorSwaps) {
            $sectionHeights = $this->swappedSectionHeights($frameConfig, $series, $sectionHeights, $openingType);
        }

        $totalHeight = $this->evaluator->resolveTotalHeight(
            $height, $hasTransom, $frameConfig->total_frame_height !== null ? (float) $frameConfig->total_frame_height : null, $sectionHeights
        );

        $context = [
            'width' => $width,
            'height' => $height,
            'total_height' => $totalHeight,
            'has_threshold' => $hasThreshold,
        ];

        return [
            'series' => $series,
            'section_heights' => $sectionHeights,
            'context' => $context,
            'opening_qty' => $openingQty,
            'opening_type' => $openingType,
            'has_transom' => $hasTransom,
            'has_threshold' => $hasThreshold,
            'transom_glazing' => $transomGlazing,
        ];
    }

    /**
     * Each role's section height for one opening. section_height is a fixed catalog dimension, known for
     * every profile in the series regardless of which ones end up in the BOM — so TH/section/if_threshold
     * terms can all resolve in a single pass.
     *
     * A series can hold several profiles sharing one role label that differ by glazing (e.g. two "Head
     * Transom Gutter"s, 1.25" for 1" glass vs 1.0" for thin glass). A formula's `section:<role>` term must
     * then use the one that applies to this opening's glazing; profiles that don't apply only fill roles
     * nothing else covers.
     *
     * @param  iterable<ConfiguratorFrameProfile>  $profiles
     * @return array<string, float>  role_label => section_height
     */
    public function sectionHeights(iterable $profiles, string $openingType, bool $hasTransom, bool $hasThreshold, ?float $transomGlazing): array
    {
        $sectionHeights = [];
        $applicableRoles = [];
        foreach ($profiles as $profile) {
            $applies = $profile->appliesTo($openingType, $hasTransom, $hasThreshold, $transomGlazing);
            $role = $profile->role_label;
            if ($applies || ! isset($applicableRoles[$role])) {
                $sectionHeights[$role] = (float) $profile->section_height;
                $applicableRoles[$role] = $applicableRoles[$role] ?? $applies;
                if ($applies) {
                    $applicableRoles[$role] = true;
                }
            }
        }

        // Formulas may name a pair's LH / RH pieces even though one hinge-side profile produces them.
        foreach ($profiles as $profile) {
            if ($profile->appliesTo($openingType, $hasTransom, $hasThreshold, $transomGlazing)) {
                foreach ($profile->labelsFor($openingType) as $label) {
                    $sectionHeights[$label] ??= (float) $profile->section_height;
                }
            }
        }

        return $sectionHeights;
    }

    /**
     * For each role whose saved part now holds a different part number than the series profile's own,
     * takes the section height of the catalog profile that uses the new part number (any series).
     * Roles with no known profile for the new part keep the series' height.
     *
     * @param  array<string, float>  $sectionHeights
     * @return array<string, float>
     */
    private function swappedSectionHeights($frameConfig, ConfiguratorFrameSeries $series, array $sectionHeights, string $openingType): array
    {
        $parts = $frameConfig->parts()->with('product')->where('source_type', 'profile')->get();
        foreach ($series->profiles as $profile) {
            // A part split around a backer is "Lock Jamb Stop — Lower" and so on.
            $part = $parts->filter(fn ($p) => in_array(explode(' — ', (string) $p->part_label)[0], $profile->labelsFor($openingType), true))
                ->first(fn ($p) => $p->product?->part_number !== $profile->product?->part_number);
            $pn = $part?->product?->part_number;
            if (! $pn || $pn === $profile->product?->part_number) {
                continue;
            }
            $height = ConfiguratorFrameProfile::whereHas('product', fn ($q) => $q->where('part_number', $pn))
                ->whereNotNull('section_height')->value('section_height');
            if ($height !== null) {
                foreach ([$profile->role_label, ...$profile->labelsFor($openingType)] as $label) {
                    $sectionHeights[$label] = (float) $height;
                }
            }
        }

        return $sectionHeights;
    }

    /**
     * Re-resolves a catalog-linked product against the opening's selected
     * finish, walking the finish fallback chain (see FinishFallbackResolver)
     * when the exact color isn't stocked for that part number. Falls back to
     * the catalog's own default product if the part number has no
     * finish-specific variants at all (e.g. hardware only ever stocked mill).
     */
    private function resolveProductId(?Product $catalogProduct, ?int $catalogProductId, string $finish): ?int
    {
        if (! $catalogProduct) {
            return $catalogProductId;
        }

        $resolved = $this->finishResolver->resolve($catalogProduct->part_number, $finish);

        if (! $resolved) {
            return $catalogProductId;
        }

        if ($this->finishResolver->isSubstitute($resolved, $finish)) {
            $this->warnings[] = "\"{$catalogProduct->part_number}\" not available in {$finish} — substituted {$resolved->finish}.";
        }

        return $resolved->id;
    }
}
