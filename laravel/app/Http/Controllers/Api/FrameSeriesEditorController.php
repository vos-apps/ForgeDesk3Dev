<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ConfiguratorFrameProfile;
use App\Models\ConfiguratorFrameSeries;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Configurator\FrameBomGenerator;
use App\Services\Configurator\FrameFormulaEvaluator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The frame series editor: one series' profiles (with their components and fasteners) edited and saved
 * together, with a test opening to check cut lengths.
 */
class FrameSeriesEditorController extends Controller
{
    private const GLAZINGS = ['0.25' => '1/4"', '0.375' => '3/8"', '0.5' => '1/2"', '1' => '1"'];

    public function show($id)
    {
        return response()->json($this->payload(ConfiguratorFrameSeries::findOrFail($id)));
    }

    /**
     * Saves the whole profile list. Rows keep their ids, rows without one are added and rows left out are
     * removed. `version` is what the editor loaded, so a save can't silently undo someone else's change.
     */
    public function saveProfiles(Request $request, $id)
    {
        $data = $request->validate([
            'version' => 'required|string',
            'profiles' => 'present|array',
            'profiles.*.id' => 'nullable|integer',
            'profiles.*.role_label' => 'required|string|max:100',
            'profiles.*.product_id' => 'required|integer|exists:products,id',
            'profiles.*.formula' => 'required|array|min:1',
            'profiles.*.formula.*.sign' => 'required|in:1,-1',
            'profiles.*.formula.*.var' => 'required|string|max:150',
            'profiles.*.formula.*.value' => 'nullable|numeric',
            'profiles.*.condition' => ['nullable', Rule::in(array_keys(ConfiguratorFrameProfile::$conditions))],
            'profiles.*.glass_thicknesses' => 'nullable|array',
            'profiles.*.glass_thicknesses.*' => 'numeric',
            'profiles.*.section_height' => 'required|numeric|min:0|max:999',
            'profiles.*.qty_per_opening' => 'required|integer|min:1',
            'profiles.*.jamb_side' => ['nullable', Rule::in(ConfiguratorFrameProfile::JAMB_SIDES)],
            'profiles.*.formula_variants' => ['nullable', 'array:'.implode(',', ConfiguratorFrameProfile::FORMULA_VARIANTS)],
            'profiles.*.formula_variants.*' => 'required|array|min:1',
            'profiles.*.formula_variants.*.*.sign' => 'required|in:1,-1',
            'profiles.*.formula_variants.*.*.var' => 'required|string|max:150',
            'profiles.*.formula_variants.*.*.value' => 'nullable|numeric',
            'profiles.*.components' => 'present|array',
            'profiles.*.components.*.id' => 'nullable|integer',
            'profiles.*.components.*.label' => 'required|string|max:100',
            'profiles.*.components.*.product_id' => 'required|integer|exists:products,id',
            'profiles.*.components.*.qty_type' => 'required|in:per_opening,per_door,per_length',
            'profiles.*.components.*.qty_per' => 'required|numeric|min:0',
            'profiles.*.components.*.glass_thicknesses' => 'nullable|array',
            'profiles.*.components.*.glass_thicknesses.*' => 'numeric',
            'profiles.*.components.*.fasteners' => 'present|array',
            'profiles.*.components.*.fasteners.*.id' => 'nullable|integer',
            'profiles.*.components.*.fasteners.*.label' => 'required|string|max:100',
            'profiles.*.components.*.fasteners.*.product_id' => 'required|integer|exists:products,id',
            'profiles.*.components.*.fasteners.*.qty_per' => 'required|numeric|min:0',
        ]);

        $this->assertConsistent($data['profiles']);

        return DB::transaction(function () use ($data, $id) {
            $series = ConfiguratorFrameSeries::lockForUpdate()->findOrFail($id);
            if ($data['version'] !== $this->version($this->profiles($series))) {
                return response()->json(['message' => 'This series was changed somewhere else since you opened it. Reload to see those changes before saving.'], 409);
            }

            $this->sync($series->profiles(), $data['profiles'],
                ['role_label', 'product_id', 'formula', 'formula_variants', 'jamb_side', 'condition', 'glass_thicknesses', 'section_height', 'qty_per_opening'],
                fn ($profile, array $row) => $this->sync($profile->components(), $row['components'],
                    ['label', 'product_id', 'qty_type', 'qty_per', 'glass_thicknesses'],
                    fn ($component, array $c) => $this->sync($component->fasteners(), $c['fasteners'], ['label', 'product_id', 'qty_per'])));

            return response()->json($this->payload($series->fresh()));
        });
    }

    /** Rules that span fields, which the field rules above can't express. */
    private function assertConsistent(array $profiles): void
    {
        foreach ($profiles as $row) {
            $side = $row['jamb_side'] ?? null;
            $condition = $row['condition'] ?? null;
            // The jamb side already says which openings use the part.
            if ($side && (in_array($condition, ['single', 'pair'], true) || ($side === 'lock' && $condition === 'transom_pair'))) {
                throw ValidationException::withMessages(['profiles' => "{$row['role_label']}: a {$side}-side part can't also be limited to single or pair openings that way."]);
            }
            $variants = $row['formula_variants'] ?? [];
            if (isset($variants['threshold'], $variants['transom']) && ! isset($variants['transom_threshold'])) {
                throw ValidationException::withMessages(['profiles' => "{$row['role_label']}: also give the cut length for a transom with a threshold."]);
            }
        }
    }

