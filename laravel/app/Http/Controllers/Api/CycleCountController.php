<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BoxLabel;
use App\Models\CycleCountItem;
use App\Models\CycleCountSession;
use App\Models\InventoryLocation;
use App\Models\Product;
use App\Services\BoxLabelService;
use App\Support\Search;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CycleCountController extends Controller
{
    /**
     * List all cycle count sessions
     */
    public function index(Request $request)
    {
        try {
            $query = CycleCountSession::with(['category', 'assignedUser', 'reviewer']);

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by location
            if ($request->has('location')) {
                $query->where('location', $request->location);
            }

            // Filter by date range (scheduled_date)
            if ($request->has('date_from')) {
                $query->where('scheduled_date', '>=', $request->date_from);
            }
            if ($request->has('date_to')) {
                $query->where('scheduled_date', '<=', $request->date_to);
            }

            // Filter by how recently the session was created
            if ($request->filled('days_ago')) {
                $query->where('created_at', '>=', now()->subDays((int) $request->days_ago));
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                Search::apply($query, $search, ['session_number', 'location', 'notes']);
            }

            $sessions = $query->orderBy('scheduled_date', 'desc')
                ->paginate($request->get('per_page', 20));

            return response()->json($sessions);
        } catch (\Exception $e) {
            \Log::error('Failed to list cycle count sessions', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'error' => 'Failed to load cycle count sessions',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get a single cycle count session with all details
     */
    public function show($id)
    {
        $cycleCountSession = CycleCountSession::find($id);

        if (! $cycleCountSession) {
            return response()->json([
                'message' => 'Cycle count session not found',
            ], 404);
        }

        $cycleCountSession->load([
            'category',
            'assignedUser',
            'reviewer',
            'items',
        ]);
        $this->withBins($cycleCountSession->items);

        return response()->json($cycleCountSession);
    }

    /**
     * Create a new cycle count session
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'location' => 'nullable|string',
            'storage_location_ids' => 'nullable|array',
            'storage_location_ids.*' => 'exists:storage_locations,id',
            'category_id' => 'nullable|exists:categories,id',
            'scheduled_date' => 'required|date',
            'assigned_to' => 'nullable|exists:users,id',
            'notes' => 'nullable|string',
            'product_ids' => 'nullable|array', // Specific products to count
            'product_ids.*' => 'exists:products,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        DB::beginTransaction();
        try {
            // Generate session number
            $sessionNumber = CycleCountSession::generateSessionNumber();

            // Expand storage location IDs to include all descendants
            $allStorageLocationIds = [];
            if ($request->has('storage_location_ids') && is_array($request->storage_location_ids)) {
                $selectedLocations = \App\Models\StorageLocation::whereIn('id', $request->storage_location_ids)->get();

                foreach ($selectedLocations as $location) {
                    // Get this location and all its descendants
                    $allStorageLocationIds = array_merge($allStorageLocationIds, $location->getDescendantIds(true));
                }

                // Remove duplicates
                $allStorageLocationIds = array_unique($allStorageLocationIds);
            }

            // Create session
            $session = CycleCountSession::create([
                'session_number' => $sessionNumber,
                'location' => $request->location,
                'storage_location_ids' => $request->has('storage_location_ids') ? $request->storage_location_ids : null,
                'category_id' => $request->category_id,
                'status' => 'planned',
                'scheduled_date' => $request->scheduled_date,
                'assigned_to' => $request->assigned_to ?? auth()->id(),
                'notes' => $request->notes,
            ]);

            // Determine which products to include
            if ($request->has('product_ids') && is_array($request->product_ids) && count($request->product_ids) > 0) {
                // Specific products
                $products = Product::whereIn('id', $request->product_ids)->get();
            } else {
                // All products matching criteria
                $query = Product::where('is_active', true);

                if ($request->category_id) {
                    $query->where('category_id', $request->category_id);
                }

                // Filter by storage locations if selected (includes descendants)
                if (count($allStorageLocationIds) > 0) {
                    $query->whereHas('inventoryLocations', function ($q) use ($allStorageLocationIds) {
                        $q->whereIn('storage_location_id', $allStorageLocationIds);
                    });
                }

                $products = $query->get();
            }

            // Validate we have products to count
            if ($products->count() === 0) {
                DB::rollBack();

                return response()->json([
                    'message' => 'No products found matching the specified criteria. Please adjust your filters or select specific products.',
                    'error' => 'No products to count',
                ], 422);
            }

            // One line per product and bin: its bins in the chosen storage locations (with their sublocations), or
            // all of them. A product with no bins at all gets a product-level line, so it still gets counted.
            foreach ($products as $product) {
                $bins = $product->inventoryLocations()
                    ->when(count($allStorageLocationIds) > 0, fn ($q) => $q->whereIn('storage_location_id', $allStorageLocationIds))
                    ->get();

                foreach ($bins as $bin) {
                    $this->addLine($session, $product, $bin);
                }
                if ($bins->isEmpty() && count($allStorageLocationIds) === 0) {
                    $this->addLine($session, $product, null);
                }
            }

            DB::commit();

            $session->load(['items.product', 'assignedUser']);

            return response()->json([
                'message' => 'Cycle count session created successfully',
                'session' => $session,
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();

            // Log the full error for debugging
            \Log::error('Cycle count creation failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ]);

            return response()->json([
                'message' => 'Error creating cycle count session',
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => basename($e->getFile()),
            ], 500);
        }
    }

    /**
     * Add a line to a session. Stock quantities are tenths-precision decimals (numeric(12,1), so "14.0" comes back as
     * a string), but lines hold whole units: see CycleCountItem::inCountingUnits.
     */
    private function addLine(CycleCountSession $session, Product $product, ?InventoryLocation $bin): CycleCountItem
    {
        $item = new CycleCountItem([
            'session_id' => $session->id, 'product_id' => $product->id, 'location_id' => $bin?->id, 'box_label_id' => $bin?->box_label_id,
            'variance' => 0, 'variance_status' => 'pending',
        ]);
        $item->setRelation('product', $product);
        $item->system_quantity = $item->inCountingUnits($bin ? $bin->quantity : $product->quantity_on_hand);
        $item->save();

        return $item;
    }

    private const ITEM_RELATIONS = ['product', 'location.storageLocation', 'counter', 'boxLabel:id,box_number,name,missing_at,deleted_at'];

    /** Lines as the count screens use them: where their stock is now, and bin_gone when it no longer exists. */
    private function withBins($items)
    {
        return $items->load(self::ITEM_RELATIONS)->each(function (CycleCountItem $item) {
            $item->setRelation('location', $item->liveBin());
            $item->setAttribute('bin_gone', $item->binGone());
        });
    }

    /** The session, if it can still be counted; otherwise a 422. */
    private function openSession($id): CycleCountSession
    {
        $session = CycleCountSession::findOrFail($id);
        abort_unless(in_array($session->status, ['planned', 'in_progress']), 422, 'Session must be planned or in progress to record counts');

        return $session;
    }

    /**
     * What a scanned box label (its QR link, or the box number typed in) is, and its lines in this session.
     */
    public function scanBox(Request $request, $id)
    {
        $session = $this->openSession($id);
        $code = trim($request->validate(['code' => 'required|string|max:500'])['code']);

        $box = match (true) {
            (bool) preg_match('#/box-labels/(\d{1,18})(?:[/?\#]|$)#', $code, $m) => BoxLabel::find((int) $m[1]),
            (bool) preg_match('/^(?:BOX-?)?(\d{1,9})$/i', $code, $m) => BoxLabel::where('box_number', sprintf('BOX-%05d', $m[1]))->first(),
            default => null,
        };
        if (! $box) {
            return response()->json(['message' => $m ? 'That box label has been deleted or never existed.' : 'That isn\'t a box label.'], 404);
        }

        return response()->json($this->boxPayload($session, $box));
    }

    private function boxPayload(CycleCountSession $session, BoxLabel $box): array
    {
        $box->load(['storageLocation', 'items']);

        return [
            'box' => $box->only(['id', 'box_number', 'name', 'missing_at', 'storage_location_id']) + [
                'location_name' => $box->storageLocation?->name,
                'has_parts' => $box->items->contains(fn ($i) => $i->product_id && $i->quantity > 0),
            ],
            'items' => $this->withBins($session->items()->where('box_label_id', $box->id)->get()),
        ];
    }

    /**
     * Settle a whole box at once: "sealed" confirms it unopened, with what its label says; "missing" says it isn't
     * where it should be (once approved, its stock is held and the box flagged).
     */
    public function recordBox(Request $request, $id, $boxId)
    {
        $session = $this->openSession($id);
        $box = BoxLabel::findOrFail($boxId);
        $data = $request->validate(['result' => 'required|in:sealed,missing', 'notes' => 'nullable|string']);

        DB::transaction(function () use ($session, $box, $data) {
            if ($data['result'] === 'sealed') {
                app(BoxLabelService::class)->found($box);
            }
            $lines = $session->items()->where('box_label_id', $box->id)->get()->reject->binGone();
            abort_if($lines->isEmpty(), 422, "{$box->box_number} has no stock to count in this session.");
            if ($session->status === 'planned') {
                $session->start();
            }
            foreach ($lines as $line) {
                $line->recordCount($data['result'] === 'missing' ? 0 : null, auth()->id(), $data['notes'] ?? null, $data['result']);
            }
        });

        return response()->json(['message' => $data['result'] === 'sealed' ? "{$box->box_number} confirmed sealed" : "{$box->box_number} reported missing"]
            + $this->boxPayload($session, $box->fresh()));
    }

    /**
     * A box turned up at a storage location: move it there if the system has it elsewhere (or nowhere), and make sure
     * this session counts it. Moving one needs the same permission as editing it.
     */
    public function placeBox(Request $request, $id, $boxId, BoxLabelService $boxes)
    {
        $session = $this->openSession($id);
        $box = BoxLabel::findOrFail($boxId);
        $to = (int) $request->validate(['storage_location_id' => 'required|integer|exists:storage_locations,id'])['storage_location_id'];
        $moving = (int) $box->storage_location_id !== $to;
        abort_if($moving && ! $request->user()->hasAnyPermission(['inventory.edit', 'box_labels.manage']), 403, 'You don\'t have permission to move boxes. Ask someone who can edit box labels.');

        DB::transaction(function () use ($session, $box, $to, $moving, $boxes, $request) {
            if ($moving) {
                $boxes->move($box, $to, $request->user());
            }
            $have = $session->items()->where('box_label_id', $box->id)->pluck('product_id')->all();
            foreach (InventoryLocation::where('box_label_id', $box->id)->whereNotIn('product_id', $have)->with('product')->get()->filter->product as $bin) {
                $this->addLine($session, $bin->product, $bin);
            }
        });

        return response()->json(['message' => $moving ? "{$box->box_number} moved" : "{$box->box_number} added to this count"] + $this->boxPayload($session, $box->fresh()));
    }

    /**
     * Start a cycle count session
     */
    public function start($id)
    {
        $cycleCountSession = CycleCountSession::findOrFail($id);

        if ($cycleCountSession->status !== 'planned') {
            return response()->json([
                'message' => 'Only planned sessions can be started',
            ], 422);
        }

        $cycleCountSession->start();

        return response()->json([
            'message' => 'Cycle count session started',
            'session' => $cycleCountSession,
        ]);
    }

    /**
     * Record count for an item
     */
    public function recordCount(Request $request, $id)
    {
        $cycleCountSession = CycleCountSession::findOrFail($id);

        if (! in_array($cycleCountSession->status, ['planned', 'in_progress'])) {
            return response()->json([
                'message' => 'Session must be planned or in progress to record counts',
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'item_id' => 'required|exists:cycle_count_items,id',
            'counted_quantity' => 'required|integer|min:0',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $item = CycleCountItem::findOrFail($request->item_id);

        // Verify item belongs to this session
        if ($item->session_id !== $cycleCountSession->id) {
            return response()->json([
                'message' => 'Item does not belong to this session',
            ], 422);
        }

        if ($item->binGone()) {
            return response()->json([
                'message' => $item->boxLabel
                    ? "{$item->boxLabel->box_number} no longer holds this part at a storage location, so there is nothing to count."
                    : 'This product is no longer stocked at this location, so there is nothing to count.',
            ], 422);
        }

        // Start session if not already started
        if ($cycleCountSession->status === 'planned') {
            $cycleCountSession->start();
        }

        DB::transaction(function () use ($item, $request) {
            if ($item->box_label_id) {
                app(BoxLabelService::class)->found($item->boxLabel);   // its contents are being counted
            }
            $item->recordCount((int) $request->counted_quantity, auth()->id(), $request->notes);
        });

        return response()->json([
            'message' => 'Count recorded successfully',
            'item' => $this->withBins(CycleCountItem::whereKey($item->id)->get())->first(),
        ]);
    }

    /**
     * Approve variances and create adjustments
     */
    public function approveVariances(Request $request, $id)
    {
        $cycleCountSession = CycleCountSession::findOrFail($id);

        if ($cycleCountSession->status !== 'in_progress') {
            return response()->json([
                'message' => 'Session must be in progress to approve variances',
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'item_ids' => 'required|array|min:1',
            'item_ids.*' => 'exists:cycle_count_items,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        DB::beginTransaction();
        try {
            $adjustedItems = [];

            foreach ($request->item_ids as $itemId) {
                $item = CycleCountItem::findOrFail($itemId);

                // Verify item belongs to this session
                if ($item->session_id !== $cycleCountSession->id) {
                    throw new \Exception('Invalid item ID');
                }

                // Approve variance
                $transaction = $item->approveVariance(auth()->id());
                $adjustedItems[] = $item;
            }

            DB::commit();

            return response()->json([
                'message' => 'Variances approved and adjustments created',
                'items' => $adjustedItems,
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'message' => 'Error approving variances',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Complete a cycle count session
     */
    public function complete($id)
    {
        $cycleCountSession = CycleCountSession::findOrFail($id);

        if ($cycleCountSession->status !== 'in_progress') {
            return response()->json([
                'message' => 'Only in-progress sessions can be completed',
            ], 422);
        }

        // Every line must be counted, except ones whose stock has since been removed (a deleted box, say)
        $uncounted = $cycleCountSession->items()
            ->whereNull('counted_quantity')
            ->with('location')
            ->get()
            ->reject->binGone()
            ->count();

        if ($uncounted > 0) {
            return response()->json([
                'message' => "Cannot complete session: {$uncounted} items have not been counted",
            ], 422);
        }

        // All non-zero variances must be explicitly approved before completing
        $unapproved = $cycleCountSession->items()
            ->where('variance', '!=', 0)
            ->where('variance_status', '!=', 'approved')
            ->count();

        if ($unapproved > 0) {
            return response()->json([
                'message' => "Cannot complete session: {$unapproved} variance(s) have not been approved. Review and approve all variances before completing.",
            ], 422);
        }

        $cycleCountSession->complete(auth()->id());

        return response()->json([
            'message' => 'Cycle count session completed successfully',
            'session' => $cycleCountSession->load(['items.product']),
        ]);
    }

    /**
     * Cancel a cycle count session
     */
    public function cancel($id)
    {
        $cycleCountSession = CycleCountSession::findOrFail($id);

        if ($cycleCountSession->status === 'completed') {
            return response()->json([
                'message' => 'Cannot cancel completed sessions',
            ], 422);
        }

        $cycleCountSession->update(['status' => 'cancelled']);

        return response()->json([
            'message' => 'Cycle count session cancelled',
            'session' => $cycleCountSession,
        ]);
    }

    /**
     * Get variance report for a session
     */
    public function varianceReport($id)
    {
        $cycleCountSession = CycleCountSession::findOrFail($id);

        $items = $cycleCountSession->items()
            ->with(['product', 'location.storageLocation', 'boxLabel:id,box_number,name,missing_at,deleted_at', 'counter'])
            ->where('variance', '!=', 0)
            ->orderBy('variance', 'desc')
            ->get();

        $summary = [
            'total_items_counted' => $cycleCountSession->counted_items,
            'items_with_variance' => $cycleCountSession->variance_items,
            'total_variance' => $cycleCountSession->total_variance,
            'accuracy_percentage' => $cycleCountSession->accuracy_percentage,
            'positive_variance' => $items->where('variance', '>', 0)->sum('variance'),
            'negative_variance' => $items->where('variance', '<', 0)->sum('variance'),
            'adjustments_created' => $cycleCountSession->items()->where('adjustment_created', true)->count(),
        ];

        return response()->json([
            'session' => $cycleCountSession,
            'variances' => $items,
            'summary' => $summary,
        ]);
    }

    /**
     * Get statistics
     */
    /**
     * Last-counted report: every active item with when it was last counted, by whom, and its ABC class.
     * Query: due = never|overdue (with days, default 90), abc = A|B|C, search, format = csv.
     */
    public function coverage(Request $request, \App\Services\CycleCountCoverage $coverage)
    {
        $data = $request->validate([
            'due' => 'nullable|in:never,overdue', 'days' => 'nullable|integer|min:1|max:3650',
            'abc' => 'nullable|in:A,B,C', 'search' => 'nullable|string|max:100', 'format' => 'nullable|in:json,csv',
        ]);
        $days = (int) ($data['days'] ?? 90);
        $all = $coverage->rows();
        $rows = $all
            ->when(($data['due'] ?? null) === 'never', fn ($c) => $c->whereNull('last_counted_at'))
            ->when(($data['due'] ?? null) === 'overdue', fn ($c) => $c->filter(fn ($r) => $r['days_since_count'] === null || $r['days_since_count'] > $days))
            ->when($data['abc'] ?? null, fn ($c, $abc) => $c->where('abc', $abc))
            ->when($data['search'] ?? null, fn ($c, $q) => $c->filter(fn ($r) => Search::matches($q, $r['sku'], $r['description'], $r['category'])))
            ->values();

        if (($data['format'] ?? null) === 'csv') {
            $out = fopen('php://temp', 'r+');
            fputcsv($out, ['SKU', 'Description', 'Category', 'ABC', 'Annual usage value', 'On hand', 'Last counted', 'Days since', 'Counted by', 'Times counted']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['sku'], $r['description'], $r['category'], $r['abc'], number_format($r['annual_usage_value'], 2, '.', ''), $r['quantity_on_hand'],
                    $r['last_counted_at'] ? substr($r['last_counted_at'], 0, 10) : 'Never', $r['days_since_count'] ?? '', $r['last_counted_by'] ?? '', $r['times_counted']]);
            }
            rewind($out);

            return response(stream_get_contents($out), 200, [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => 'attachment; filename="last-counted-'.now()->format('Y-m-d').'.csv"',
            ]);
        }

        return response()->json([
            'items' => $rows,
            'summary' => [
                'active_items' => $all->count(),
                'never_counted' => $all->whereNull('last_counted_at')->count(),
                'overdue' => $all->filter(fn ($r) => $r['days_since_count'] === null || $r['days_since_count'] > $days)->count(),
                'days' => $days,
                'by_class' => collect(['A', 'B', 'C'])->mapWithKeys(fn ($k) => [$k => $all->where('abc', $k)->count()]),
            ],
        ]);
    }

    public function statistics()
    {
        try {
            $stats = [
                'total_sessions' => CycleCountSession::count(),
                'planned' => CycleCountSession::where('status', 'planned')->count(),
                'in_progress' => CycleCountSession::where('status', 'in_progress')->count(),
                'completed' => CycleCountSession::where('status', 'completed')->count(),
                'cancelled' => CycleCountSession::where('status', 'cancelled')->count(),
                'active_sessions' => CycleCountSession::active()->count(),
                'items_counted_this_month' => CycleCountItem::whereHas('session', function ($q) {
                    $q->whereMonth('completed_at', date('m'))
                        ->whereYear('completed_at', date('Y'));
                })->whereNotNull('counted_quantity')->count(),
                'accuracy_this_month' => $this->calculateMonthlyAccuracy(),
            ];

            return response()->json($stats);
        } catch (\Exception $e) {
            \Log::error('Failed to load cycle count statistics', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'error' => 'Failed to load statistics',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get active cycle count sessions
     */
    public function active()
    {
        $sessions = CycleCountSession::with(['assignedUser', 'items'])
            ->active()
            ->orderBy('scheduled_date', 'asc')
            ->get();

        return response()->json($sessions);
    }

    /**
     * Calculate average accuracy for current month
     */
    private function calculateMonthlyAccuracy()
    {
        $completedSessions = CycleCountSession::where('status', 'completed')
            ->whereMonth('completed_at', date('m'))
            ->whereYear('completed_at', date('Y'))
            ->get();

        if ($completedSessions->count() === 0) {
            return 100;
        }

        $totalAccuracy = $completedSessions->sum('accuracy_percentage');

        return round($totalAccuracy / $completedSessions->count(), 1);
    }

    /**
     * Generate PDF report for a cycle count session
     */
    public function generatePdf($id)
    {
        $session = CycleCountSession::with([
            'category',
            'assignedUser',
            'reviewer',
            'items.product',
            'items.location.storageLocation',
            'items.boxLabel',
            'items.counter',
        ])->findOrFail($id);

        // Get committed quantities for comparison
        $committedByProduct = DB::table('job_reservation_items as ri')
            ->join('job_reservations as r', 'ri.reservation_id', '=', 'r.id')
            ->whereIn('r.status', ['active', 'in_progress', 'on_hold'])
            ->whereNull('r.deleted_at')
            ->select('ri.product_id', DB::raw('SUM(ri.committed_qty) as committed_qty'))
            ->groupBy('ri.product_id')
            ->pluck('committed_qty', 'product_id')
            ->toArray();

        $data = [
            'session' => $session,
            'committedByProduct' => $committedByProduct,
        ];

        $pdf = Pdf::loadView('pdfs.cycle-count-report', $data);

        // Set paper size and orientation
        $pdf->setPaper('a4', 'landscape');

        $filename = "cycle-count-{$session->session_number}.pdf";

        return $pdf->download($filename);
    }
}
