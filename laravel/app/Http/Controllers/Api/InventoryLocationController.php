<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InventoryLocation;
use App\Models\InventoryTransaction;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryLocationController extends Controller
{
    /**
     * Get all locations for a specific product
     */
    public function index(Product $product)
    {
        try {
            $locations = $product->inventoryLocations()
                ->with(['storageLocation', 'boxLabel:id,box_number,name,deleted_at'])
                ->orderBy('is_primary', 'desc')
                ->orderByRaw('box_label_id IS NOT NULL')
                ->orderBy('id')
                ->get();

            // Ensure all locations have valid data
            $locations = $locations->map(function ($location) {
                // Ensure numeric values are not null
                $location->quantity = $location->quantity ?? 0;
                $location->quantity_committed = $location->quantity_committed ?? 0;

                return $location;
            });

            return response()->json($locations);
        } catch (\Exception $e) {
            \Log::error('Error loading product locations', [
                'product_id' => $product->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Return empty array to prevent frontend crashes
            // Frontend will show error notification but continue functioning
            return response()->json([]);
        }
    }

    /**
     * Add a new location to a product
     */
    public function store(Request $request, Product $product)
    {
        $validated = $request->validate([
            'storage_location_id' => 'required|exists:storage_locations,id',
            'quantity' => 'required|integer|min:0',
            'is_primary' => 'nullable|boolean',
            'notes' => 'nullable|string',
        ]);

        // Seeding a bin with stock changes on-hand quantity without a transaction
        // record, so it needs the same permission as a manual adjustment.
        if ((int) $validated['quantity'] > 0 && ! $request->user()->hasPermission('inventory.adjust')) {
            return $this->adjustDenied();
        }

        // Check if location already exists for this product
        $exists = $product->inventoryLocations()->loose()
            ->where('storage_location_id', $validated['storage_location_id'])
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'This storage location already exists for this product',
                'errors' => ['storage_location_id' => ['Storage location already exists']],
            ], 422);
        }

        // If this is marked as primary, unset other primary locations
        if ($validated['is_primary'] ?? false) {
            $product->inventoryLocations()->update(['is_primary' => false]);
        }

        $location = $product->inventoryLocations()->create([
            'storage_location_id' => $validated['storage_location_id'],
            'quantity' => $validated['quantity'],
            'quantity_committed' => 0,
            'is_primary' => $validated['is_primary'] ?? false,
            'notes' => $validated['notes'] ?? null,
        ]);

        // Recalculate product total quantities
        $this->updateProductTotals($product);

        // Load storage location for response
        $location->load('storageLocation');

        return response()->json($location, 201);
    }

    /** A box's stock row follows its box: change it by editing the box (adjust and transfer still work on it). */
    private function inBox(InventoryLocation $location)
    {
        $number = $location->boxLabel?->box_number ?? 'a box';

        return response()->json(['message' => "This stock is packed in {$number}. Edit the box to change it."], 422);
    }

    private function adjustDenied()
    {
        return response()->json(['message' => 'Changing stock quantity requires the inventory.adjust permission.'], 403);
    }

    /**
     * Update a specific location
     */
    public function update(Request $request, Product $product, InventoryLocation $location)
    {
        // Verify the location belongs to this product
        if ($location->product_id !== $product->id) {
            return response()->json(['message' => 'Location not found'], 404);
        }

        if ($location->box_label_id) {
            return $this->inBox($location);
        }

        $validated = $request->validate([
            'storage_location_id' => 'required|exists:storage_locations,id',
            'quantity' => 'required|integer|min:0',
            'is_primary' => 'nullable|boolean',
            'notes' => 'nullable|string',
        ]);

        // Editing the quantity directly is a stock adjustment — gate it like one.
        if ((int) $validated['quantity'] !== (int) $location->quantity && ! $request->user()->hasPermission('inventory.adjust')) {
            return $this->adjustDenied();
        }

        // Check if new storage location conflicts with another location
        if ($validated['storage_location_id'] !== $location->storage_location_id) {
            $exists = $product->inventoryLocations()->loose()
                ->where('storage_location_id', $validated['storage_location_id'])
                ->where('id', '!=', $location->id)
                ->exists();

            if ($exists) {
                return response()->json([
                    'message' => 'This storage location already exists for this product',
                    'errors' => ['storage_location_id' => ['Storage location already exists']],
                ], 422);
            }
        }

        // If this is marked as primary, unset other primary locations
        if ($validated['is_primary'] ?? false) {
            $product->inventoryLocations()
                ->where('id', '!=', $location->id)
                ->update(['is_primary' => false]);
        }

        $location->update($validated);

        // Recalculate product total quantities
        $this->updateProductTotals($product);

        // Load storage location for response
        $location->load('storageLocation');

        return response()->json($location);
    }

    /**
     * Delete a location
     */
    public function destroy(Product $product, InventoryLocation $location)
    {
        // Verify the location belongs to this product
        if ($location->product_id !== $product->id) {
            return response()->json(['message' => 'Location not found'], 404);
        }

        if ($location->box_label_id) {
            return $this->inBox($location);
        }

        // Prevent deletion if there's quantity at this location
        if ($location->quantity > 0) {
            return response()->json([
                'message' => 'Cannot delete location with inventory. Please transfer or adjust quantity to zero first.',
                'errors' => ['quantity' => ['Location has inventory']],
            ], 422);
        }

        $location->delete();

        // Recalculate product total quantities
        $this->updateProductTotals($product);

        return response()->json(['message' => 'Location deleted successfully'], 200);
    }

    /**
     * Transfer inventory between locations
     */
    public function transfer(Request $request, Product $product)
    {
        $validated = $request->validate([
            'from_location_id' => 'required|exists:inventory_locations,id',
            'to_location_id' => 'required|exists:inventory_locations,id|different:from_location_id',
            'quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string',
        ]);

        $fromLocation = InventoryLocation::findOrFail($validated['from_location_id']);
        $toLocation = InventoryLocation::findOrFail($validated['to_location_id']);

        // Verify both locations belong to this product
        if ($fromLocation->product_id !== $product->id || $toLocation->product_id !== $product->id) {
            return response()->json(['message' => 'Invalid locations'], 404);
        }

        DB::beginTransaction();
        try {
            // Lock both bins (in id order, to avoid deadlocks) and re-read them so
            // two concurrent transfers can't both spend the same stock.
            $locked = InventoryLocation::whereIn('id', [$fromLocation->id, $toLocation->id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $fromLocation = $locked[$fromLocation->id];
            $toLocation = $locked[$toLocation->id];

            // Check the source bin holds enough (commitments are the product's, not a bin's)
            if ((float) $fromLocation->quantity < $validated['quantity']) {
                DB::rollBack();

                return response()->json([
                    'message' => 'Not enough stock at the source location',
                    'errors' => ['quantity' => ['Not enough stock at the source location']],
                ], 422);
            }

            // Capture product quantity before transfer
            $quantityBefore = $product->quantity_on_hand;

            // Reduce from source
            $fromLocation->quantity -= $validated['quantity'];
            $fromLocation->save();

            // Add to destination
            $toLocation->quantity += $validated['quantity'];
            $toLocation->save();

            // Product total quantity doesn't change in transfer, but we log it for audit trail
            $quantityAfter = $product->quantity_on_hand;

            // Load storage locations for transaction notes
            $fromLocation->load('storageLocation');
            $toLocation->load('storageLocation');

            $fromLocationName = $fromLocation->storageLocation->name ?? 'Unknown';
            $toLocationName = $toLocation->storageLocation->name ?? 'Unknown';

            // Create inventory transaction
            InventoryTransaction::create([
                'product_id' => $product->id,
                'type' => 'transfer',
                'quantity' => $validated['quantity'],
                'quantity_before' => $quantityBefore,
                'quantity_after' => $quantityAfter,
                'reference_number' => "Transfer: {$fromLocationName} → {$toLocationName}",
                'reference_type' => 'location_transfer',
                'reference_id' => $toLocation->id,
                'notes' => "Transferred {$validated['quantity']} from {$fromLocationName} to {$toLocationName}".
                           (! empty($validated['notes']) ? "\n".$validated['notes'] : ''),
                'user_id' => auth()->id(),
                'transaction_date' => now(),
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Inventory transferred successfully',
                'from_location' => $fromLocation->fresh(),
                'to_location' => $toLocation->fresh(),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['message' => 'Transfer failed'], 500);
        }
    }

    /**
     * Move stock from one inventory location row to any storage location,
     * creating the destination row for the product if it doesn't exist yet.
     */
    public function transferToStorageLocation(Request $request)
    {
        $validated = $request->validate([
            'from_inventory_location_id' => 'required|exists:inventory_locations,id',
            'to_storage_location_id' => 'required|exists:storage_locations,id',
            'quantity' => 'required|numeric|min:0.1',
            'notes' => 'nullable|string',
        ]);

        $source = InventoryLocation::findOrFail($validated['from_inventory_location_id']);
        if ((int) $source->storage_location_id === (int) $validated['to_storage_location_id']) {
            return response()->json(['message' => 'Source and destination are the same location'], 422);
        }

        $product = Product::findOrFail($source->product_id);
        $qty = round((float) $validated['quantity'], 1);

        try {
            DB::beginTransaction();

            $dest = InventoryLocation::firstOrCreate(
                ['product_id' => $product->id, 'storage_location_id' => $validated['to_storage_location_id'], 'box_label_id' => null],
                ['quantity' => 0, 'quantity_committed' => 0, 'is_primary' => false]
            );

            $locked = InventoryLocation::whereIn('id', [$source->id, $dest->id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $locked[$source->id];
            $dest = $locked[$dest->id];

            if ((float) $source->quantity < $qty) {
                DB::rollBack();

                return response()->json([
                    'message' => 'Not enough stock at the source location',
                    'errors' => ['quantity' => ['Not enough stock at the source location']],
                ], 422);
            }

            $quantityBefore = $product->quantity_on_hand;

            $source->quantity -= $qty;
            $source->save();
            $dest->quantity += $qty;
            $dest->save();

            $source->load('storageLocation');
            $dest->load('storageLocation');
            $fromName = $source->storageLocation->name ?? 'Unknown';
            $toName = $dest->storageLocation->name ?? 'Unknown';

            InventoryTransaction::create([
                'product_id' => $product->id,
                'type' => 'transfer',
                'quantity' => $qty,
                'quantity_before' => $quantityBefore,
                'quantity_after' => $product->quantity_on_hand,
                'reference_number' => "Transfer: {$fromName} → {$toName}",
                'reference_type' => 'location_transfer',
                'reference_id' => $dest->id,
                'notes' => "Transferred {$qty} from {$fromName} to {$toName}".
                           (! empty($validated['notes']) ? "\n".$validated['notes'] : ''),
                'user_id' => auth()->id(),
                'transaction_date' => now(),
            ]);

            DB::commit();

            return response()->json(['message' => 'Inventory transferred successfully']);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['message' => 'Transfer failed'], 500);
        }
    }

    /**
     * Adjust quantity at a specific location
     */
    public function adjust(Request $request, Product $product, InventoryLocation $location)
    {
        // Verify the location belongs to this product
        if ($location->product_id !== $product->id) {
            return response()->json(['message' => 'Location not found'], 404);
        }

        $validated = $request->validate([
            'quantity' => 'required|integer',
            'type' => 'required|in:receipt,adjustment,cycle_count,return',
            'notes' => 'nullable|string',
        ]);

        DB::beginTransaction();

        // Lock the bin so concurrent adjustments apply to the current quantity.
        $location = InventoryLocation::whereKey($location->id)->lockForUpdate()->first();
        $locationQuantityBefore = $location->quantity;
        $location->quantity += $validated['quantity'];

        if ($location->quantity < 0) {
            DB::rollBack();

            return response()->json([
                'message' => 'Adjustment would result in negative quantity',
                'errors' => ['quantity' => ['Invalid adjustment']],
            ], 422);
        }

        // Capture product quantity before adjustment
        $productQuantityBefore = $product->quantity_on_hand;

        $location->save();

        // Recalculate product total quantities
        $this->updateProductTotals($product);

        // Capture product quantity after adjustment
        $product->refresh();
        $productQuantityAfter = $product->quantity_on_hand;

        // Load storage location for transaction notes
        $location->load('storageLocation');
        $locationName = $location->storageLocation->name ?? 'Unknown';

        // Create inventory transaction
        InventoryTransaction::create([
            'product_id' => $product->id,
            'type' => $validated['type'],
            'quantity' => $validated['quantity'],
            'quantity_before' => $productQuantityBefore,
            'quantity_after' => $productQuantityAfter,
            'reference_number' => "Location: {$locationName}",
            'reference_type' => 'location_adjustment',
            'reference_id' => $location->id,
            'notes' => "Adjusted quantity at {$locationName} by {$validated['quantity']} (Location: {$locationQuantityBefore} → {$location->quantity})".
                       (! empty($validated['notes']) ? "\n".$validated['notes'] : ''),
            'user_id' => auth()->id(),
            'transaction_date' => now(),
        ]);

        DB::commit();

        return response()->json([
            'message' => 'Quantity adjusted successfully',
            'location' => $location->fresh(),
            'quantity_before' => $locationQuantityBefore,
            'quantity_after' => $location->quantity,
        ]);
    }

    /**
     * Get location statistics
     */
    public function statistics(Product $product)
    {
        $locations = $product->inventoryLocations()->with('storageLocation')->get();
        $total = (float) $locations->sum('quantity');
        // Committed and available are the product's, from open job reservations: the same figures as its header.
        $committed = (float) $product->committed_from_reservations;

        $stats = [
            'total_locations' => $locations->count(),
            'total_quantity' => $total,
            'total_committed' => $committed,
            'total_available' => $total - $committed,
            'locations' => $locations->map(function ($loc) {
                return [
                    'id' => $loc->id,
                    'storage_location_id' => $loc->storage_location_id,
                    'storage_location' => $loc->storageLocation,
                    'quantity' => $loc->quantity,
                    'is_primary' => $loc->is_primary,
                    'percentage' => 0, // Will be calculated below
                ];
            }),
        ];

        // Calculate percentage distribution
        if ($stats['total_quantity'] > 0) {
            $stats['locations'] = $stats['locations']->map(function ($loc) use ($stats) {
                $loc['percentage'] = round(($loc['quantity'] / $stats['total_quantity']) * 100, 1);

                return $loc;
            });
        }

        return response()->json($stats);
    }

    /**
     * Get all active products that have no inventory_location record pointing to any storage location.
     * These are products that are "unassigned" — no location data at all.
     */
    public function productsWithoutStorageLocation()
    {
        $products = Product::whereNull('deleted_at')
            ->whereDoesntHave('inventoryLocations', fn ($q) => $q->whereNotNull('storage_location_id')->whereNull('deleted_at')
            )
            ->orderBy('sku')
            ->get()
            ->map(fn ($p) => [
                'product_id' => $p->id,
                'sku' => $p->sku,
                'part_number' => $p->part_number,
                'description' => $p->description,
                'quantity_on_hand' => $p->quantity_on_hand,
                'quantity_committed' => $p->quantity_committed,
            ]);

        return response()->json([
            'items' => $products,
            'count' => $products->count(),
        ]);
    }

    /**
     * Get all storage locations being used in inventory
     * This returns the hierarchical storage locations that have inventory
     */
    public function getAllLocations()
    {
        $storageLocationIds = InventoryLocation::select('storage_location_id')
            ->distinct()
            ->pluck('storage_location_id');

        $locations = \App\Models\StorageLocation::whereIn('id', $storageLocationIds)
            ->orderBy('name')
            ->get();

        return response()->json($locations);
    }

    /**
     * Helper: Update product totals from locations
     */
    private function updateProductTotals(Product $product)
    {
        $product->recalculateQuantitiesFromLocations();
    }
}