    /** Makes a has-many relation match $rows, in their order. */
    private function sync($relation, array $rows, array $fields, ?\Closure $children = null): void
    {
        $existing = $relation->get()->keyBy('id');
        $kept = [];
        foreach (array_values($rows) as $order => $row) {
            $values = collect($fields)->mapWithKeys(fn ($f) => [$f => $row[$f] ?? null])->all() + ['sort_order' => $order];
            if (! empty($row['id'])) {
                $model = $existing->get($row['id']);
                // An id from elsewhere (or listed twice) must never move or overwrite another row.
                if (! $model || in_array($model->id, $kept, true)) {
                    throw ValidationException::withMessages(['profiles' => 'A row no longer belongs to this series. Reload and try again.']);
                }
                $model->update($values);
            } else {
                $model = (clone $relation)->create($values);
            }
            $kept[] = $model->id;
            if ($children) {
                $children($model, $row);
            }
        }
        $existing->except($kept)->each->delete();
    }

    /**
     * Cut lengths for a test opening, from the editor's unsaved rows, using the same rules the frame parts
     * list uses. Configurator rules and kits are not applied.
     */
    public function preview(Request $request, FrameBomGenerator $generator, FrameFormulaEvaluator $evaluator)
    {
        $data = $request->validate([
            'opening.width' => 'required|numeric|min:0|max:999',
            'opening.height' => 'required|numeric|min:0|max:999',
            'opening.opening_type' => 'required|in:single,pair',
            'opening.has_transom' => 'required|boolean',
            'opening.has_threshold' => 'required|boolean',
            'opening.transom_glazing' => 'nullable|numeric',
            'opening.total_frame_height' => 'nullable|numeric|min:0|max:999',
            'profiles' => 'present|array',
            'profiles.*.role_label' => 'nullable|string|max:100',
            'profiles.*.formula' => 'nullable|array',
            'profiles.*.condition' => 'nullable|string',
            'profiles.*.glass_thicknesses' => 'nullable|array',
            'profiles.*.section_height' => 'nullable|numeric',
            'profiles.*.qty_per_opening' => 'nullable|integer',
            'profiles.*.jamb_side' => 'nullable|string',
            'profiles.*.formula_variants' => 'nullable|array',
        ]);

        $opening = $data['opening'];
        $hasTransom = (bool) $opening['has_transom'];
        $hasThreshold = (bool) $opening['has_threshold'];
        $glazing = $hasTransom && isset($opening['transom_glazing']) ? (float) $opening['transom_glazing'] : null;

        $profiles = collect($data['profiles'])->map(fn ($row) => new ConfiguratorFrameProfile([
            'role_label' => $row['role_label'] ?? '',
            'formula' => $row['formula'] ?? [],
            'condition' => $row['condition'] ?? null,
            'glass_thicknesses' => $row['glass_thicknesses'] ?? null,
            'section_height' => $row['section_height'] ?? 0,
            'qty_per_opening' => $row['qty_per_opening'] ?? 1,
            'jamb_side' => $row['jamb_side'] ?? null,
            'formula_variants' => $row['formula_variants'] ?? null,
        ]));

        $sectionHeights = $generator->sectionHeights($profiles, $opening['opening_type'], $hasTransom, $hasThreshold, $glazing);
        $totalHeight = $evaluator->resolveTotalHeight((float) $opening['height'], $hasTransom,
            isset($opening['total_frame_height']) ? (float) $opening['total_frame_height'] : null, $sectionHeights);
        $context = ['width' => (float) $opening['width'], 'height' => (float) $opening['height'],
            'total_height' => $totalHeight, 'has_threshold' => $hasThreshold];

        return response()->json([
            'total_height' => $totalHeight,
            'rows' => $profiles->map(function ($profile) use ($opening, $hasTransom, $hasThreshold, $glazing, $evaluator, $context, $sectionHeights) {
                $applies = $profile->appliesTo($opening['opening_type'], $hasTransom, $hasThreshold, $glazing);

                $formula = $profile->formulaFor($hasTransom, $hasThreshold);

                return [
                    'applies' => $applies,
                    'length' => $applies && $formula ? $evaluator->evaluate($formula, $context, $sectionHeights) : null,
                    'variant' => $profile->variantFor($hasTransom, $hasThreshold),
                    'labels' => $profile->labelsFor($opening['opening_type']),
                ];
            })->values(),
        ]);
    }

    // ---- New parts ----

