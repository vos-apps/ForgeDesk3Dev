<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FdElevationType;
use App\Models\ShipmentCheckItem;
use App\Models\ShipmentCriterion;
use App\Models\ShipmentType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The single list of shipping inspection criteria, and the tags that decide which shipments are asked each one. */
class ShipmentCriterionController extends Controller
{
    public function index()
    {
        return response()->json(ShipmentCriterion::orderBy('sort_order')->orderBy('id')->get());
    }

    /** What a criterion can be tagged with. */
    public function tagOptions()
    {
        return response()->json([
            'load_types' => ShipmentType::orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'is_active']),
            'elevation_types' => FdElevationType::orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'active']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->rules($request, true);
        $data['sort_order'] = (ShipmentCriterion::max('sort_order') ?? 0) + 10;

        return response()->json(ShipmentCriterion::create($data)->fresh(), 201);
    }

    /** Past inspections snapshot wording and answer type, so edits never alter history. */
    public function update(Request $request, int $id)
    {
        $criterion = ShipmentCriterion::findOrFail($id);
        $data = $this->rules($request, false);
        if (($data['input_type'] ?? $criterion->input_type) === 'choice' && empty($data['options'] ?? $criterion->options)) {
            return response()->json(['message' => 'Choice items need at least one option.'], 422);
        }
        $merged = array_merge($criterion->only(['ask_pre', 'ask_post']), $data);
        if (! $merged['ask_pre'] && ! $merged['ask_post']) {
            return response()->json(['message' => 'Ask it before shipping, on delivery, or both. To stop asking it, switch it off.'], 422);
        }
        $criterion->update($data);

        return response()->json($criterion->fresh());
    }

    /** Drag-and-drop: `ids` is the full new order of the list. */
    public function reorder(Request $request)
    {
        $data = $request->validate(['ids' => 'required|array|max:1000', 'ids.*' => 'integer|distinct']);
        $all = ShipmentCriterion::pluck('id');
        if ($all->diff($data['ids'])->isNotEmpty() || collect($data['ids'])->diff($all)->isNotEmpty()) {
            return response()->json(['message' => 'The list is out of date. Reload and try again.'], 422);
        }
        DB::transaction(function () use ($data) {
            foreach (array_values($data['ids']) as $pos => $id) {
                ShipmentCriterion::whereKey($id)->update(['sort_order' => ($pos + 1) * 10]);
            }
        });

        return $this->index();
    }

    public function destroy(int $id)
    {
        ShipmentCriterion::findOrFail($id)->delete();

        return response()->json(['message' => 'Criterion deleted']);
    }

    private function rules(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';
        $data = $request->validate([
            'label' => [$req, 'string', 'max:255'],
            'input_type' => [$req, Rule::in(ShipmentCheckItem::INPUT_TYPES)],
            'unit' => 'nullable|string|max:20',
            'options' => 'nullable|array|max:50', 'options.*' => 'string|max:100',
            'required' => 'sometimes|boolean', 'photo_required' => 'sometimes|boolean',
            'critical' => 'sometimes|boolean', 'is_active' => 'sometimes|boolean',
            'ask_pre' => 'sometimes|boolean', 'ask_post' => 'sometimes|boolean', 'every_shipment' => 'sometimes|boolean',
            'load_type_ids' => 'sometimes|array|max:100', 'load_type_ids.*' => 'integer|distinct|exists:shipment_types,id',
            'elevation_tags' => 'sometimes|array|max:200',
            'elevation_tags.*.type_id' => 'present|nullable|integer|exists:fd_elevation_types,id',
            'elevation_tags.*.build' => ['required', Rule::in(ShipmentCriterion::BUILDS)],
        ]);
        if ($creating && ($data['input_type'] ?? null) === 'choice' && empty($data['options'])) {
            abort(response()->json(['message' => 'Choice items need at least one option.'], 422));
        }
        if ($creating && ! ($data['ask_pre'] ?? true) && ! ($data['ask_post'] ?? true)) {
            abort(response()->json(['message' => 'Ask it before shipping, on delivery, or both.'], 422));
        }
        if (($data['input_type'] ?? null) && $data['input_type'] !== 'choice') {
            $data['options'] = null;
        }
        if (isset($data['load_type_ids'])) {
            $data['load_type_ids'] = array_map('intval', array_values($data['load_type_ids']));
        }
        if (isset($data['elevation_tags'])) {
            $data['elevation_tags'] = collect($data['elevation_tags'])
                ->map(fn ($t) => ['type_id' => $t['type_id'] === null ? null : (int) $t['type_id'], 'build' => $t['build']])
                ->unique()->values()->all();
        }

        return $data;
    }
}
