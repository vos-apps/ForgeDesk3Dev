<?php

use App\Models\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A box kept at a storage location becomes a second place its products are stocked: each product in the box gets
 * its own inventory location row there, tagged with the box (see App\Services\BoxStock).
 *
 * Backfill, for every box with a storage location: when the product already has loose stock at that location
 * (a box migrated from the old "box" location type, or stock someone entered there by hand), that stock is taken
 * to be the box's and moves onto the box's row, up to the box's quantity. Whatever the box holds beyond it is new
 * stock, recorded as an adjustment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_locations', function (Blueprint $table) {
            $table->foreignId('box_label_id')->nullable()->after('storage_location_id')->constrained('box_labels')->nullOnDelete();
        });
        $this->restoreSqliteTriggers();

        $now = now();
        $touched = [];
        $boxes = DB::table('box_labels')->whereNull('deleted_at')->whereNotNull('storage_location_id')->orderBy('id')->get();

        foreach ($boxes as $box) {
            $lines = DB::table('box_label_items')->where('box_label_id', $box->id)->whereNotNull('product_id')
                ->selectRaw('product_id, SUM(quantity) AS qty')->groupBy('product_id')->get();

            foreach ($lines as $line) {
                $qty = round((float) $line->qty, 1);
                if ($qty <= 0 || ! DB::table('products')->where('id', $line->product_id)->exists()) {
                    continue;
                }
                // Read before any bin changes: the database trigger keeps quantity_on_hand in step with the bins.
                $before = (float) DB::table('products')->where('id', $line->product_id)->value('quantity_on_hand');
                $boxRow = DB::table('inventory_locations')->insertGetId([
                    'product_id' => $line->product_id, 'storage_location_id' => $box->storage_location_id, 'box_label_id' => $box->id,
                    'quantity' => 0, 'quantity_committed' => 0, 'is_primary' => false, 'created_at' => $now, 'updated_at' => $now,
                ]);

                $claimed = 0.0;
                $loose = DB::table('inventory_locations')->where('product_id', $line->product_id)
                    ->where('storage_location_id', $box->storage_location_id)->whereNull('box_label_id')->whereNull('deleted_at')
                    ->where('quantity', '>', 0)->orderBy('id')->get();
                foreach ($loose as $row) {
                    $take = min($qty - $claimed, (float) $row->quantity);
                    if ($take <= 0) {
                        break;
                    }
                    $left = round((float) $row->quantity - $take, 1);
                    // An emptied loose row that isn't the primary bin is only the old stand-in for the box: drop it.
                    DB::table('inventory_locations')->where('id', $row->id)->update(
                        ['quantity' => $left, 'updated_at' => $now] + ($left == 0 && ! $row->is_primary ? ['deleted_at' => $now] : [])
                    );
                    $claimed += $take;
                }
                DB::table('inventory_locations')->where('id', $boxRow)->update(['quantity' => $qty]);

                $added = round($qty - $claimed, 1);
                $after = $before + $added;
                $tx = ['product_id' => $line->product_id, 'reference_number' => "Box {$box->box_number}", 'reference_type' => 'box_label',
                    'reference_id' => $box->id, 'transaction_date' => $now, 'created_at' => $now, 'updated_at' => $now];
                if ($claimed > 0) {
                    DB::table('inventory_transactions')->insert($tx + ['type' => 'transfer', 'quantity' => $claimed,
                        'quantity_before' => $before, 'quantity_after' => $before,
                        'notes' => "Stock already at this location moved into box {$box->box_number}"]);
                }
                if ($added > 0) {
                    DB::table('inventory_transactions')->insert($tx + ['type' => 'adjustment', 'quantity' => $added,
                        'quantity_before' => $before, 'quantity_after' => $after,
                        'notes' => "Box {$box->box_number} stocked at its storage location: +{$added}"]);
                }
                DB::table('products')->where('id', $line->product_id)->update(['quantity_on_hand' => $after]);
                $touched[$line->product_id] = true;
            }
        }

        // Totals and stock status from the bins, the canonical way.
        foreach (array_keys($touched) as $id) {
            Product::withTrashed()->find($id)?->recalculateQuantitiesFromLocations();
        }
    }

    /** Box rows stay where they are as loose stock at the box's location, so no quantity changes. */
    public function down(): void
    {
        $now = now();
        $touched = DB::table('inventory_locations')->whereNotNull('box_label_id')->distinct()->pluck('product_id');
        DB::table('inventory_locations')->whereNotNull('box_label_id')->update(['box_label_id' => null, 'updated_at' => $now]);
        Schema::table('inventory_locations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('box_label_id');
        });
        $this->restoreSqliteTriggers();
        foreach ($touched as $id) {
            Product::withTrashed()->find($id)?->recalculateQuantitiesFromLocations();
        }
    }

    /** SQLite (the test suite) rebuilds a table to change its columns, dropping its triggers: put back the quantity sync. */
    private function restoreSqliteTriggers(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            (require database_path('migrations/2026_10_26_000005_add_inventory_quantity_sync_trigger.php'))->up();
        }
    }
};
