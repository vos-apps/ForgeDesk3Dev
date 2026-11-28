<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * quantity_on_hand is a cached total of the bins, kept in step by a database trigger on
     * inventory_locations. Code must change stock by changing bins (see InventoryDeductor); if a save
     * tries to set the total to something the bins don't add up to, the bins win and it is logged.
     */
    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            if (! $product->exists || ! $product->isDirty('quantity_on_hand') || ! $product->inventoryLocations()->exists()) {
                return;
            }
            $binTotal = (float) $product->inventoryLocations()->sum('quantity');
            if (abs((float) $product->quantity_on_hand - $binTotal) > 0.0001) {
                \Illuminate\Support\Facades\Log::warning('Ignored a direct quantity_on_hand write; bins are the source of truth', [
                    'product_id' => $product->id, 'attempted' => $product->quantity_on_hand, 'bin_total' => $binTotal,
                ]);
                $product->quantity_on_hand = $binTotal;
            }
        });
    }

    protected $fillable = [
        'sku', 'part_number', 'finish', 'description', 'long_description',
        'photo_path',
        'category_id',
        'unit_cost', 'net_cost', 'pricing_category',
        'finish_multiplier', 'category_multiplier', 'price_per_length', 'price_per_package',
        'quantity_on_hand', 'quantity_committed',
        'minimum_quantity', 'reorder_point', 'safety_stock', 'nonsof', 'cp_part', 'is_shared', 'is_special_order', 'average_daily_use',
        'on_order_qty', 'maximum_quantity', 'unit_of_measure',
        'pack_size', 'purchase_uom', 'stock_uom', 'min_order_qty', 'order_multiple',
        'supplier_id', 'supplier_sku', 'supplier_contact', 'lead_time_days', 'cost_code',
        'manufacturer', 'manufacturer_part_number',
        'is_active', 'is_discontinued', 'status',
        'configurator_length', 'configurator_weight_per_inch', 'is_length_based', 'minimum_drop_length',
        'drop_rack_enabled', 'drop_min_split', 'drop_max_length',
        'dimension_height', 'dimension_depth', 'dimension_width',
        'tool_type', 'tool_life_max', 'tool_life_unit', 'tool_life_warning_threshold',
        'compatible_machine_types', 'tool_specifications',
    ];

    protected $casts = [
        'quantity_on_hand' => 'decimal:1',
        'quantity_committed' => 'decimal:1',
        'unit_cost' => 'decimal:2',
        'net_cost' => 'decimal:2',
        'finish_multiplier' => 'decimal:4',
        'category_multiplier' => 'decimal:4',
        'price_per_length' => 'decimal:2',
        'price_per_package' => 'decimal:2',
        'average_daily_use' => 'decimal:2',
        'dimension_height' => 'decimal:2',
        'dimension_depth' => 'decimal:2',
        'dimension_width' => 'decimal:4',
        'is_active' => 'boolean',
        'is_discontinued' => 'boolean',
        'nonsof' => 'boolean',
        'cp_part' => 'boolean',
        'is_shared' => 'boolean',
        'is_special_order' => 'boolean',
        'configurator_length' => 'decimal:4',
        'configurator_weight_per_inch' => 'decimal:4',
        'is_length_based' => 'boolean',
        'minimum_drop_length' => 'decimal:4',
        'drop_rack_enabled' => 'boolean',
        'drop_min_split' => 'decimal:4',
        'drop_max_length' => 'decimal:4',
        'tool_life_max' => 'decimal:2',
        'compatible_machine_types' => 'array',
        'tool_specifications' => 'array',
    ];

    protected $appends = [
        'quantity_available',
        'suggested_order_qty',
        'days_until_stockout',
        'quantity_on_hand_packs',
        'quantity_available_packs',
        'counting_unit',
        'pack_cost',
        'photo_url',
    ];

    // Finish codes configuration
    public static $finishCodes = [
        'C2' => 'Clear Anodized',
        'DB' => 'Dark Bronze Anodized',
        'BL' => 'Black Anodized',
        '0R' => 'Mill/Unfinished',
    ];

    // UOM configuration
    public static $unitOfMeasures = [
        'EA' => 'Each',
        'CASE' => 'Case',
        'GAL' => 'Gallon',
        'FT' => 'Foot',
        'ROLL' => 'Roll',
        'PKG' => 'Package',
    ];

    // Tool type configuration
    public static $toolTypes = [
        'consumable_tool' => 'Machine Tooling',
        'asset_tool' => 'Maintenance Asset',
    ];

    // Tool life unit configuration
    public static $toolLifeUnits = [
        'seconds' => 'Seconds',
        'minutes' => 'Minutes',
        'hours' => 'Hours',
        'cycles' => 'Cycles',
        'parts' => 'Parts',
        'meters' => 'Meters',
    ];

    public function inventoryTransactions()
    {
        return $this->hasMany(InventoryTransaction::class);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function committedInventory()
    {
        return $this->hasMany(CommittedInventory::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Many-to-many relationship with categories
     * Products can belong to multiple categories/systems
     */
    public function categories()
    {
        return $this->belongsToMany(Category::class, 'category_product')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    /**
     * Maintenance consumables (fittings, clamp pads, dust collector bags,
     * etc) are ordinary inventory rows, but they belong only on the
     * Maintenance tab and the Replenishment flow — every other inventory
     * view (main dashboard tabs, cycle counting, etc) should exclude them.
     * Callers that intentionally need them (MaintenanceController::consumables(),
     * the plain Product API behind Replenishment) must not apply this scope.
     */
    public function scopeExcludeMaintenanceConsumables($query)
    {
        $categoryId = Category::where('code', 'maintenance_consumables')->value('id');

        if (! $categoryId) {
            return $query;
        }

        return $query->whereDoesntHave('categories', function ($q) use ($categoryId) {
            $q->where('categories.id', $categoryId);
        });
    }

    /**
     * Get the primary category for this product
     */
    public function primaryCategory()
    {
        if ($this->relationLoaded('categories')) {
            return $this->categories->firstWhere('pivot.is_primary', true);
        }

        return $this->categories()->wherePivot('is_primary', true)->first();
    }

    /**
     * Get all category names as a comma-separated string
     */
    public function getCategoryNamesAttribute()
    {
        return $this->categories->pluck('name')->join(', ');
    }

    public function inventoryLocations()
    {
        return $this->hasMany(InventoryLocation::class);
    }

    public function transactions()
    {
        return $this->hasMany(InventoryTransaction::class);
    }

    /**
     * Calculate total quantity on hand from all inventory locations
     * This is the source of truth for inventory quantities
     */
    public function calculateQuantityOnHandFromLocations()
    {
        return $this->inventoryLocations()->sum('quantity');
    }

    /**
     * Calculate total committed quantity from all inventory locations
     */
    public function calculateQuantityCommittedFromLocations()
    {
        return $this->inventoryLocations()->sum('quantity_committed');
    }

    /**
     * Recalculate and update quantity_on_hand and quantity_committed from inventory locations
     * Call this after updating inventory_locations to sync the product totals
     * This is the source of truth for product quantities
     */
    public function recalculateQuantitiesFromLocations()
    {
        // Use single query for efficiency
        $totals = $this->inventoryLocations()
            ->selectRaw('
                COALESCE(SUM(quantity), 0) as total_quantity,
                COALESCE(SUM(quantity_committed), 0) as total_committed
            ')
            ->first();

        $this->quantity_on_hand = $totals->total_quantity ?? 0;
        $this->quantity_committed = $totals->total_committed ?? 0;
        $this->save();

        $this->updateStatus();

        return $this;
    }

    /**
     * Recompute on_order_qty from the outstanding quantity on live purchase orders.
     *
     * "Live" = any PO that is neither cancelled nor fully received
     * (draft, submitted, approved, partially_received). Outstanding per line is
     * quantity_ordered - quantity_received. This is the source of truth for
     * on_order_qty; PurchaseOrderController keeps a running +/- tally that drifts
     * whenever a PO is edited outside the normal add/receive/cancel flow, and this
     * method heals that drift. Call it before updateStatus() so the status can
     * reflect inbound stock.
     */
    public function recalculateOnOrderFromPurchaseOrders()
    {
        $onOrder = $this->purchaseOrderItems()
            ->whereColumn('quantity_received', '<', 'quantity_ordered')
            ->whereHas('purchaseOrder', function ($q) {
                $q->whereIn('status', ['draft', 'submitted', 'approved', 'partially_received']);
            })
            ->sum(DB::raw('quantity_ordered - quantity_received'));

        $this->on_order_qty = (int) $onOrder;
        $this->save();

        $this->updateStatus();

        return $this;
    }

    /**
     * Recalculate quantity_committed as the sum of active job-reservation commitments
     * (bin-aware) and sales-order commitments (CommittedInventory). This is the
     * canonical way to update quantity_committed — JobReservationItem and
     * OrderController both call this instead of writing quantity_committed directly,
     * so neither system silently overwrites the other's commitment when it recalculates.
     */
    public function recalculateCommittedQuantity()
    {
        $this->quantity_committed = JobReservationItem::binAwareCommitted($this->id)
            + CommittedInventory::where('product_id', $this->id)->sum('quantity_committed');
        $this->save();
        $this->updateStatus();

        return $this;
    }

    /**
     * Get reservation items for this product (through job_reservation_items table)
     */
    public function reservationItems()
    {
        return $this->hasMany(JobReservationItem::class);
    }

    /**
     * Get active reservation items (where reservation status is active, in_progress, or on_hold)
     */
    public function activeReservationItems()
    {
        return $this->reservationItems()
            ->whereHas('reservation', function ($query) {
                $query->whereIn('status', ['active', 'in_progress', 'on_hold']);
            });
    }

    /**
     * Calculate committed quantity from active reservations (real-time)
     */
    public function getCommittedFromReservationsAttribute()
    {
        return JobReservationItem::binAwareCommitted($this->id);
    }

    public function requiredParts()
    {
        return $this->hasMany(RequiredPart::class, 'parent_product_id');
    }

    public function usedInProducts()
    {
        return $this->hasMany(RequiredPart::class, 'required_product_id');
    }

    public function purchaseOrderItems()
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function cycleCountItems()
    {
        return $this->hasMany(CycleCountItem::class);
    }

    public function machineTooling()
    {
        return $this->hasMany(MachineTooling::class);
    }

    public function activeTooling()
    {
        return $this->machineTooling()->whereIn('status', ['active', 'warning', 'needs_replacement']);
    }

    /**
     * `quantity_available` isn't a real column — it's computed here from a
     * per-product reservation query (JobReservationItem::binAwareCommitted()),
     * which makes it expensive across a list of products. Callers that
     * already know the answer more cheaply (e.g. DashboardController's
     * single aggregate query across the whole page) assign it directly via
     * `$product->quantity_available = ...`; without this check, Eloquent
     * would still call this accessor on every read/serialization and
     * silently discard that value, re-running the expensive query anyway.
     */
    public function getQuantityAvailableAttribute()
    {
        if (array_key_exists('quantity_available', $this->attributes)) {
            return (int) $this->attributes['quantity_available'];
        }

        return (int) floor($this->quantity_on_hand - $this->committed_from_reservations);
    }

    /**
     * Jobs are holding stock for this part but none is on the shelf. That is a
     * real shortage whatever the part's flags say (special order, boneyard, no
     * reorder point), so it is always treated as critical and always needs ordering.
     */
    public function hasCommitmentsWithNothingOnHand(): bool
    {
        return (float) $this->quantity_on_hand <= 0 && $this->committed_from_reservations > 0;
    }

    public function updateStatus()
    {
        $available = $this->quantity_available;
        $reorderPoint = $this->reorder_point ?? 0;
        $safetyStock = $this->safety_stock ?? 0;
        $onOrder = $this->on_order_qty ?? 0;

        if ($available <= 0) {
            // Zero or overcommitted — critical if a reorder point is set, or if jobs are
            // committed against nothing on hand; otherwise a plain out_of_stock
            $status = ($reorderPoint > 0 || $this->hasCommitmentsWithNothingOnHand()) ? 'critical' : 'out_of_stock';
        } elseif ($available > $reorderPoint) {
            $status = 'in_stock';
        } elseif ($available > $safetyStock) {
            $status = 'low';
        } else {
            $status = 'very_low';
        }

        // A shortage that inbound purchase orders already cover is reported as
        // on_order rather than as a stock-out, so buyers can tell "replenishment
        // already placed" from "act now". Matches the needsReorder() threshold:
        // available + on_order must clear the reorder point.
        if ($status !== 'in_stock' && $onOrder > 0 && ($available + $onOrder) > $reorderPoint) {
            $status = 'on_order';
        }

        $this->status = $status;

        $this->save();
    }

    /**
     * Generate SKU from part number and finish
     */
    public static function generateSku($partNumber, $finish = null)
    {
        if ($finish) {
            return strtoupper($partNumber.'-'.$finish);
        }

        return strtoupper($partNumber);
    }

    /**
     * Auto-generate and set SKU if part_number is set
     */
    public function setSkuFromPartNumber()
    {
        if ($this->part_number) {
            $this->sku = self::generateSku($this->part_number, $this->finish);
        }
    }

    /**
     * Calculate suggested order quantity based on reorder point logic
     */
    public function getSuggestedOrderQtyAttribute()
    {
        $onOrder = $this->on_order_qty ?? 0;

        // Committed against nothing on hand: at minimum, order what the jobs need
        // (net of what is already inbound), even when no reorder point is set.
        $commitmentShortfall = $this->hasCommitmentsWithNothingOnHand()
            ? max(0, $this->committed_from_reservations - $onOrder)
            : 0;

        if (! $this->reorder_point) {
            return $commitmentShortfall > 0 ? $this->roundToOrderRules($commitmentShortfall) : 0;
        }

        // Trigger condition matches needsReorder(): available + on_order vs reorder_point
        if (($this->quantity_available + $onOrder) <= $this->reorder_point) {
            $targetQty = $this->maximum_quantity ?: ($this->reorder_point * 2);

            // Order enough to bring available + on_order up to target (not on_hand up to target)
            $suggestedQty = max($targetQty - $this->quantity_available - $onOrder, $commitmentShortfall);

            return $this->roundToOrderRules($suggestedQty);
        }

        return 0;
    }

    /**
     * Apply order multiple, minimum order qty and whole-pack rounding to a raw quantity.
     */
    private function roundToOrderRules($suggestedQty)
    {
        // Round up to order multiple if specified
        if ($this->order_multiple && $this->order_multiple > 1) {
            $suggestedQty = ceil($suggestedQty / $this->order_multiple) * $this->order_multiple;
        }

        // Enforce minimum order quantity
        if ($this->min_order_qty && $suggestedQty < $this->min_order_qty) {
            $suggestedQty = $this->min_order_qty;
        }

        // For pack products, always round up to a whole number of packs (ceiling)
        if ($this->pack_size && $this->pack_size > 1) {
            $suggestedQty = (int) ceil($suggestedQty / $this->pack_size) * $this->pack_size;
        }

        return max(0, $suggestedQty);
    }

    /**
     * Calculate days until stockout based on average daily use
     */
    public function getDaysUntilStockoutAttribute()
    {
        if ($this->average_daily_use && $this->average_daily_use > 0) {
            return round($this->quantity_available / $this->average_daily_use, 1);
        }

        return null;
    }

    /**
     * Calculate reorder point using safety stock and lead time
     * Reorder Point = (Average Daily Use × Lead Time) + Safety Stock
     */
    public function calculateReorderPoint()
    {
        if ($this->average_daily_use && $this->lead_time_days) {
            $calculatedReorderPoint = ($this->average_daily_use * $this->lead_time_days);

            if ($this->safety_stock) {
                $calculatedReorderPoint += $this->safety_stock;
            }

            return round($calculatedReorderPoint);
        }

        return $this->safety_stock ?: 0;
    }

    /**
     * Recalculate average_daily_use from outbound transaction history.
     *
     * Outbound types: InventoryTransaction::OUTBOUND_TYPES.
     * Quantities for these are stored as negative values in the DB.
     *
     * @param  int|array|null  $productIds  Specific product(s) to update, or null for all.
     * @param  string  $startDate  Earliest transaction_date to include.
     */
    public static function recalculateDailyUse($productIds = null, string $startDate = '2026-01-01'): void
    {
        $start = \Carbon\Carbon::parse($startDate)->startOfDay();
        $today = \Carbon\Carbon::today();
        $daysElapsed = max(1, $start->diffInDays($today));

        $outboundTypes = InventoryTransaction::OUTBOUND_TYPES;

        // Sum absolute outbound quantities per product since the start date
        $query = DB::table('inventory_transactions')
            ->whereIn('type', $outboundTypes)
            ->where('transaction_date', '>=', $start)
            ->select('product_id', DB::raw('SUM(ABS(quantity)) as total_consumed'))
            ->groupBy('product_id');

        if ($productIds !== null) {
            $ids = is_array($productIds) ? $productIds : [$productIds];
            $query->whereIn('product_id', $ids);
        }

        $rows = $query->pluck('total_consumed', 'product_id');

        // Determine the full set of products to update
        $allIds = $productIds !== null
            ? (is_array($productIds) ? $productIds : [$productIds])
            : self::pluck('id')->toArray();

        foreach ($allIds as $id) {
            $totalConsumed = $rows[$id] ?? 0;
            self::where('id', $id)->update([
                'average_daily_use' => round($totalConsumed / $daysElapsed, 2),
            ]);
        }
    }

    /**
     * Auto-update reorder point
     */
    public function updateReorderPoint()
    {
        $this->reorder_point = $this->calculateReorderPoint();
        $this->save();
    }

    /**
     * Convert quantity between UOMs (Purchase UOM to Stock UOM)
     */
    public function convertPurchaseToStock($purchaseQty)
    {
        if ($this->pack_size && $this->pack_size > 0) {
            return $purchaseQty * $this->pack_size;
        }

        return $purchaseQty;
    }

    /**
     * Convert quantity between UOMs (Stock UOM to Purchase UOM)
     */
    public function convertStockToPurchase($stockQty)
    {
        if ($this->pack_size && $this->pack_size > 0) {
            return $stockQty / $this->pack_size;
        }

        return $stockQty;
    }

    /**
     * Net price (products.net_cost, "Net Price") per single stock unit, or null when none is set.
     * For pack products the net price is per pack while quantities are in eaches, so it is divided
     * by pack_size; sticks, rolls and plain each items are priced as entered.
     */
    public function netUnitPrice(): ?float
    {
        if ($this->net_cost === null) {
            return null;
        }

        return (float) $this->net_cost / ($this->hasPackSize() ? (int) $this->pack_size : 1);
    }

    /**
     * Check if product is tracked in packs (has a pack_size > 1)
     */
    public function hasPackSize()
    {
        return $this->pack_size && $this->pack_size > 1;
    }

    /**
     * Get the effective pack size (1 if no pack defined)
     */
    public function getEffectivePackSize()
    {
        return $this->hasPackSize() ? $this->pack_size : 1;
    }

    /**
     * Calculate the number of full packs for a given quantity in eaches
     * This is used for on-hand inventory (floor - only count complete packs)
     */
    public function eachesToFullPacks($eachesQty)
    {
        if (! $this->hasPackSize()) {
            return $eachesQty;
        }

        return (int) floor($eachesQty / $this->pack_size);
    }

    /**
     * Calculate the number of packs needed to fulfill a quantity in eaches
     * This is used for committed quantities (ceil - need full packs to cover the requirement)
     */
    public function eachesToPacksNeeded($eachesQty)
    {
        if (! $this->hasPackSize()) {
            return $eachesQty;
        }

        return (int) ceil($eachesQty / $this->pack_size);
    }

    /**
     * Convert packs to eaches
     */
    public function packsToEaches($packsQty)
    {
        if (! $this->hasPackSize()) {
            return $packsQty;
        }

        return $packsQty * $this->pack_size;
    }

    /**
     * Get quantity on hand in packs (full packs only)
     */
    public function getQuantityOnHandPacksAttribute()
    {
        return $this->eachesToFullPacks($this->quantity_on_hand);
    }

    /**
     * Get committed quantity in packs (packs needed to fulfill commitments)
     * Note: This uses the quantity_committed field. For real-time calculations,
     * use getCommittedPacksFromReservations()
     */
    public function getQuantityCommittedPacksAttribute()
    {
        return $this->eachesToPacksNeeded($this->quantity_committed);
    }

    /**
     * Get committed packs from active reservations (real-time calculation)
     */
    public function getCommittedPacksFromReservationsAttribute()
    {
        $totalEaches = $this->activeReservationItems()->sum('committed_qty');

        return $this->eachesToPacksNeeded($totalEaches);
    }

    /**
     * Get available quantity in packs (on-hand packs minus committed packs)
     */
    public function getQuantityAvailablePacksAttribute()
    {
        if (array_key_exists('quantity_available_packs', $this->attributes)) {
            return (int) $this->attributes['quantity_available_packs'];
        }

        $onHandPacks = $this->quantity_on_hand_packs;
        $committedPacks = $this->committed_packs_from_reservations;

        return (int) floor($onHandPacks - $committedPacks);
    }

    /**
     * Get the counting unit label for this product
     * Returns 'packs' if has pack_size, otherwise the stock UOM or 'eaches'
     */
    public function getCountingUnitAttribute()
    {
        if ($this->hasPackSize()) {
            return $this->purchase_uom ?: 'packs';
        }

        return $this->stock_uom ?: 'EA';
    }

    /**
     * Get cost per pack
     * Note: unit_cost already represents pack cost for pack products
     */
    public function getPackCostAttribute()
    {
        return $this->unit_cost;
    }

    /**
     * Get the public URL for the product photo
     */
    public function getPhotoUrlAttribute(): ?string
    {
        if (! $this->photo_path) {
            return null;
        }

        return url('storage/'.$this->photo_path);
    }

    /**
     * Check if product needs reordering
     */
    public function needsReorder()
    {
        if (! $this->reorder_point) {
            return false;
        }

        $availableWithOnOrder = $this->quantity_available + $this->on_order_qty;

        return $availableWithOnOrder <= $this->reorder_point;
    }

    /**
     * Get finish name from code
     */
    public function getFinishNameAttribute()
    {
        if ($this->finish && isset(self::$finishCodes[$this->finish])) {
            return self::$finishCodes[$this->finish];
        }

        return $this->finish;
    }

    /**
     * Get UOM name
     */
    public function getUomNameAttribute()
    {
        if ($this->unit_of_measure && isset(self::$unitOfMeasures[$this->unit_of_measure])) {
            return self::$unitOfMeasures[$this->unit_of_measure];
        }

        return $this->unit_of_measure;
    }

    /**
     * Get purchase UOM name
     */
    public function getPurchaseUomNameAttribute()
    {
        if ($this->purchase_uom && isset(self::$unitOfMeasures[$this->purchase_uom])) {
            return self::$unitOfMeasures[$this->purchase_uom];
        }

        return $this->purchase_uom;
    }

    /**
     * Get stock UOM name
     */
    public function getStockUomNameAttribute()
    {
        if ($this->stock_uom && isset(self::$unitOfMeasures[$this->stock_uom])) {
            return self::$unitOfMeasures[$this->stock_uom];
        }

        return $this->stock_uom;
    }

    /**
     * Check if product is a tool (consumable or asset)
     */
    public function isTool()
    {
        return in_array($this->tool_type, ['consumable_tool', 'asset_tool']);
    }

    /**
     * Check if product is a consumable tool (tracks tool life)
     */
    public function isConsumableTool()
    {
        return $this->tool_type === 'consumable_tool';
    }

    /**
     * Check if product is an asset tool (no tool life tracking)
     */
    public function isAssetTool()
    {
        return $this->tool_type === 'asset_tool';
    }

    /**
     * Get tool type name
     */
    public function getToolTypeNameAttribute()
    {
        if ($this->tool_type && isset(self::$toolTypes[$this->tool_type])) {
            return self::$toolTypes[$this->tool_type];
        }

        return null;
    }

    /**
     * Get tool life unit name
     */
    public function getToolLifeUnitNameAttribute()
    {
        if ($this->tool_life_unit && isset(self::$toolLifeUnits[$this->tool_life_unit])) {
            return self::$toolLifeUnits[$this->tool_life_unit];
        }

        return $this->tool_life_unit;
    }

    /**
     * Check if tool is compatible with a machine type
     */
    public function isCompatibleWithMachine($machineTypeId)
    {
        if (! $this->isTool() || ! $this->compatible_machine_types) {
            return false;
        }

        return in_array($machineTypeId, $this->compatible_machine_types);
    }

    /**
     * Get formatted tool specifications for display
     */
    public function getFormattedSpecificationsAttribute()
    {
        if (! $this->tool_specifications) {
            return null;
        }

        $specs = [];
        foreach ($this->tool_specifications as $key => $value) {
            $specs[] = ucfirst(str_replace('_', ' ', $key)).': '.$value;
        }

        return implode(' | ', $specs);
    }
}
