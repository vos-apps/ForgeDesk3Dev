<?php

namespace App\Http\Controllers\Api;

use App\Support\Search;
use App\Http\Controllers\Controller;
use App\Models\StorageLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class StorageLocationController extends Controller
{
    /**
     * Display a listing of storage locations
     */
    public function index(Request $request)
    {
        $query = StorageLocation::query();

        // Filter by active status
        if ($request->has('active_only') && $request->active_only) {
            $query->active();
        }

        // Filter by type
        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        // Filter by parent (including root locations)
        if ($request->has('parent_id')) {
            if ($request->parent_id === 'null' || $request->parent_id === '') {
                $query->roots();
            } else {
                $query->where('parent_id', $request->parent_id);
            }
        }

        // Filter by depth
        if ($request->has('depth')) {
            $query->atDepth($request->depth);
        }

        // Search by name or code
        if ($request->has('search')) {
            $search = $request->search;
            Search::apply($query, $search, ['name', 'code', 'description']);
        }

        // Load relationships
        if ($request->has('with_children') && $request->with_children) {
            $query->with('children');
        }

        if ($request->has('with_parent') && $request->with_parent) {
            $query->with('parent');
        }

        // Order
        $query->ordered();

        // Pagination
        $perPage = $request->get('per_page', 50);
        if ($perPage === 'all') {
            $locations = $query->get();

            return response()->json($locations);
        }

        return response()->json($query->paginate($perPage));
    }

    /**
     * Get hierarchical tree structure
     */
    public function tree(Request $request)
    {
        $query = StorageLocation::roots();

        if ($request->has('active_only') && $request->active_only) {
            $query->active();
        }

        $locations = $query->with('descendants')->ordered()->get();

        return response()->json($this->buildTree($locations));
    }

    /**
     * Build nested tree structure
     */
    private function buildTree($locations)
    {
        return $locations->map(function ($location) {
            return [
                'id' => $location->id,
                'name' => $location->name,
                'code' => $location->code,
                'type' => $location->type,
                'depth' => $location->depth,
                'parent_id' => $location->parent_id,
                'is_active' => $location->is_active,
                'has_children' => $location->has_children,
                'full_path' => $location->full_path,
                'description' => $location->description,
                'capacity' => $location->capacity,
                'capacity_unit' => $location->capacity_unit,
                'children' => $location->children->count() > 0 ? $this->buildTree($location->children) : [],
            ];
        });
    }

    /**
     * Get locations with inventory usage statistics
     */
    public function withStats(Request $request)
    {
        $query = StorageLocation::query()->with('inventoryLocations.product');

        if ($request->has('active_only') && $request->active_only) {
            $query->active();
        }

        $locations = $query->ordered()->get();

        // Add statistics to each location
        $locationsWithStats = $locations->map(function ($location) {
            // Get all descendant location IDs (including self)
            $descendantIds = $location->getDescendantIds(true);

            // Get inventory from this location and all descendants
            $inventoryLocs = \App\Models\InventoryLocation::with('product')
                ->whereIn('storage_location_id', $descendantIds)
                ->get();

            // Calculate statistics with pack-aware pricing
            $totalQuantityEaches = 0;
            $totalCommittedEaches = 0;
            $totalValue = 0;

            foreach ($inventoryLocs as $il) {
                $product = $il->product;
                if (! $product) {
                    continue;
                }

                $qtyEaches = $il->quantity ?? 0;
                $committedEaches = $il->quantity_committed ?? 0;

                $totalQuantityEaches += $qtyEaches;
                $totalCommittedEaches += $committedEaches;

                // Calculate value: convert eaches to packs for pack products
                if ($product->pack_size && $product->pack_size > 1) {
                    $qtyPacks = $qtyEaches / $product->pack_size;
                    $totalValue += $qtyPacks * ($product->unit_cost ?? 0);
                } else {
                    $totalValue += $qtyEaches * ($product->unit_cost ?? 0);
                }
            }

            return [
                'id' => $location->id,
                'name' => $location->name,
                'code' => $location->code,
                'type' => $location->type,
                'description' => $location->description,
                'aisle' => $location->aisle,
                'bay' => $location->bay,
                'level' => $location->level,
                'position' => $location->position,
                'full_address' => $location->full_address,
                'capacity' => $location->capacity,
                'capacity_unit' => $location->capacity_unit,
                'is_active' => $location->is_active,
                'sort_order' => $location->sort_order,
                'notes' => $location->notes,
                'created_at' => $location->created_at,
                'updated_at' => $location->updated_at,
                'stats' => [
                    'products_count' => $inventoryLocs->count(),
                    'total_quantity_eaches' => $totalQuantityEaches,
                    'total_committed_eaches' => $totalCommittedEaches,
                    'total_available_eaches' => $totalQuantityEaches - $totalCommittedEaches,
                    'total_value' => round($totalValue, 2),
                ],
            ];
        });

        return response()->json($locationsWithStats);
    }

    /**
     * Create several sequentially named child locations under one parent
     * (e.g. parent "X.1", prefix "X.1.", start 1, count 5 => X.1.1 ... X.1.5)
     */
    public function storeBulk(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'parent_id' => 'required|exists:storage_locations,id',
            'count' => 'required|integer|min:1|max:100',
            'start' => 'nullable|integer|min:0',
            'prefix' => 'nullable|string|max:200',
            'code_prefix' => 'nullable|string|max:40',
            'type' => 'required|in:aisle,rack,shelf,bin,box,warehouse,zone,other',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $parent = StorageLocation::findOrFail($request->parent_id);
        $prefix = $request->input('prefix', $parent->name.'.');
        $start = (int) $request->input('start', 1);
        $count = (int) $request->count;

        $names = [];
        for ($i = 0; $i < $count; $i++) {
            $names[] = $prefix.($start + $i);
        }

        if (max(array_map('strlen', $names)) > 255) {
            return response()->json(['errors' => ['prefix' => ['Generated names are too long.']]], 422);
        }

        // Names are globally unique; refuse the whole batch rather than create a partial set
        $taken = StorageLocation::whereIn('name', $names)->pluck('name')->all();
        if ($taken) {
            return response()->json([
                'message' => 'These names already exist: '.implode(', ', array_slice($taken, 0, 5)).(count($taken) > 5 ? '…' : ''),
                'errors' => ['prefix' => ['Some generated names already exist.']],
            ], 422);
        }

        // Optional explicit code prefix: "FAB-E" + 1..N -> FAB-E-1, FAB-E-2, …
        $codePrefix = $this->normalizeCode($request->input('code_prefix'));
        $codes = [];
        if ($codePrefix !== null) {
            foreach (array_keys($names) as $i) {
                $codes[$i] = $codePrefix.'-'.($start + $i);
            }
            $clash = StorageLocation::withTrashed()->whereIn('code', $codes)->pluck('code')->all();
            if ($clash) {
                return response()->json([
                    'message' => 'These codes already exist: '.implode(', ', array_slice($clash, 0, 5)).(count($clash) > 5 ? '…' : ''),
                    'errors' => ['code_prefix' => ['Some generated codes already exist.']],
                ], 422);
            }
        }

        $created = \Illuminate\Support\Facades\DB::transaction(function () use ($names, $codes, $request, $parent, $start) {
            return collect($names)->map(function ($name, $i) use ($codes, $request, $parent, $start) {
                return StorageLocation::create([
                    'name' => $name,
                    'code' => $codes[$i] ?? $this->generateLocationCode($name),
                    'type' => $request->type,
                    'parent_id' => $parent->id,
                    'description' => $request->description,
                    'is_active' => $request->boolean('is_active', true),
                    'sort_order' => $start + $i,
                ]);
            });
        });

        return response()->json($created, 201);
    }

    /**
     * Store a newly created storage location
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:storage_locations,name',
            'code' => 'nullable|string|max:50|unique:storage_locations,code',
            'type' => 'required|in:aisle,rack,shelf,bin,box,warehouse,zone,other',
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:storage_locations,id',
            'aisle' => 'nullable|string|max:50',
            'bay' => 'nullable|string|max:50',
            'level' => 'nullable|string|max:50',
            'position' => 'nullable|string|max:50',
            'capacity' => 'nullable|numeric|min:0',
            'capacity_unit' => 'nullable|string|max:50',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Normalize a typed code; auto-generate from the name if left blank
        $data = $validator->validated();
        $code = $this->normalizeCode($data['code'] ?? null);
        if ($code !== null && StorageLocation::withTrashed()->where('code', $code)->exists()) {
            return response()->json(['errors' => ['code' => ['That code is already in use.']]], 422);
        }
        $data['code'] = $code ?? $this->generateLocationCode($data['name']);

        $location = StorageLocation::create($data);

        return response()->json($location, 201);
    }

    /**
     * Display the specified storage location
     */
    public function show(Request $request, StorageLocation $storageLocation)
    {
        // Get all descendant location IDs (including self)
        $descendantIds = $storageLocation->getDescendantIds(true);

        // Get inventory from this location and all descendants
        $inventoryLocs = \App\Models\InventoryLocation::with('product')
            ->whereIn('storage_location_id', $descendantIds)
            ->get();

        // Calculate statistics with pack-aware pricing
        $totalQuantityEaches = 0;
        $totalCommittedEaches = 0;
        $totalValue = 0;

        foreach ($inventoryLocs as $il) {
            $product = $il->product;
            if (! $product) {
                continue;
            }

            $qtyEaches = $il->quantity ?? 0;
            $committedEaches = $il->quantity_committed ?? 0;

            $totalQuantityEaches += $qtyEaches;
            $totalCommittedEaches += $committedEaches;

            // Calculate value: convert eaches to packs for pack products
            if ($product->pack_size && $product->pack_size > 1) {
                $qtyPacks = $qtyEaches / $product->pack_size;
                $totalValue += $qtyPacks * ($product->unit_cost ?? 0);
            } else {
                $totalValue += $qtyEaches * ($product->unit_cost ?? 0);
            }
        }

        $stats = [
            'products_count' => $inventoryLocs->count(),
            'total_quantity_eaches' => $totalQuantityEaches,
            'total_committed_eaches' => $totalCommittedEaches,
            'total_available_eaches' => $totalQuantityEaches - $totalCommittedEaches,
            'total_value' => round($totalValue, 2),
        ];

        // Direct inventory by default; the whole subtree when include_children is set
        if ($request->boolean('include_children')) {
            $items = \App\Models\InventoryLocation::with(['product', 'storageLocation'])
                ->whereIn('storage_location_id', $descendantIds)
                ->get()
                ->sortBy(fn ($il) => $il->storageLocation->full_path ?? '')
                ->values();
        } else {
            $storageLocation->load('inventoryLocations.product');
            $items = $storageLocation->inventoryLocations;
        }

        return response()->json([
            'location' => $storageLocation,
            'stats' => $stats,
            'inventory_locations' => $items,
            'aggregated_stats_include_children' => true,
        ]);
    }

    /**
     * Update the specified storage location
     */
    public function update(Request $request, StorageLocation $storageLocation)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255|unique:storage_locations,name,'.$storageLocation->id,
            'code' => 'nullable|string|max:50|unique:storage_locations,code,'.$storageLocation->id,
            'type' => 'sometimes|required|in:aisle,rack,shelf,bin,box,warehouse,zone,other',
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:storage_locations,id',
            'aisle' => 'nullable|string|max:50',
            'bay' => 'nullable|string|max:50',
            'level' => 'nullable|string|max:50',
            'position' => 'nullable|string|max:50',
            'capacity' => 'nullable|numeric|min:0',
            'capacity_unit' => 'nullable|string|max:50',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer',
            'notes' => 'nullable|string',
        ]);

        // Prevent circular references
        if ($request->has('parent_id') && $request->parent_id) {
            if ($request->parent_id == $storageLocation->id) {
                return response()->json(['errors' => ['parent_id' => ['A location cannot be its own parent.']]], 422);
            }

            // Check if the new parent is a descendant of this location
            $parent = StorageLocation::find($request->parent_id);
            if ($parent && $parent->path && str_contains($parent->path, (string) $storageLocation->id)) {
                return response()->json(['errors' => ['parent_id' => ['Cannot move a location under one of its own descendants.']]], 422);
            }
        }

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();
        if (array_key_exists('code', $data)) {
            // Blank keeps the current code; a typed one is normalized and must be unique
            $code = $this->normalizeCode($data['code']);
            if ($code === null) {
                unset($data['code']);
            } elseif (StorageLocation::withTrashed()->where('code', $code)->where('id', '!=', $storageLocation->id)->exists()) {
                return response()->json(['errors' => ['code' => ['That code is already in use.']]], 422);
            } else {
                $data['code'] = $code;
            }
        }

        $storageLocation->update($data);

        return response()->json($storageLocation);
    }

    /**
     * Remove the specified storage location
     */
    public function destroy(StorageLocation $storageLocation)
    {
        // Check if location is being used
        if ($storageLocation->inventoryLocations()->count() > 0) {
            return response()->json([
                'message' => 'Cannot delete location that is currently in use. Please remove all inventory from this location first.',
                'inventory_count' => $storageLocation->inventoryLocations()->count(),
            ], 422);
        }

        $storageLocation->delete();

        return response()->json(['message' => 'Storage location deleted successfully']);
    }

    /**
     * Get available location names for autocomplete
     */
    public function locationNames(Request $request)
    {
        $query = StorageLocation::active();

        if ($request->has('search')) {
            $search = $request->search;
            Search::apply($query, $search, ['name', 'code']);
        }

        $locations = $query->ordered()->limit(50)->pluck('name');

        return response()->json($locations);
    }

    /**
     * Generate a single PDF containing a label for every shelf-type location.
     */
    public function bulkShelfLabelsPdf()
    {
        $locations = StorageLocation::where('type', 'shelf')
            ->orderBy('name')
            ->get();

        $labels = $locations->map(function ($loc) {
            $items = \App\Models\InventoryLocation::where('storage_location_id', $loc->id)
                ->whereNull('deleted_at')
                ->with('product')
                ->orderBy('is_primary', 'desc')
                ->get()
                ->filter(fn ($il) => $il->quantity > 0)
                ->map(function ($il) {
                    $photoData = null;
                    if ($il->product->photo_path) {
                        $path = storage_path('app/public/'.$il->product->photo_path);
                        if (file_exists($path)) {
                            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                            $mime = match ($ext) {
                                'png' => 'image/png',
                                'gif' => 'image/gif',
                                'webp' => 'image/webp',
                                default => 'image/jpeg',
                            };
                            $photoData = 'data:'.$mime.';base64,'.base64_encode(file_get_contents($path));
                        }
                    }

                    return ['sku' => $il->product->sku, 'photo_data' => $photoData];
                })
                ->values()
                ->take(6)
                ->toArray();

            return [
                'shelf_id' => $loc->code ?: $loc->name,
                'items' => $items,
            ];
        })->values()->toArray();

        if (empty($labels)) {
            return response()->json(['error' => 'No shelf-type locations found'], 404);
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdfs.shelf-labels-bulk', [
            'labels' => $labels,
        ]);

        $pdf->setPaper('letter', 'landscape');

        return $pdf->stream('shelf-labels-all.pdf');
    }

    /**
     * Generate and stream a shelf label PDF for a storage location.
     */
    public function shelfLabelPdf(StorageLocation $storageLocation)
    {
        $items = \App\Models\InventoryLocation::where('storage_location_id', $storageLocation->id)
            ->whereNull('deleted_at')
            ->with('product')
            ->orderBy('is_primary', 'desc')
            ->get()
            ->filter(fn ($il) => $il->quantity > 0)
            ->map(function ($il) {
                $photoData = null;
                if ($il->product->photo_path) {
                    $path = storage_path('app/public/'.$il->product->photo_path);
                    if (file_exists($path)) {
                        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                        $mime = match ($ext) {
                            'png' => 'image/png',
                            'gif' => 'image/gif',
                            'webp' => 'image/webp',
                            default => 'image/jpeg',
                        };
                        $photoData = 'data:'.$mime.';base64,'.base64_encode(file_get_contents($path));
                    }
                }

                return ['sku' => $il->product->sku, 'photo_data' => $photoData];
            })
            ->values()
            ->take(6)
            ->toArray();

        $shelfId = $storageLocation->code ?: $storageLocation->name;

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdfs.shelf-label', [
            'items' => $items,
            'shelf_id' => $shelfId,
        ]);

        $pdf->setPaper('letter', 'landscape');

        return $pdf->stream('shelf-label-'.preg_replace('/[^A-Za-z0-9\-_.]/', '_', $shelfId).'.pdf');
    }

    /** Typed codes are stored uppercase with single hyphens, trimmed ("fab e 2 4" -> "FAB-E-2-4"). */
    private function normalizeCode(?string $code): ?string
    {
        $code = trim(preg_replace('/[^A-Z0-9]+/', '-', strtoupper((string) $code)), '-');

        return $code === '' ? null : $code;
    }

    /**
     * Generate a location code from name: uppercase, with runs of separators kept as single
     * hyphens ("Fab E.2.4" -> "FAB-E-2-4") so segments stay readable and unambiguous.
     */
    private function generateLocationCode($name)
    {
        $code = trim(preg_replace('/[^A-Z0-9]+/', '-', strtoupper($name)), '-');
        $code = substr($code, 0, 30);

        // Ensure uniqueness
        $originalCode = $code;
        $counter = 1;
        while (StorageLocation::where('code', $code)->exists()) {
            $code = $originalCode.$counter;
            $counter++;
        }

        return $code;
    }

    /**
     * Box label at the configured label size (name, parts + qty, QR to this location's page) as a PDF — preview/download.
     */
    public function boxLabelPdf(StorageLocation $storageLocation)
    {
        return $this->renderBoxLabel($storageLocation)->stream('box-label-'.$storageLocation->id.'.pdf');
    }

    /**
     * Render the box label and send it to the chosen label printer (the office one by default).
     */
    public function boxLabelPrint(Request $request, StorageLocation $storageLocation, \App\Services\LabelPrinterClient $printer)
    {
        $data = $request->validate([
            'printer' => ['nullable', \Illuminate\Validation\Rule::in(\App\Models\CompanySetting::LABEL_PRINTERS)],
        ]);
        $target = $data['printer'] ?? 'office';

        try {
            $result = $printer->printPdf(
                $this->renderBoxLabel($storageLocation, $target)->output(),
                'Box '.($storageLocation->code ?: $storageLocation->name),
                1,
                $target
            );
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Could not print: '.$e->getMessage()], 502);
        }

        return response()->json(['printed' => 1, 'job_id' => $result['job_id'], 'fake' => $result['fake']]);
    }

    private function renderBoxLabel(StorageLocation $location, string $printer = 'office')
    {
        $rows = \App\Models\InventoryLocation::where('storage_location_id', $location->id)
            ->whereNull('deleted_at')
            ->with('product')
            ->get()
            ->filter(fn ($il) => $il->quantity > 0 && $il->product)
            ->sortBy(fn ($il) => $il->product->sku, SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $size = \App\Models\CompanySetting::current()->labelSize($printer);

        // Where each part's primary stock lives (this box is overflow), so it can be returned.
        $shown = $rows->take($size === '4x6' ? 6 : 4);
        $homes = \App\Models\InventoryLocation::whereIn('product_id', $shown->pluck('product_id'))
            ->where('is_primary', true)
            ->where('storage_location_id', '!=', $location->id)
            ->whereNull('deleted_at')
            ->with('storageLocation')
            ->get()
            ->keyBy('product_id');

        // A "home:" line makes a row taller, and a 4x6 only clears the QR with 4 of those.
        if ($homes->isNotEmpty()) {
            $shown = $shown->take(4);
        }

        $items = $shown->map(fn ($il) => [
            'home' => ($h = $homes->get($il->product_id)?->storageLocation) ? ($h->code ?: $h->name) : null,
            'sku' => $il->product->sku,
            'qty' => rtrim(rtrim(number_format((float) $il->quantity, 2, '.', ''), '0'), '.'),
        ])->all();

        $qr = (new \Endroid\QrCode\Builder\Builder(writer: new \Endroid\QrCode\Writer\PngWriter))->build(
            data: url('/storage-locations?location='.$location->id),
            errorCorrectionLevel: \Endroid\QrCode\ErrorCorrectionLevel::Medium,
            size: 300,
            margin: 0,
        )->getDataUri();

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdfs.box-label-'.$size, [
            'name' => $location->name,
            'code' => $location->code,
            'path' => $location->full_path,
            'items' => $items,
            'more' => max(0, $rows->count() - count($items)),
            'qr' => $qr,
        ])->setPaper([0, 0, ...config("services.label_printer.sizes.$size.points")]);
    }
}
