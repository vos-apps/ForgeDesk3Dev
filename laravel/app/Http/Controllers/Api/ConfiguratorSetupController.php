<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ConfiguratorDoorType;
use App\Models\ConfiguratorFrameProfile;
use App\Models\ConfiguratorFrameSeries;
use App\Models\ConfiguratorFrameSystem;
use App\Models\ConfiguratorGlassSpec;
use App\Models\ConfiguratorHwlibBacker;
use App\Models\ConfiguratorHwlibItem;
use App\Models\ConfiguratorHwlibSet;
use App\Models\ConfiguratorHwlibVariable;
use App\Models\ConfiguratorMidLug;
use App\Models\ConfiguratorMillPart;
use App\Models\ConfiguratorRail;
use App\Models\ConfiguratorRailLug;
use App\Models\ConfiguratorSettingBlockKit;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameDoorConfig;
use App\Models\DoorFrameOpeningSpec;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Configurator\BackerSelection;
use App\Services\Configurator\SetupPreview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Configurator Admin beta (route middleware `admin`): choose a setup, see what it would produce. */
class ConfiguratorSetupController extends Controller
{
    public function options()
    {
        $systems = ConfiguratorFrameSystem::with(['series' => fn ($q) => $q->withCount('profiles')])->orderBy('sort_order')->orderBy('name')->get();
        $doorTypes = ConfiguratorDoorType::orderBy('series')->orderBy('stile_height')->get(['manufacturer', 'series', 'stile_name', 'std_top_rail_label', 'std_bot_rail_label']);

        return response()->json([
            'manufacturers' => collect(BackerSelection::MANUFACTURERS)->map(fn ($name) => [
                'name' => $name,
                'door_types' => $doorTypes->where('manufacturer', $name)->values(),
                'frame_systems' => $systems->where('manufacturer', $name)->map(fn ($s) => [
                    'id' => $s->id, 'name' => $s->name,
                    'series' => $s->series->map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'duty' => BackerSelection::dutyLabel($x->duty), 'parts' => $x->profiles_count]),
                ])->values(),
            ]),
            'door_series' => DoorFrameDoorConfig::$doorSeriesOptions,
            'rails' => ConfiguratorRail::orderBy('value_in')->get()->map(fn ($r) => [
                'manufacturer' => $r->manufacturer, 'type' => $r->rail_type, 'label' => $r->label,
                'series' => array_values(array_filter(array_keys(DoorFrameDoorConfig::$doorSeriesOptions), fn ($s) => $r->pnForSeries($s))),
            ]),
            'glazing' => ConfiguratorGlassSpec::orderBy('id')->pluck('thickness')->unique()->values(),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'finishes' => Product::$finishCodes,
            'hardware_sets' => ConfiguratorHwlibSet::with('businessJob:id,job_number,job_name')->withCount('setItems')->orderBy('name')->get()->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->name, 'is_pair' => $s->is_pair, 'items' => $s->set_items_count,
                'job' => $s->businessJob ? trim("{$s->businessJob->job_number} {$s->businessJob->job_name}") : 'No job',
            ]),
        ]);
    }

    /** Part numbers in a manufacturer's door catalog that aren't in inventory, so they'd be left off the parts list. */
    public function missingParts(Request $request)
    {
        $maker = $request->validate(['manufacturer' => ['required', Rule::in(BackerSelection::MANUFACTURERS)]])['manufacturer'];
        $numbers = collect([ConfiguratorDoorType::class, ConfiguratorRail::class, ConfiguratorRailLug::class, ConfiguratorMidLug::class,
            ConfiguratorGlassSpec::class, ConfiguratorSettingBlockKit::class])
            ->flatMap(fn ($model) => $model::madeBy($maker)->get())
            ->flatMap(fn ($row) => collect($row->getAttributes())->filter(fn ($v, $column) => $v && str_ends_with($column, '_pn')))
            ->unique()->values();
        // "P797-0R" is part P797 in mill finish.
        $base = fn (string $pn) => preg_replace('/-(BL|C2|DB|0R)$/', '', $pn);
        $stocked = Product::whereIn('part_number', $numbers->merge($numbers->map($base))->unique())->pluck('part_number')->flip();

        return response()->json(['missing' => $numbers->reject(fn ($pn) => $stocked->has($pn) || $stocked->has($base($pn)))->values()]);
    }

    public function millParts()
    {
        return response()->json(['parts' => ConfiguratorMillPart::orderBy('part_number')->get(['id', 'part_number'])->map(fn ($p) => $p->toArray()
            + ['description' => Product::where('part_number', $p->part_number)->value('description')])]);
    }

    public function storeMillPart(Request $request)
    {
        $pn = trim($request->validate(['part_number' => 'required|string|max:255'])['part_number']);
        // Without a mill version the tag could only hide a wrong finish.
        if (! Product::where('part_number', $pn)->where('finish', '0R')->exists()) {
            throw ValidationException::withMessages(['part_number' => "{$pn} isn't in inventory in mill finish (0R)."]);
        }
        ConfiguratorMillPart::firstOrCreate(['part_number' => $pn]);

        return $this->millParts();
    }

    public function destroyMillPart(int $id)
    {
        ConfiguratorMillPart::findOrFail($id)->delete();

        return $this->millParts();
    }

    /** Choices for what a frame backer cuts into, and for which standard strikes a strike replaces. */
    public function hardware(Request $request)
    {
        $maker = $request->validate(['manufacturer' => ['required', Rule::in(BackerSelection::MANUFACTURERS)]])['manufacturer'];
        // Categories that bring a standard strike, and the categories those strikes are in.
        $locks = ConfiguratorHwlibItem::with('category', 'defaultStrikeItem')->whereNotNull('default_strike_item_id')->get();

        return response()->json([
            'lock_categories' => $locks->pluck('category')->filter()->unique('id')->map->only(['id', 'name'])->sortBy('name')->values(),
            'strike_categories' => $locks->pluck('defaultStrikeItem.category_id')->filter()->unique()->values(),
            'parts' => $this->uprights($maker),
            'heights' => ConfiguratorHwlibVariable::where('code', 'like', '%AFF')->orderBy('label')->get(['code', 'label']),
        ]);
    }

    /** Frame parts that stand on the floor or threshold, so a height above the floor can be found on them. */
    private function uprights(string $maker)
    {
        return ConfiguratorFrameProfile::whereHas('frameSeries.frameSystem', fn ($q) => $q->where('manufacturer', $maker))->get()
            ->filter(function ($p) {
                $up = collect($p->formula)->filter(fn ($t) => in_array($t['var'] ?? '', ['H', 'TH'], true));

                return $up->isNotEmpty() && $up->every(fn ($t) => ($t['sign'] ?? 1) > 0);
            })
            ->flatMap(fn ($p) => [...$p->labelsFor('single'), ...$p->labelsFor('pair')])->unique()->sort()->values();
    }

    public function updateHardware(Request $request, int $id)
    {
        $data = $request->validate(['replaces_strike_for' => 'present|array', 'replaces_strike_for.*' => 'integer|exists:configurator_hwlib_categories,id']);
        ConfiguratorHwlibItem::findOrFail($id)->update(['replaces_strike_for' => $data['replaces_strike_for'] ?: null]);

        return response()->json(['message' => 'Saved']);
    }

    /** What one of an item's frame backers cuts into, for every duty it is used on. */
    public function updateCuts(Request $request, int $id)
    {
        $cutting = ! empty($request->input('cuts_into'));
        $data = $request->validate([
            'manufacturer' => ['required', Rule::in(BackerSelection::MANUFACTURERS)],
            'backer_id' => 'required|integer',
            'cuts_into' => 'present|array',
            'cuts_into.*' => 'string|max:255',
            'centered_on' => [Rule::requiredIf($cutting), 'nullable', 'string', 'exists:configurator_hwlib_variables,code'],
            'length' => [Rule::requiredIf($cutting), 'nullable', 'numeric', 'gt:0', 'max:999'],
        ], [
            'centered_on.required' => 'Choose what the backer is centered on.',
            'length.required' => 'Enter the backer length, so the pieces around it can be worked out.',
        ]);
        $rows = ConfiguratorHwlibItem::findOrFail($id)->backers()->where(['side' => 'frame', 'manufacturer' => $data['manufacturer'], 'backer_id' => $data['backer_id']])->get();
        abort_if($rows->isEmpty(), 404);

        DB::transaction(function () use ($data, $rows, $cutting) {
            $rows->each->update(['cuts_into' => $cutting ? $data['cuts_into'] : null, 'centered_on' => $cutting ? $data['centered_on'] : null]);
            if ($cutting) {
                ConfiguratorHwlibBacker::whereKey($data['backer_id'])->update(['length' => $data['length']]);
            }
        });

        return response()->json(['message' => 'Saved']);
    }

    public function preview(Request $request, SetupPreview $preview)
    {
        $data = $request->validate([
            'manufacturer' => ['required', Rule::in(BackerSelection::MANUFACTURERS)],
            'job_scope' => ['required', Rule::in(array_keys(DoorFrameConfiguration::$jobScopes))],
            'door_series' => ['nullable', Rule::in(array_keys(DoorFrameDoorConfig::$doorSeriesOptions))],
            'stile_width' => 'nullable|required_with:door_series|string',
            'top_rail_label' => 'nullable|required_with:door_series|string',
            'bot_rail_label' => 'nullable|required_with:door_series|string',
            'mid_rail_label' => 'nullable|string',
            'mid_loc1' => 'nullable|required_with:mid_rail_label|numeric|min:0|max:999',
            'frame_series_id' => 'nullable|integer|exists:configurator_frame_series,id',
            'has_threshold' => 'boolean',
            'has_transom' => 'boolean',
            'transom_glazing' => 'nullable|required_if:has_transom,true|in:0.25,0.5,1.0',
            'total_frame_height' => 'nullable|required_if:has_transom,true|numeric|min:0|max:999',
            'hardware_set_id' => 'nullable|integer|exists:configurator_hwlib_sets,id',
            'opening_type' => ['required', Rule::in(array_keys(DoorFrameOpeningSpec::$openingTypes))],
            'hand_single' => ['nullable', 'required_if:opening_type,single', Rule::in(array_keys(DoorFrameOpeningSpec::$handSingleOptions))],
            'hand_pair' => ['nullable', 'required_if:opening_type,pair', Rule::in(array_keys(DoorFrameOpeningSpec::$handPairOptions))],
            'door_opening_width' => 'required|numeric|gt:0|max:999',
            'door_opening_height' => 'required|numeric|gt:0|max:999',
            'hinging' => ['required', Rule::in(array_keys(DoorFrameOpeningSpec::$hingingOptions))],
            'finish' => ['required', Rule::in(array_keys(DoorFrameOpeningSpec::$finishOptions))],
            'glazing' => 'nullable|string|exists:configurator_glass_specs,thickness',
        ]);

        // A frame decides its opening's manufacturer, so another one's frame would quietly override the choice.
        if (! empty($data['frame_series_id'])
            && ConfiguratorFrameSeries::with('frameSystem')->find($data['frame_series_id'])->frameSystem?->manufacturer !== $data['manufacturer']) {
            throw ValidationException::withMessages(['frame_series_id' => "That frame series isn't a {$data['manufacturer']} frame."]);
        }
        if (! empty($data['hardware_set_id']) && ConfiguratorHwlibSet::find($data['hardware_set_id'])->is_pair !== ($data['opening_type'] === 'pair')) {
            throw ValidationException::withMessages(['hardware_set_id' => "That hardware set is not for a {$data['opening_type']} opening."]);
        }

        return response()->json($preview->run($data));
    }
}