    /**
     * Adds a part that isn't in inventory yet: one product per finish, with no stock and no cost, set up
     * like the placeholders the catalog import creates.
     */
    public function storePart(Request $request)
    {
        abort_unless($request->user()->hasPermission('inventory.create'), 403, 'Creating a part needs permission to add inventory.');

        $data = $request->validate([
            'part_number' => 'required|string|max:100',
            'description' => 'required|string|max:255',
            'supplier_id' => 'required|exists:suppliers,id',
            'manufacturer' => 'nullable|string|max:255',
            'finishes' => 'present|array',
            'finishes.*' => ['string', Rule::in(array_keys(Product::$finishCodes))],
            'stock_length' => 'nullable|numeric|min:0|max:9999',
        ]);
        $partNumber = trim($data['part_number']);

        if (Product::withTrashed()->whereRaw('LOWER(part_number) = ?', [Str::lower($partNumber)])->exists()) {
            throw ValidationException::withMessages(['part_number' => "Part {$partNumber} is already in inventory (it may be archived). Search for it instead."]);
        }

        $products = DB::transaction(fn () => collect($data['finishes'] ?: [null])->unique()->map(fn ($finish) => Product::create([
            'sku' => Product::generateSku($partNumber, $finish),
            'part_number' => $partNumber,
            'finish' => $finish,
            'description' => $data['description'],
            'manufacturer' => $data['manufacturer'] ?? null,
            'supplier_id' => $data['supplier_id'],
            'configurator_length' => $data['stock_length'] ?? null,
            'unit_cost' => 0,
            'quantity_on_hand' => 0,
            'quantity_committed' => 0,
            'is_special_order' => true,
            'nonsof' => true,
        ]))->values());

        return response()->json(['products' => $products->map(fn ($p) => $this->partSummary($p))], 201);
    }

    // ---- Payload ----

    private function payload(ConfiguratorFrameSeries $series): array
    {
        $series->load('frameSystem');
        $profiles = $this->profiles($series);

        return [
            'series' => $series->only(['id', 'name', 'code', 'duty']),
            'system' => $series->frameSystem->only(['id', 'name', 'manufacturer']),
            'profiles' => $profiles,
            'version' => $this->version($profiles),
            'standard_roles' => ConfiguratorFrameProfile::STANDARD_ROLES,
            'glazing_options' => $this->glazingOptions($profiles),
            // The catalog's most used formulas, offered as suggestions.
            'common_formulas' => ConfiguratorFrameProfile::pluck('formula')->filter()
                ->countBy(fn ($f) => json_encode($f))->sortDesc()->take(25)->keys()->map(fn ($f) => json_decode($f, true))->values(),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'finishes' => Product::$finishCodes,
        ];
    }

    /**
     * The glazing checkboxes. A size outside the standard list that a row already has is offered too, so
     * it stays visible and saving can't silently drop it.
     *
     * @return array<int, array{value: float, label: string}>
     */
    private function glazingOptions(array $profiles): array
    {
        $labels = self::GLAZINGS;
        $used = collect($profiles)->flatMap(fn ($p) => array_merge($p['glass_thicknesses'] ?? [],
            collect($p['components'])->flatMap(fn ($c) => $c['glass_thicknesses'] ?? [])->all()));
        foreach ($used as $value) {
            $labels[(string) round((float) $value, 4)] ??= round((float) $value, 4).'"';
        }

        return collect($labels)->map(fn ($label, $value) => ['value' => (float) $value, 'label' => $label])
            ->sortBy('value')->values()->all();
    }

    /** @return array<int, array> */
    private function profiles(ConfiguratorFrameSeries $series): array
    {
        $part = fn ($model) => ['product_id' => $model->product_id, 'product' => $model->product ? $this->partSummary($model->product) : null];
        $glass = fn ($model) => $model->glass_thicknesses ?: null;

        return $series->profiles()->with('product', 'components.product', 'components.fasteners.product')->get()
            ->map(fn ($p) => $part($p) + [
                'id' => $p->id, 'role_label' => $p->role_label, 'formula' => $p->formula ?? [], 'condition' => $p->condition,
                'jamb_side' => $p->jamb_side, 'formula_variants' => $p->formula_variants ?: null,
                'glass_thicknesses' => $glass($p), 'section_height' => (float) $p->section_height, 'qty_per_opening' => (int) $p->qty_per_opening,
                'components' => $p->components->map(fn ($c) => $part($c) + [
                    'id' => $c->id, 'label' => $c->label, 'qty_type' => $c->qty_type, 'qty_per' => (float) $c->qty_per, 'glass_thicknesses' => $glass($c),
                    'fasteners' => $c->fasteners->map(fn ($f) => $part($f) + ['id' => $f->id, 'label' => $f->label, 'qty_per' => (float) $f->qty_per])->values()->all(),
                ])->values()->all(),
            ])->values()->all();
    }

    private function partSummary(Product $product): array
    {
        return $product->only(['id', 'part_number', 'finish', 'description']);
    }

    /** Changes only when the saved definition does — not when a linked product is edited or restocked. */
    private function version(array $profiles): string
    {
        $strip = function (array $rows) use (&$strip) {
            return array_map(function (array $row) use (&$strip) {
                unset($row['product']);
                foreach (['components', 'fasteners'] as $child) {
                    if (isset($row[$child])) {
                        $row[$child] = $strip($row[$child]);
                    }
                }

                return $row;
            }, $rows);
        };

        return sha1(json_encode($strip($profiles)));
    }
}
