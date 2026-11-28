<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ConfiguratorFrameComponent;
use App\Models\ConfiguratorFrameFastener;
use App\Models\ConfiguratorFrameProfile;
use App\Models\ConfiguratorFrameSeries;
use App\Models\ConfiguratorFrameSystem;
use App\Models\DoorFrameFrameConfig;
use App\Services\Configurator\BackerSelection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ConfiguratorCatalogController extends Controller
{
    /**
     * Full nested catalog tree: systems -> series -> profiles -> components -> fasteners.
     * Used by both the admin screen and the frame-series picker in the builder.
     */
    public function tree()
    {
        $systems = ConfiguratorFrameSystem::with([
            'series.profiles.product',
            'series.profiles.components.product',
            'series.profiles.components.fasteners.product',
        ])->orderBy('sort_order')->get();

        // Nested products here only need identity fields for BOM matching —
        // hide Product's $appends (quantity_available et al) so this tree,
        // which is re-fetched a lot (frame-series picker), doesn't pay for a
        // per-product reservation query on every product in the whole catalog.
        $systems->each(function ($system) {
            $system->series->each(function ($series) {
                $series->profiles->each(function ($profile) {
                    $profile->product?->makeHidden($profile->product->getAppends());
                    $profile->components->each(function ($component) {
                        $component->product?->makeHidden($component->product->getAppends());
                        $component->fasteners->each(function ($fastener) {
                            $fastener->product?->makeHidden($fastener->product->getAppends());
                        });
                    });
                });
            });
        });

        // How many openings use each series, for the admin's catalog list.
        $openings = DoorFrameFrameConfig::whereHas('configuration')->selectRaw('frame_series_id, count(*) as total')
            ->groupBy('frame_series_id')->pluck('total', 'frame_series_id');
        $systems->each(fn ($system) => $system->series->each(fn ($series) => $series->setAttribute('openings_count', (int) ($openings[$series->id] ?? 0))));

        return response()->json(['frame_systems' => $systems]);
    }

    // ---- Frame Systems ----

    public function storeSystem(Request $request)
    {
        $data = $this->validateOrFail($request, [
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:30|unique:configurator_frame_systems,code',
            'sort_order' => 'nullable|integer',
        ] + $this->systemTagRules());

        $system = ConfiguratorFrameSystem::create($data);

        return response()->json(['frame_system' => $system], 201);
    }

    public function updateSystem(Request $request, $id)
    {
        $system = ConfiguratorFrameSystem::findOrFail($id);

        $data = $this->validateOrFail($request, [
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:30|unique:configurator_frame_systems,code,'.$id,
            'sort_order' => 'nullable|integer',
        ] + $this->systemTagRules());

        $system->update($data);

        return response()->json(['frame_system' => $system]);
    }

    private function systemTagRules(): array
    {
        return ['manufacturer' => 'sometimes|required|in:'.implode(',', BackerSelection::MANUFACTURERS)];
    }

    private function dutyRule(): string
    {
        return 'sometimes|required|in:'.implode(',', array_keys(BackerSelection::DUTIES));
    }

    public function destroySystem($id)
    {
        ConfiguratorFrameSystem::findOrFail($id)->delete();

        return response()->json(['message' => 'Frame system deleted']);
    }

    // ---- Frame Series ----

    public function storeSeries(Request $request)
    {
        $data = $this->validateOrFail($request, [
            'frame_system_id' => 'required|exists:configurator_frame_systems,id',
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:30',
            'sort_order' => 'nullable|integer',
            'duty' => $this->dutyRule(),
        ]);

        $series = ConfiguratorFrameSeries::create($data);

        return response()->json(['frame_series' => $series], 201);
    }

    public function updateSeries(Request $request, $id)
    {
        $series = ConfiguratorFrameSeries::findOrFail($id);

        $data = $this->validateOrFail($request, [
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:30',
            'sort_order' => 'nullable|integer',
            'duty' => $this->dutyRule(),
        ]);

        $series->update($data);

        return response()->json(['frame_series' => $series]);
    }

    public function destroySeries($id)
    {
        ConfiguratorFrameSeries::findOrFail($id)->delete();

        return response()->json(['message' => 'Frame series deleted']);
    }

    /**
     * Duplicate a series within its frame system: a deep copy of its profiles, their components and
     * the components' fasteners (products, formulas, conditions, quantities and glass ranges kept).
     * Formulas refer to other profiles by role label, so the copy is self-contained. Existing
     * configurations keep pointing at the original series.
     */
    public function duplicateSeries(Request $request, $id)
    {
        $source = ConfiguratorFrameSeries::with('profiles.components.fasteners')->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:30',
            'sort_order' => 'nullable|integer',
            'duty' => $this->dutyRule(),
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }
        $data = $validator->validated();

        if (ConfiguratorFrameSeries::where('frame_system_id', $source->frame_system_id)->where('code', $data['code'])->exists()) {
            $reason = "A series with code {$data['code']} already exists in this frame system. Choose a different code.";

            return response()->json(['message' => $reason, 'errors' => ['code' => [$reason]]], 422);
        }

        $counts = ['profiles' => 0, 'components' => 0, 'fasteners' => 0];

        $copy = DB::transaction(function () use ($source, $data, &$counts) {
            $copy = $source->replicate();
            $copy->name = $data['name'];
            $copy->code = $data['code'];
            // A copy is often the same frame for another duty.
            $copy->duty = $data['duty'] ?? $source->duty;
            $copy->sort_order = $data['sort_order']
                ?? ((int) ConfiguratorFrameSeries::where('frame_system_id', $source->frame_system_id)->max('sort_order') + 1);
            $copy->save();

            foreach ($source->profiles as $profile) {
                $newProfile = $profile->replicate();
                $newProfile->frame_series_id = $copy->id;
                $newProfile->save();
                $counts['profiles']++;

                foreach ($profile->components as $component) {
                    $newComponent = $component->replicate();
                    $newComponent->frame_profile_id = $newProfile->id;
                    $newComponent->save();
                    $counts['components']++;

                    foreach ($component->fasteners as $fastener) {
                        $newFastener = $fastener->replicate();
                        $newFastener->frame_component_id = $newComponent->id;
                        $newFastener->save();
                        $counts['fasteners']++;
                    }
                }
            }

            return $copy;
        });

        return response()->json([
            'message' => "Series duplicated ({$counts['profiles']} profiles, {$counts['components']} components, {$counts['fasteners']} fasteners).",
            'frame_series' => $copy->load('profiles.components.fasteners'),
            'copied' => $counts,
        ], 201);
    }

    // ---- Frame Profiles (extrusions) ----

    public function storeProfile(Request $request)
    {
        $data = $this->validateOrFail($request, $this->profileRules());

        $profile = ConfiguratorFrameProfile::create($data);
        $profile->load('product');

        return response()->json(['frame_profile' => $profile], 201);
    }

    public function updateProfile(Request $request, $id)
    {
        $profile = ConfiguratorFrameProfile::findOrFail($id);

        $rules = $this->profileRules();
        unset($rules['frame_series_id']);
        $data = $this->validateOrFail($request, $rules);

        $profile->update($data);
        $profile->load('product');

        return response()->json(['frame_profile' => $profile]);
    }

    public function destroyProfile($id)
    {
        ConfiguratorFrameProfile::findOrFail($id)->delete();

        return response()->json(['message' => 'Frame profile deleted']);
    }

    private function profileRules(): array
    {
        return [
            'frame_series_id' => 'required|exists:configurator_frame_series,id',
            'role_label' => 'required|string|max:100',
            'product_id' => 'required|exists:products,id',
            'formula' => 'required|array',
            'formula.*.sign' => 'required|in:1,-1',
            // W/H/TH/fixed/if_threshold, or "section:<role label>"
            'formula.*.var' => 'required|string|max:150',
            'formula.*.value' => 'nullable|numeric',
            'condition' => 'nullable|in:single,pair,transom,threshold,transom_pair',
            'glass_thicknesses' => 'nullable|array',
            'glass_thicknesses.*' => 'numeric',
            'section_height' => 'nullable|numeric',
            'qty_per_opening' => 'nullable|integer|min:1',
            'sort_order' => 'nullable|integer',
        ];
    }

    // ---- Frame Components ----

    public function storeComponent(Request $request)
    {
        $data = $this->validateOrFail($request, [
            'frame_profile_id' => 'required|exists:configurator_frame_profiles,id',
            'label' => 'required|string|max:100',
            'product_id' => 'required|exists:products,id',
            'qty_type' => 'required|in:per_opening,per_door,per_length',
            'qty_per' => 'required|numeric|min:0',
            'sort_order' => 'nullable|integer',
        ]);

        $component = ConfiguratorFrameComponent::create($data);
        $component->load('product');

        return response()->json(['frame_component' => $component], 201);
    }

    public function updateComponent(Request $request, $id)
    {
        $component = ConfiguratorFrameComponent::findOrFail($id);

        $data = $this->validateOrFail($request, [
            'label' => 'required|string|max:100',
            'product_id' => 'required|exists:products,id',
            'qty_type' => 'required|in:per_opening,per_door,per_length',
            'qty_per' => 'required|numeric|min:0',
            'sort_order' => 'nullable|integer',
        ]);

        $component->update($data);
        $component->load('product');

        return response()->json(['frame_component' => $component]);
    }

    public function destroyComponent($id)
    {
        ConfiguratorFrameComponent::findOrFail($id)->delete();

        return response()->json(['message' => 'Frame component deleted']);
    }

    // ---- Frame Fasteners ----

    public function storeFastener(Request $request)
    {
        $data = $this->validateOrFail($request, [
            'frame_component_id' => 'required|exists:configurator_frame_components,id',
            'label' => 'required|string|max:100',
            'product_id' => 'required|exists:products,id',
            'qty_per' => 'required|numeric|min:0',
            'sort_order' => 'nullable|integer',
        ]);

        $fastener = ConfiguratorFrameFastener::create($data);
        $fastener->load('product');

        return response()->json(['frame_fastener' => $fastener], 201);
    }

    public function updateFastener(Request $request, $id)
    {
        $fastener = ConfiguratorFrameFastener::findOrFail($id);

        $data = $this->validateOrFail($request, [
            'label' => 'required|string|max:100',
            'product_id' => 'required|exists:products,id',
            'qty_per' => 'required|numeric|min:0',
            'sort_order' => 'nullable|integer',
        ]);

        $fastener->update($data);
        $fastener->load('product');

        return response()->json(['frame_fastener' => $fastener]);
    }

    public function destroyFastener($id)
    {
        ConfiguratorFrameFastener::findOrFail($id)->delete();

        return response()->json(['message' => 'Frame fastener deleted']);
    }

    private function validateOrFail(Request $request, array $rules): array
    {
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            abort(response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422));
        }

        return $validator->validated();
    }
}
