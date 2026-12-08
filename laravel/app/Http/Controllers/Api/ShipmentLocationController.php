<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Models\ShipmentLocation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Shipping address book (Admin > Shipping Settings): the fixed-address pickup / drop-off places, including those saved
 * through "Other" on a shipment. The built-in Jobsite and Other entries take an address per shipment and aren't listed.
 * Shipments keep a copy of the address they were saved with, so editing an entry doesn't change existing shipments.
 */
class ShipmentLocationController extends Controller
{
    public function index()
    {
        $used = Shipment::withTrashed()->selectRaw('pickup_location_id AS id')->whereNotNull('pickup_location_id')
            ->union(Shipment::withTrashed()->selectRaw('dropoff_location_id AS id')->whereNotNull('dropoff_location_id'))
            ->pluck('id')->countBy();

        return ShipmentLocation::where('requires_address', false)->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (ShipmentLocation $l) => $l->toArray() + ['in_use' => $used->has($l->id)]);
    }

    public function store(Request $request)
    {
        return response()->json(ShipmentLocation::create($this->validated($request) + ['requires_address' => false, 'saves_visits' => false]), 201);
    }

    public function update(Request $request, int $id)
    {
        $loc = $this->entry($id);
        $loc->update($this->validated($request, $loc));

        return $loc;
    }

    /** Only entries no shipment has used: the rest are deactivated instead, so old shipments keep their name. */
    public function destroy(int $id)
    {
        $loc = $this->entry($id);
        $used = Shipment::withTrashed()->where(fn ($q) => $q->where('pickup_location_id', $id)->orWhere('dropoff_location_id', $id))->exists();
        if ($used) {
            throw ValidationException::withMessages(['id' => "{$loc->name} is on existing shipments. Deactivate it instead, so it stops appearing in the list."]);
        }
        $loc->delete();

        return response()->json(['deleted' => true]);
    }

    private function entry(int $id): ShipmentLocation
    {
        return ShipmentLocation::where('requires_address', false)->findOrFail($id);
    }

    private function validated(Request $request, ?ShipmentLocation $loc = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(['pickup', 'dropoff', 'both'])],
            'address' => 'nullable|string|max:500',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'is_active' => 'sometimes|boolean',
            'sort_order' => 'sometimes|integer|min:0|max:100000',
        ]);
        $data['name'] = trim($data['name']);
        $clash = ShipmentLocation::whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->when($loc, fn ($q) => $q->where('id', '<>', $loc->id))->exists();
        if ($clash) {
            throw ValidationException::withMessages(['name' => 'There is already a location with that name.']);
        }
        // Coordinates belong to the address they were looked up with: a hand-typed address drops them.
        if (! array_key_exists('lat', $data) || $data['lat'] === null || $data['lng'] === null) {
            $data['lat'] = $data['lng'] = null;
        }

        return $data;
    }
}
