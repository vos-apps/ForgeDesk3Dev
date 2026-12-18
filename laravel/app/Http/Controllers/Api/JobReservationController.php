<?php

namespace App\Http\Controllers\Api;

use App\Support\Search;
use App\Http\Controllers\Controller;
use App\Models\InventoryLocation;
use App\Models\InventoryTransaction;
use App\Models\JobReservation;
use App\Models\JobReservationItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class JobReservationController extends Controller
{
    /**
     * List all job reservations with summary data
     * If $product is provided, returns reservations for that specific product (old API compatibility)
     */
    public function index($product = null)
    {
        try {
            // Old API: product-specific reservations
            if ($product !== null) {
                // Get reservations that include this product as a line item
                $reservations = JobReservation::whereHas('items', function ($query) use ($product) {
                    $query->where('product_id', $product);
                })
                    ->with(['items' => function ($query) use ($product) {
                        $query->where('product_id', $product);
                    }])
                    ->orderByRaw("CASE WHEN status IN ('fulfilled', 'cancelled') THEN 1 ELSE 0 END")
                    ->orderBy('created_at', 'desc')
                    ->get()
                    ->map(function ($reservation) {
                        $item = $reservation->items->first(); // Get this product's line item

                        return [
                            'id' => $reservation->id,
                            'job_number' => $reservation->job_number,
                            'job_name' => $reservation->job_name,
                            'status' => $reservation->status,
                            'quantity_reserved' => $item->committed_qty,
                            'quantity_fulfilled' => $item->consumed_qty,
                            'reserved_date' => $reservation->created_at->format('Y-m-d'),
                            'needed_date' => $reservation->needed_by?->format('Y-m-d'),
                            'notes' => $reservation->notes,
                            'created_at' => $reservation->created_at->toISOString(),
                            'updated_at' => $reservation->updated_at->toISOString(),
                        ];
                    });

                return response()->json($reservations);
            }

            // New API: all job reservations
            $reservations = JobReservation::with(['items', 'fulfilledBy'])
                ->orderByRaw("CASE WHEN status IN ('fulfilled', 'cancelled') THEN 1 ELSE 0 END")
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function ($reservation) {
                    return [
                        'id' => $reservation->id,
                        'job_number' => $reservation->job_number,
                        'release_number' => $reservation->release_number,
                        'job_name' => $reservation->job_name,
                        'requested_by' => $reservation->requested_by,
                        'requested_by_id' => $reservation->requested_by_id,
                        'needed_by' => $reservation->needed_by?->format('Y-m-d'),
                        'status' => $reservation->status,
                        'status_label' => $reservation->status_label,
                        'notes' => $reservation->notes,
                        'fulfilled_by_id' => $reservation->fulfilled_by_id,
                        'fulfilled_by_name' => $reservation->fulfilledBy?->name,
                        'fulfilled_at' => $reservation->fulfilled_at?->format('Y-m-d H:i:s'),
                        'created_at' => $reservation->created_at->format('Y-m-d H:i:s'),
                        'items_count' => $reservation->items->count(),
                        'total_requested' => $reservation->items->sum('requested_qty'),
                        'total_committed' => $reservation->items->sum('committed_qty'),
                        'total_consumed' => $reservation->items->sum('consumed_qty'),
                    ];
                });

            return response()->json([
                'reservations' => $reservations,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to list reservations', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'error' => 'Failed to list reservations',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get detailed reservation with line items
     */
    /** Net-price cost summary of one reservation (office staff, managers, admins). */
    public function cost($id, \App\Services\ReservationCostSummary $summary)
    {
        return response()->json($summary->summarize(JobReservation::findOrFail($id)));
    }

    /** The same summary as a PDF download. */
    public function exportCost($id, \App\Services\ReservationCostSummary $summary)
    {
        $data = $summary->summarize(JobReservation::findOrFail($id));
        $r = $data['reservation'];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdfs.reservation-cost', ['data' => $data]);
        $pdf->setPaper('letter', 'portrait');

        return $pdf->download('Reservation_Cost_'.preg_replace('/[^A-Za-z0-9_-]/', '_', ($r['job_number'] ?? 'job').'_'.($r['release_number'] ?? '')).'_'.date('Ymd').'.pdf');
    }

    public function show($id)
    {
        try {
            $reservation = JobReservation::with(['items.product.inventoryLocations.storageLocation', 'fulfilledBy'])->findOrFail($id);

            $items = $reservation->items->map(function ($item) {
                $locations = $item->product->inventoryLocations->map(function ($loc) {
                    return [
                        'id' => $loc->id,
                        'bin' => $loc->storageLocation?->name ?? 'Unassigned',
                        'bin_code' => $loc->storageLocation?->code,
                        'quantity' => $loc->quantity,
                        'quantity_committed' => $loc->quantity_committed,
                        'quantity_available' => $loc->quantity_available,
                        'is_primary' => $loc->is_primary,
                    ];
                })->sortByDesc('is_primary')->values();

                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'requested_qty' => $item->requested_qty,
                    'committed_qty' => $item->committed_qty,
                    'consumed_qty' => $item->consumed_qty,
                    'released_qty' => $item->released_qty,
                    'shortfall' => $item->shortfall,
                    'product' => [
                        'id' => $item->product->id,
                        'sku' => $item->product->sku,
                        'part_number' => $item->product->part_number,
                        'finish' => $item->product->finish,
                        'description' => $item->product->description,
                        'location' => $item->product->location,
                        'quantity_on_hand' => $item->product->quantity_on_hand,
                        'quantity_available' => $item->product->quantity_available,
                    ],
                    'bin_locations' => $locations,
                ];
            });

            return response()->json([
                'reservation' => [
                    'id' => $reservation->id,
                    'job_number' => $reservation->job_number,
                    'release_number' => $reservation->release_number,
                    'job_name' => $reservation->job_name,
                    'requested_by' => $reservation->requested_by,
                    'requested_by_id' => $reservation->requested_by_id,
                    'needed_by' => $reservation->needed_by?->format('Y-m-d'),
                    'status' => $reservation->status,
                    'status_label' => $reservation->status_label,
                    'notes' => $reservation->notes,
                    'notify_special_received' => (bool) $reservation->notify_special_received,
                    'notify_user_ids' => $reservation->notifyUsers()->pluck('users.id')->all(),
                    'special_received_notified_at' => $reservation->special_received_notified_at?->format('Y-m-d H:i:s'),
                    'fulfilled_by_id' => $reservation->fulfilled_by_id,
                    'fulfilled_by_name' => $reservation->fulfilledBy?->name,
                    'fulfilled_at' => $reservation->fulfilled_at?->format('Y-m-d H:i:s'),
                    'created_at' => $reservation->created_at->format('Y-m-d H:i:s'),
                    'updated_at' => $reservation->updated_at->format('Y-m-d H:i:s'),
                ],
                'items' => $items,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch reservation', [
                'reservation_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to fetch reservation',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update reservation status with validation
     */
    public function updateStatus(Request $request, $id)
    {
        try {
            $validator = Validator::make($request->all(), [
                'status' => 'required|in:draft,active,in_progress,fulfilled,on_hold,cancelled',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'details' => $validator->errors(),
                ], 422);
            }

            DB::beginTransaction();

            try {
                $reservation = JobReservation::with('items.product')->findOrFail($id);
                $previousStatus = $reservation->status;
                $targetStatus = $request->status;

                // Prevent changes to terminal states
                if (in_array($previousStatus, ['fulfilled', 'cancelled'])) {
                    return response()->json([
                        'error' => 'Cannot modify reservation',
                        'message' => "Reservation is {$previousStatus} and cannot be changed",
                    ], 422);
                }

                $warnings = [];
                $insufficientItems = [];

                // Validate transition to in_progress
                if ($targetStatus === 'in_progress') {
                    foreach ($reservation->items as $item) {
                        if ($item->product->quantity_on_hand < $item->committed_qty) {
                            $insufficientItems[] = [
                                'product_id' => $item->product_id,
                                'sku' => $item->product->sku,
                                'part_number' => $item->product->part_number,
                                'finish' => $item->product->finish,
                                'committed_qty' => $item->committed_qty,
                                'on_hand' => $item->product->quantity_on_hand,
                                'shortage' => $item->committed_qty - $item->product->quantity_on_hand,
                                'location' => $item->product->location,
                            ];
                        }
                    }

                    if (! empty($insufficientItems)) {
                        $warnings[] = 'Some items have insufficient stock to fulfill commitment';
                    }
                }

                // Update status
                $reservation->status = $targetStatus;
                $reservation->save();

                DB::commit();

                Log::info('Reservation status updated', [
                    'reservation_id' => $id,
                    'previous_status' => $previousStatus,
                    'new_status' => $targetStatus,
                ]);

                return response()->json([
                    'message' => 'Status updated successfully',
                    'reservation' => [
                        'id' => $reservation->id,
                        'job_number' => $reservation->job_number,
                        'release_number' => $reservation->release_number,
                        'previous_status' => $previousStatus,
                        'new_status' => $targetStatus,
                        'status_label' => $reservation->status_label,
                    ],
                    'warnings' => $warnings,
                    'insufficient_items' => $insufficientItems,
                ]);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (\Exception $e) {
            Log::error('Failed to update reservation status', [
                'reservation_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to update status',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Complete a job reservation with actual consumption quantities
     */
    public function complete(Request $request, $id)
    {
        try {
            $validator = Validator::make($request->all(), [
                'consumed_quantities' => 'required|array',
                'consumed_quantities.*' => 'required|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'details' => $validator->errors(),
                ], 422);
            }

            DB::beginTransaction();

            try {
                $reservation = JobReservation::with('items.product')->findOrFail($id);

                // Validate status
                if ($reservation->status !== 'in_progress') {
                    return response()->json([
                        'error' => 'Invalid status',
                        'message' => 'Reservation must be in_progress to complete',
                    ], 422);
                }

                $consumedQuantities = $request->consumed_quantities;
                $totalConsumed = 0;
                $totalReleased = 0;
                $itemsData = [];

                // Validate and process each item
                foreach ($reservation->items as $item) {
                    $productId = $item->product_id;

                    if (! isset($consumedQuantities[$productId])) {
                        return response()->json([
                            'error' => 'Missing consumption data',
                            'message' => "Consumed quantity required for product ID {$productId}",
                        ], 422);
                    }

                    $actualQty = $consumedQuantities[$productId];

                    // Validate consumed quantity
                    if ($actualQty < $item->consumed_qty) {
                        return response()->json([
                            'error' => 'Invalid consumption',
                            'message' => "Cannot reduce consumed quantity below already consumed ({$item->consumed_qty})",
                        ], 422);
                    }

                    // Allow over-consumption (update committed_qty to match)
                    if ($actualQty > $item->committed_qty) {
                        $overConsumption = $actualQty - $item->committed_qty;
                        $product = $item->product;

                        Log::info('Over-consumption allowed', [
                            'reservation_id' => $id,
                            'product_id' => $productId,
                            'sku' => $product->sku,
                            'original_committed' => $item->committed_qty,
                            'actual_consumed' => $actualQty,
                            'over_consumption' => $overConsumption,
                        ]);

                        $item->committed_qty = $actualQty;
                    }

                    // Calculate deltas
                    $consumedDelta = $actualQty - $item->consumed_qty;
                    $releasedQty = $item->committed_qty - $actualQty;

                    $totalConsumed += $consumedDelta;
                    $totalReleased += $releasedQty;

                    // Update reservation item
                    $item->consumed_qty = $actualQty;
                    $item->save();

                    // Deduct from inventory locations: primary first, then secondary sequentially
                    if ($consumedDelta > 0) {
                        $product = $item->product;
                        $stockBefore = $product->quantity_on_hand;

                        $remaining = $consumedDelta;

                        // Get locations ordered: primary first, then secondary by id
                        $locations = InventoryLocation::where('product_id', $productId)
                            ->drawOrder()
                            ->get();

                        foreach ($locations as $location) {
                            if ($remaining <= 0) {
                                break;
                            }

                            $deductFromThis = min($remaining, $location->quantity);
                            if ($deductFromThis > 0) {
                                $location->quantity -= $deductFromThis;
                                $location->save();
                                $remaining -= $deductFromThis;

                                Log::info('Inventory deducted from location', [
                                    'product_id' => $productId,
                                    'storage_location_id' => $location->storage_location_id,
                                    'is_primary' => $location->is_primary,
                                    'deducted' => $deductFromThis,
                                    'location_qty_after' => $location->quantity,
                                ]);
                            }
                        }

                        // If remaining > 0, we have over-consumption beyond all locations.
                        // Deduct the remainder from the primary location (allows negative).
                        if ($remaining > 0) {
                            $primaryLocation = $locations->where('is_primary', true)->first();
                            if ($primaryLocation) {
                                $primaryLocation->quantity -= $remaining;
                                $primaryLocation->save();

                                Log::warning('Over-consumption: primary location went negative', [
                                    'product_id' => $productId,
                                    'storage_location_id' => $primaryLocation->storage_location_id,
                                    'remaining_deducted' => $remaining,
                                    'location_qty_after' => $primaryLocation->quantity,
                                ]);
                            } elseif ($locations->isNotEmpty()) {
                                // No primary location, use first available
                                $fallback = $locations->first();
                                $fallback->quantity -= $remaining;
                                $fallback->save();

                                Log::warning('Over-consumption: fallback location went negative', [
                                    'product_id' => $productId,
                                    'storage_location_id' => $fallback->storage_location_id,
                                    'remaining_deducted' => $remaining,
                                    'location_qty_after' => $fallback->quantity,
                                ]);
                            }
                        }

                        // Recalculate product totals from locations (source of truth)
                        $product->recalculateQuantitiesFromLocations();

                        // Create inventory transaction for audit trail
                        InventoryTransaction::create([
                            'product_id' => $productId,
                            'type' => 'fulfillment',
                            'quantity' => -$consumedDelta,
                            'quantity_before' => $stockBefore,
                            'quantity_after' => $product->quantity_on_hand,
                            'reference_number' => $reservation->job_number.'-R'.$reservation->release_number,
                            'notes' => "Job completion: {$reservation->job_number} R{$reservation->release_number}",
                            'transaction_date' => now(),
                            'user_id' => $request->user()?->id,
                        ]);

                        Log::info('Stock updated for product', [
                            'product_id' => $productId,
                            'consumed_delta' => $consumedDelta,
                            'stock_before' => $stockBefore,
                            'stock_after' => $product->quantity_on_hand,
                        ]);
                    }

                    $itemsData[] = [
                        'product_id' => $productId,
                        'sku' => $item->product->sku,
                        'part_number' => $item->product->part_number,
                        'finish' => $item->product->finish,
                        'consumed' => $actualQty,
                        'consumed_delta' => $consumedDelta,
                        'released' => $releasedQty,
                    ];
                }

                // Update reservation status to fulfilled
                $reservation->status = 'fulfilled';
                $reservation->fulfilled_by_id = $request->user()?->id;
                $reservation->fulfilled_at = now();
                $reservation->save();

                DB::commit();

                // Recalculate average daily use for all consumed products
                $consumedProductIds = collect($itemsData)->pluck('product_id')->unique()->values()->all();
                if (! empty($consumedProductIds)) {
                    \App\Models\Product::recalculateDailyUse($consumedProductIds);
                }

                Log::info('Job reservation completed', [
                    'reservation_id' => $id,
                    'job_number' => $reservation->job_number,
                    'release_number' => $reservation->release_number,
                    'total_consumed' => $totalConsumed,
                    'total_released' => $totalReleased,
                ]);

                return response()->json([
                    'message' => 'Job completed successfully',
                    'reservation' => [
                        'id' => $reservation->id,
                        'job_number' => $reservation->job_number,
                        'release_number' => $reservation->release_number,
                        'status' => $reservation->status,
                        'total_consumed' => $totalConsumed,
                        'total_released' => $totalReleased,
                    ],
                    'items' => $itemsData,
                ]);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (\Exception $e) {
            Log::error('Failed to complete reservation', [
                'reservation_id' => $id,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'error' => 'Failed to complete reservation',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update reservation header (job_name, requested_by, needed_by, notes)
     */
    public function updateReservation(Request $request, $id)
    {
        try {
            $validator = Validator::make($request->all(), [
                'job_name' => 'sometimes|nullable|string|max:255',
                'requested_by' => 'sometimes|nullable|string|max:255',
                'requested_by_id' => 'sometimes|nullable|integer|exists:users,id',
                'needed_by' => 'sometimes|nullable|date',
                'notes' => 'sometimes|nullable|string',
                'notify_special_received' => 'sometimes|boolean',
                'notify_user_ids' => 'sometimes|nullable|array|max:50',
                'notify_user_ids.*' => 'integer|exists:users,id',
            ]);
            $validator->after(function ($v) use ($request) {
                if ($request->boolean('notify_special_received') && $request->has('notify_user_ids') && empty($request->input('notify_user_ids'))) {
                    $v->errors()->add('notify_user_ids', 'Pick at least one person to notify.');
                }
            });

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'details' => $validator->errors(),
                ], 422);
            }

            DB::beginTransaction();

            try {
                $reservation = JobReservation::findOrFail($id);

                // Prevent editing terminal states
                if (in_array($reservation->status, ['fulfilled', 'cancelled'])) {
                    return response()->json([
                        'error' => 'Cannot edit reservation',
                        'message' => "Reservation is {$reservation->status} and cannot be modified",
                    ], 422);
                }

                // Update allowed fields
                if ($request->has('job_name')) {
                    $reservation->job_name = $request->job_name;
                }
                if ($request->has('requested_by_id')) {
                    $resolved = \App\Models\User::resolvePersonField($request->input('requested_by_id'), $request->input('requested_by'));
                    $reservation->requested_by = $resolved['label'] ?? '';
                    $reservation->requested_by_id = $resolved['id'];
                } elseif ($request->has('requested_by')) {
                    $resolved = \App\Models\User::resolvePersonField(null, $request->input('requested_by'));
                    $reservation->requested_by = $resolved['label'] ?? '';
                    $reservation->requested_by_id = $resolved['id'];
                }
                if ($request->has('needed_by')) {
                    $reservation->needed_by = $request->needed_by;
                }
                if ($request->has('notes')) {
                    $reservation->notes = $request->notes;
                }

                $reservation->save();

                if ($request->has('notify_special_received') || $request->has('notify_user_ids')) {
                    $reservation->applyNotifySettings(
                        $request->has('notify_special_received') ? $request->boolean('notify_special_received') : null,
                        $request->has('notify_user_ids') ? ($request->input('notify_user_ids') ?? []) : null,
                    );
                    // Everything may already be in stock: don't make the user wait for the hourly check.
                    app(\App\Services\SpecialOrderReceivedNotifier::class)->check();
                }

                DB::commit();

                Log::info('Reservation updated', [
                    'reservation_id' => $id,
                    'job_number' => $reservation->job_number,
                    'updates' => $request->only(['job_name', 'requested_by', 'needed_by', 'notes']),
                ]);

                return response()->json([
                    'message' => 'Reservation updated successfully',
                    'reservation' => [
                        'id' => $reservation->id,
                        'job_number' => $reservation->job_number,
                        'release_number' => $reservation->release_number,
                        'job_name' => $reservation->job_name,
                        'requested_by' => $reservation->requested_by,
                        'requested_by_id' => $reservation->requested_by_id,
                        'needed_by' => $reservation->needed_by?->format('Y-m-d'),
                        'notes' => $reservation->notes,
                        'status' => $reservation->status,
                        'notify_special_received' => (bool) $reservation->notify_special_received,
                        'special_received_notified_at' => $reservation->special_received_notified_at?->format('Y-m-d H:i:s'),
                    ],
                ]);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (\Exception $e) {
            Log::error('Failed to update reservation', [
                'reservation_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to update reservation',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Add a new line item to an existing reservation
     */
    public function addItem(Request $request, $id)
    {
        try {
            $validator = Validator::make($request->all(), [
                'product_id' => 'required|exists:products,id',
                'requested_qty' => 'required|numeric|min:0.1',
                'committed_qty' => 'required|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'details' => $validator->errors(),
                ], 422);
            }

            DB::beginTransaction();

            try {
                $reservation = JobReservation::findOrFail($id);

                // Prevent editing terminal states
                if (in_array($reservation->status, ['fulfilled', 'cancelled'])) {
                    return response()->json([
                        'error' => 'Cannot modify reservation',
                        'message' => "Reservation is {$reservation->status} and cannot be modified",
                    ], 422);
                }

                $product = Product::findOrFail($request->product_id);

                // Check if product already exists in this reservation
                $existingItem = JobReservationItem::where('reservation_id', $id)
                    ->where('product_id', $request->product_id)
                    ->first();

                if ($existingItem) {
                    return response()->json([
                        'error' => 'Product already exists',
                        'message' => 'This product is already in the reservation. Use update to modify quantities.',
                    ], 422);
                }

                // Create new item
                $item = JobReservationItem::create([
                    'reservation_id' => $id,
                    'product_id' => $request->product_id,
                    'requested_qty' => $request->requested_qty,
                    'committed_qty' => $request->committed_qty,
                    'consumed_qty' => 0,
                ]);

                // A new special-order line means the earlier "all received" notice no longer holds.
                if ($product->is_special_order && $reservation->special_received_notified_at) {
                    $reservation->forceFill(['special_received_notified_at' => null])->save();
                }

                DB::commit();

                Log::info('Line item added to reservation', [
                    'reservation_id' => $id,
                    'product_id' => $request->product_id,
                    'requested_qty' => $request->requested_qty,
                    'committed_qty' => $request->committed_qty,
                ]);

                return response()->json([
                    'message' => 'Item added successfully',
                    'item' => [
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'requested_qty' => $item->requested_qty,
                        'committed_qty' => $item->committed_qty,
                        'consumed_qty' => $item->consumed_qty,
                        'product' => [
                            'id' => $product->id,
                            'sku' => $product->sku,
                            'part_number' => $product->part_number,
                            'finish' => $product->finish,
                            'description' => $product->description,
                            'quantity_on_hand' => $product->quantity_on_hand,
                            'quantity_available' => $product->quantity_available,
                        ],
                    ],
                ], 201);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (\Exception $e) {
            Log::error('Failed to add item to reservation', [
                'reservation_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to add item',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update a line item's quantities
     */
    public function updateItem(Request $request, $id, $itemId)
    {
        try {
            $validator = Validator::make($request->all(), [
                'requested_qty' => 'sometimes|numeric|min:0.1',
                'committed_qty' => 'sometimes|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'details' => $validator->errors(),
                ], 422);
            }

            DB::beginTransaction();

            try {
                $reservation = JobReservation::findOrFail($id);

                // Prevent editing terminal states
                if (in_array($reservation->status, ['fulfilled', 'cancelled'])) {
                    return response()->json([
                        'error' => 'Cannot modify reservation',
                        'message' => "Reservation is {$reservation->status} and cannot be modified",
                    ], 422);
                }

                $item = JobReservationItem::where('id', $itemId)
                    ->where('reservation_id', $id)
                    ->with('product')
                    ->firstOrFail();

                // Cannot reduce committed below consumed
                if ($request->has('committed_qty') && (float) $request->committed_qty < (float) $item->consumed_qty) {
                    return response()->json([
                        'error' => 'Invalid quantity',
                        'message' => "Cannot reduce committed quantity below already consumed ({$item->consumed_qty})",
                    ], 422);
                }

                // Update quantities
                if ($request->has('requested_qty')) {
                    $item->requested_qty = $request->requested_qty;
                }
                if ($request->has('committed_qty')) {
                    $item->committed_qty = $request->committed_qty;
                }

                $item->save();

                DB::commit();

                Log::info('Line item updated', [
                    'reservation_id' => $id,
                    'item_id' => $itemId,
                    'updates' => $request->only(['requested_qty', 'committed_qty']),
                ]);

                return response()->json([
                    'message' => 'Item updated successfully',
                    'item' => [
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'requested_qty' => $item->requested_qty,
                        'committed_qty' => $item->committed_qty,
                        'consumed_qty' => $item->consumed_qty,
                    ],
                ]);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (\Exception $e) {
            Log::error('Failed to update item', [
                'reservation_id' => $id,
                'item_id' => $itemId,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to update item',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove a line item from a reservation
     */
    public function removeItem($id, $itemId)
    {
        try {
            DB::beginTransaction();

            try {
                $reservation = JobReservation::findOrFail($id);

                // Prevent editing terminal states
                if (in_array($reservation->status, ['fulfilled', 'cancelled'])) {
                    return response()->json([
                        'error' => 'Cannot modify reservation',
                        'message' => "Reservation is {$reservation->status} and cannot be modified",
                    ], 422);
                }

                $item = JobReservationItem::where('id', $itemId)
                    ->where('reservation_id', $id)
                    ->firstOrFail();

                // Cannot remove if already consumed
                if ($item->consumed_qty > 0) {
                    return response()->json([
                        'error' => 'Cannot remove item',
                        'message' => 'Cannot remove item that has already been consumed',
                    ], 422);
                }

                $productId = $item->product_id;
                $item->delete();

                DB::commit();

                Log::info('Line item removed from reservation', [
                    'reservation_id' => $id,
                    'item_id' => $itemId,
                    'product_id' => $productId,
                ]);

                return response()->json([
                    'message' => 'Item removed successfully',
                ]);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (\Exception $e) {
            Log::error('Failed to remove item', [
                'reservation_id' => $id,
                'item_id' => $itemId,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to remove item',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Search for products by SKU (case-insensitive) - DEPRECATED, use searchProducts instead
     */
    public function searchProduct(Request $request)
    {
        try {
            $sku = $request->get('sku');

            if (! $sku) {
                return response()->json([
                    'error' => 'SKU parameter required',
                ], 400);
            }

            // Case-insensitive search - get all products and filter in PHP for compatibility
            $product = Product::all()->first(function ($p) use ($sku) {
                return strcasecmp($p->sku, $sku) === 0;
            });

            if (! $product) {
                return response()->json([
                    'error' => 'Product not found',
                    'message' => "No product found with SKU: {$sku}",
                ], 404);
            }

            return response()->json([
                'product' => [
                    'id' => $product->id,
                    'sku' => $product->sku,
                    'part_number' => $product->part_number,
                    'finish' => $product->finish,
                    'description' => $product->description,
                    'quantity_on_hand' => $product->quantity_on_hand,
                    'quantity_available' => $product->quantity_available,
                    'pack_size' => $product->hasPackSize() ? (int) $product->pack_size : 1,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Product search failed', [
                'sku' => $request->get('sku'),
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'error' => 'Search failed',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Search for products by SKU, part number, or description
     * Returns paginated results for autocomplete
     */
    public function searchProducts(Request $request)
    {
        try {
            $query = $request->get('q') ?: $request->get('search');
            $perPage = min($request->get('per_page', 10), 50); // Max 50 results

            if (! $query || strlen($query) < 2) {
                return response()->json([
                    'data' => [],
                    'total' => 0,
                ]);
            }

            // Every word must match SKU, part number, finish or description (case-insensitive),
            // so "1000 c2" finds part 1000 in C2 finish.
            $products = Search::apply(Product::query(), $query, ['sku', 'part_number', 'finish', 'description'])
                ->orderBy('sku')
                ->limit($perPage)
                ->get();

            $results = $products->map(function ($product) {
                return [
                    'id' => $product->id,
                    'sku' => $product->sku ?? '',
                    'part_number' => $product->part_number ?? '',
                    'finish' => $product->finish ?? '',
                    'description' => $product->description ?? '',
                    'quantity_on_hand' => $product->quantity_on_hand ?? 0,
                    'quantity_available' => $product->quantity_available ?? 0,
                    'location' => $product->location ?? '',
                    'unit_of_measure' => $product->unit_of_measure ?? '',
                    'pack_size' => $product->hasPackSize() ? (int) $product->pack_size : 1,
                ];
            });

            return response()->json([
                'data' => $results,
                'total' => $results->count(),
            ]);
        } catch (\Exception $e) {
            Log::error('Products search failed', [
                'query' => $request->get('q') ?: $request->get('search'),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'error' => 'Search failed',
                'message' => $e->getMessage(),
                'data' => [],
                'total' => 0,
            ], 200); // Return 200 with empty data instead of 500
        }
    }

    /**
     * Get status labels
     */
    public function statusLabels()
    {
        return response()->json([
            'labels' => JobReservation::statusLabels(),
        ]);
    }

    /**
     * Get active reservations for a product (old API compatibility)
     */
    public function active($product)
    {
        // Return empty array for old product reservation system
        return response()->json([]);
    }

    /**
     * Get all jobs (old API compatibility)
     */
    public function getAllJobs()
    {
        // Return all job numbers from new reservation system
        try {
            $jobs = JobReservation::select('job_number', 'job_name')
                ->distinct()
                ->orderBy('job_number')
                ->get()
                ->map(function ($reservation) {
                    return [
                        'job_number' => $reservation->job_number,
                        'job_name' => $reservation->job_name,
                    ];
                });

            return response()->json($jobs);
        } catch (\Exception $e) {
            return response()->json([]);
        }
    }

    /**
     * Get reservation statistics for a product (old API compatibility)
     */
    public function statistics($product)
    {
        try {
            // Get product quantity_on_hand for ATP calculation
            $productModel = Product::find($product);
            if (! $productModel) {
                return response()->json([
                    'active_reservations_count' => 0,
                    'quantity_committed' => 0,
                    'atp' => 0,
                    'overdue_reservations' => 0,
                    'upcoming_reservations' => 0,
                ]);
            }

            $activeReservations = JobReservationItem::where('product_id', $product)
                ->whereHas('reservation', function ($query) {
                    $query->whereIn('status', ['active', 'in_progress', 'on_hold']);
                })
                ->with('reservation')
                ->get();

            $quantityCommitted = JobReservationItem::binAwareCommitted((int) $product);

            $activeCount = $activeReservations->unique('reservation_id')->count();

            // Count overdue (needed_by < today) and upcoming (needed_by in next 7 days)
            $today = now()->startOfDay();
            $nextWeek = now()->addDays(7)->endOfDay();

            $overdueCount = $activeReservations->filter(function ($item) use ($today) {
                return $item->reservation->needed_by &&
                       $item->reservation->needed_by < $today;
            })->unique('reservation_id')->count();

            $upcomingCount = $activeReservations->filter(function ($item) use ($today, $nextWeek) {
                return $item->reservation->needed_by &&
                       $item->reservation->needed_by >= $today &&
                       $item->reservation->needed_by <= $nextWeek;
            })->unique('reservation_id')->count();

            return response()->json([
                'active_reservations_count' => $activeCount,
                'quantity_committed' => $quantityCommitted,
                'atp' => $productModel->quantity_on_hand - $quantityCommitted,
                'overdue_reservations' => $overdueCount,
                'upcoming_reservations' => $upcomingCount,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to get reservation statistics', [
                'product_id' => $product,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'active_reservations_count' => 0,
                'quantity_committed' => 0,
                'atp' => 0,
                'overdue_reservations' => 0,
                'upcoming_reservations' => 0,
            ]);
        }
    }

    /**
     * Create a manual job reservation without EZ estimate
     * Allows adding parts directly to a reservation
     */
    public function createManual(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'job_number' => 'required|string|max:100',
                'release_number' => 'nullable|integer|min:1',
                'job_name' => 'required|string|max:255',
                'requested_by' => 'required_without:requested_by_id|nullable|string|max:255',
                'requested_by_id' => 'nullable|integer|exists:users,id',
                'needed_by' => 'nullable|date',
                'notes' => 'nullable|string',
                'items' => 'required|array|min:1',
                'items.*.product_id' => 'required|integer|exists:products,id',
                'items.*.requested_qty' => 'required|numeric|min:0.1',
                'items.*.committed_qty' => 'nullable|numeric|min:0',
                'notify_special_received' => 'sometimes|boolean',
                'notify_user_ids' => 'required_if:notify_special_received,true,1|nullable|array|max:50',
                'notify_user_ids.*' => 'integer|exists:users,id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'details' => $validator->errors(),
                ], 422);
            }

            $requestedBy = \App\Models\User::resolvePersonField($request->requested_by_id, $request->requested_by);

            DB::beginTransaction();

            try {
                // office_staff can only request (draft); users with orders.create commit immediately (active)
                $initialStatus = $request->user()?->hasPermission('orders.create') ? 'active' : 'draft';

                // Create job reservation — release_number auto-assigned by model if not provided
                $reservation = JobReservation::create([
                    'job_number' => $request->job_number,
                    'release_number' => $request->release_number ?: null,
                    'job_name' => $request->job_name,
                    'requested_by' => $requestedBy['label'] ?? '',
                    'requested_by_id' => $requestedBy['id'],
                    'needed_by' => $request->needed_by,
                    'notes' => $request->notes,
                    'status' => $initialStatus,
                ]);

                if ($request->boolean('notify_special_received')) {
                    $reservation->applyNotifySettings(true, $request->input('notify_user_ids', []));
                }

                $itemsData = [];
                $totalRequested = 0;
                $totalCommitted = 0;
                $warnings = [];

                // Create reservation items
                foreach ($request->items as $itemData) {
                    $product = Product::find($itemData['product_id']);

                    $requestedQty = $itemData['requested_qty'];
                    $committedQty = $itemData['committed_qty'] ?? $requestedQty;

                    // Check if committed exceeds available (allow but warn)
                    if ($committedQty > $product->quantity_available) {
                        $warnings[] = [
                            'product_id' => $product->id,
                            'sku' => $product->sku,
                            'message' => "Committing {$committedQty} but only {$product->quantity_available} available",
                            'committed_qty' => $committedQty,
                            'available_qty' => $product->quantity_available,
                            'shortage' => $committedQty - $product->quantity_available,
                        ];
                    }

                    // Get availability before commitment
                    $availableBefore = $product->quantity_available;

                    // Create reservation item
                    $item = JobReservationItem::create([
                        'reservation_id' => $reservation->id,
                        'product_id' => $product->id,
                        'requested_qty' => $requestedQty,
                        'committed_qty' => $committedQty,
                        'consumed_qty' => 0,
                    ]);

                    // Refresh product to get updated availability
                    $product->refresh();
                    $availableAfter = $product->quantity_available;

                    $totalRequested += $requestedQty;
                    $totalCommitted += $committedQty;

                    $itemsData[] = [
                        'id' => $item->id,
                        'product_id' => $product->id,
                        'sku' => $product->sku,
                        'part_number' => $product->part_number,
                        'finish' => $product->finish,
                        'description' => $product->description,
                        'requested_qty' => $requestedQty,
                        'committed_qty' => $committedQty,
                        'consumed_qty' => 0,
                        'available_before' => $availableBefore,
                        'available_after' => $availableAfter,
                        'location' => $product->location,
                    ];
                }

                DB::commit();

                Log::info('Manual job reservation created', [
                    'reservation_id' => $reservation->id,
                    'job_number' => $reservation->job_number,
                    'release_number' => $reservation->release_number,
                    'items_count' => count($itemsData),
                    'total_requested' => $totalRequested,
                    'total_committed' => $totalCommitted,
                ]);

                return response()->json([
                    'message' => 'Manual reservation created successfully',
                    'reservation' => [
                        'id' => $reservation->id,
                        'job_number' => $reservation->job_number,
                        'release_number' => $reservation->release_number,
                        'job_name' => $reservation->job_name,
                        'requested_by' => $reservation->requested_by,
                        'requested_by_id' => $reservation->requested_by_id,
                        'needed_by' => $reservation->needed_by?->format('Y-m-d'),
                        'status' => $reservation->status,
                        'status_label' => $reservation->status_label,
                        'notes' => $reservation->notes,
                        'total_requested' => $totalRequested,
                        'total_committed' => $totalCommitted,
                        'created_at' => $reservation->created_at->toISOString(),
                    ],
                    'items' => $itemsData,
                    'warnings' => $warnings,
                ]);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (\Exception $e) {
            Log::error('Failed to create manual reservation', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'error' => 'Failed to create manual reservation',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Replace a reservation item with a different product
     * Useful for swapping to different finish or part number
     * Can only replace items that haven't been consumed yet
     */
    public function replaceItem($id, $itemId, Request $request)
    {
        try {
            $reservation = JobReservation::findOrFail($id);

            // Cannot edit fulfilled or cancelled reservations
            if (in_array($reservation->status, ['fulfilled', 'cancelled'])) {
                return response()->json([
                    'error' => 'Cannot replace items in a '.$reservation->status.' reservation',
                ], 400);
            }

            $item = JobReservationItem::where('reservation_id', $id)
                ->where('id', $itemId)
                ->firstOrFail();

            // Cannot replace items that have been partially or fully consumed
            if ($item->consumed_qty > 0) {
                return response()->json([
                    'error' => 'Cannot replace item that has already been consumed',
                    'consumed_qty' => $item->consumed_qty,
                ], 400);
            }

            $validator = Validator::make($request->all(), [
                'new_product_id' => 'required|exists:products,id',
                'reason' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $newProductId = $request->new_product_id;
            $reason = $request->reason;

            // Get both products
            $oldProduct = Product::findOrFail($item->product_id);
            $newProduct = Product::findOrFail($newProductId);

            // Check if trying to replace with same product
            if ($oldProduct->id === $newProduct->id) {
                return response()->json([
                    'error' => 'New product must be different from the current product',
                ], 400);
            }

            // Check if new product already exists in this reservation
            $existingItem = JobReservationItem::where('reservation_id', $id)
                ->where('product_id', $newProductId)
                ->where('id', '!=', $itemId)
                ->first();

            if ($existingItem) {
                return response()->json([
                    'error' => 'Product '.$newProduct->sku.' already exists in this reservation',
                    'message' => 'Consider updating the existing item quantities instead',
                ], 400);
            }

            DB::beginTransaction();

            try {
                // Store old product info for response
                $oldProductInfo = [
                    'product_id' => $oldProduct->id,
                    'sku' => $oldProduct->sku,
                    'part_number' => $oldProduct->part_number,
                    'finish' => $oldProduct->finish,
                    'description' => $oldProduct->description,
                ];

                // Update the item with new product
                $item->product_id = $newProductId;
                $item->save();

                // Log the replacement in notes if provided
                if ($reason) {
                    $logMessage = sprintf(
                        "\n[%s] Item replaced: %s → %s. Reason: %s",
                        now()->format('Y-m-d H:i:s'),
                        $oldProduct->sku,
                        $newProduct->sku,
                        $reason
                    );
                    $reservation->notes = ($reservation->notes ?? '').$logMessage;
                    $reservation->save();
                }

                DB::commit();

                // Reload item with new product relationship
                $item->load('product');

                return response()->json([
                    'message' => 'Item replaced successfully',
                    'old_product' => $oldProductInfo,
                    'new_product' => [
                        'product_id' => $newProduct->id,
                        'sku' => $newProduct->sku,
                        'part_number' => $newProduct->part_number,
                        'finish' => $newProduct->finish,
                        'description' => $newProduct->description,
                        'quantity_on_hand' => $newProduct->quantity_on_hand,
                        'quantity_available' => $newProduct->quantity_available,
                        'location' => $newProduct->location,
                    ],
                    'item' => [
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'requested_qty' => $item->requested_qty,
                        'committed_qty' => $item->committed_qty,
                        'consumed_qty' => $item->consumed_qty,
                        'released_qty' => $item->released_qty,
                    ],
                ]);
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'error' => 'Reservation or item not found',
            ], 404);
        } catch (\Exception $e) {
            Log::error('Failed to replace reservation item', [
                'reservation_id' => $id,
                'item_id' => $itemId,
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'error' => 'Failed to replace reservation item',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a new reservation for a product (old API compatibility)
     */
    public function store(Request $request, $product)
    {
        return response()->json([
            'error' => 'This feature has been replaced by the new Fulfillment Material Check process',
            'message' => 'Please use Fulfillment > Material Check to create job reservations',
        ], 410);
    }

    /**
     * Update a reservation (old API compatibility)
     */
    public function update(Request $request, $product, $reservation)
    {
        return response()->json([
            'error' => 'This feature has been replaced by the new Fulfillment process',
            'message' => 'Please use Fulfillment > Job Reservations to manage reservations',
        ], 410);
    }

    /**
     * Fulfill a reservation (old API compatibility)
     */
    public function fulfill(Request $request, $product, $reservation)
    {
        return response()->json([
            'error' => 'This feature has been replaced by the new Fulfillment process',
            'message' => 'Please use Fulfillment > Job Reservations to complete jobs',
        ], 410);
    }

    /**
     * Release a reservation (old API compatibility)
     */
    public function release(Request $request, $product, $reservation)
    {
        return response()->json([
            'error' => 'This feature has been replaced by the new Fulfillment process',
            'message' => 'Please use Fulfillment > Job Reservations to manage reservations',
        ], 410);
    }

    /**
     * Delete a reservation (old API compatibility)
     */
    public function destroy($product, $reservation)
    {
        return response()->json([
            'error' => 'This feature has been replaced by the new Fulfillment process',
            'message' => 'Please use Fulfillment > Job Reservations to manage reservations',
        ], 410);
    }
}
