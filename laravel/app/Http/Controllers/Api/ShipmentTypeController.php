<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ShipmentCriterion;
use App\Models\ShipmentType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Admin-managed load categories (Metal, Glass, Doors, ...). They are one of the tags on shipment criteria. */
class ShipmentTypeController extends Controller
{
    public function index()
    {
        return response()->json(ShipmentType::orderBy('sort_order')->orderBy('name')->get());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100|unique:shipment_types,name', 'is_active' => 'boolean',
            'sort_order' => 'nullable|integer|min:0|max:100000',
        ]);
        $data['sort_order'] ??= (ShipmentType::max('sort_order') ?? 0) + 10;

        return response()->json(ShipmentType::create($data), 201);
    }

    public function update(Request $request, int $id)
    {
        $type = ShipmentType::findOrFail($id);
        $type->update($request->validate([
            'name' => ['sometimes', 'string', 'max:100', Rule::unique('shipment_types', 'name')->ignore($type->id)],
            'is_active' => 'sometimes|boolean', 'sort_order' => 'sometimes|integer|min:0|max:100000',
        ]));

        return response()->json($type);
    }

    /** Types already used by a shipment are kept (deactivate instead) so history stays intact. */
    public function destroy(int $id)
    {
        $type = ShipmentType::findOrFail($id);
        if (\App\Models\ShipmentLoad::where('shipment_type_id', $type->id)->exists()) {
            return response()->json(['message' => 'This type is used by shipments. Deactivate it instead.'], 422);
        }
        DB::transaction(function () use ($type) {
            // Drop the category's tag from the criteria that carried it.
            foreach (ShipmentCriterion::whereNotNull('load_type_ids')->get() as $criterion) {
                if (in_array($type->id, $criterion->load_type_ids, true)) {
                    $criterion->update(['load_type_ids' => array_values(array_diff($criterion->load_type_ids, [$type->id]))]);
                }
            }
            $type->delete();
        });

        return response()->json(['message' => 'Type deleted']);
    }
}
