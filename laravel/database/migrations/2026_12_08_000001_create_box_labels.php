<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Box labels stand on their own: a list of parts (or free-text lines) and quantities, printed on a label whose QR
 * opens the box's contents page. A box can say where it is kept and which shipment it goes out on, but neither
 * is required, and nothing here touches inventory quantities.
 *
 * The old "box" storage location type is retired: each box location becomes an "other" location (its stock stays
 * put, and labels already printed still open it) and gets a box label with the same contents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('box_labels', function (Blueprint $table) {
            $table->id();
            $table->string('box_number', 20)->unique();
            $table->string('name')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('storage_location_id')->nullable()->constrained('storage_locations')->nullOnDelete();
            $table->foreignId('shipment_id')->nullable()->constrained('shipments')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 20)->default('web');
            $table->string('submission_uuid', 64)->nullable()->unique();
            $table->timestamp('last_printed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('box_label_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('box_label_id')->constrained('box_labels')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('description')->nullable();
            $table->decimal('quantity', 12, 2)->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $boxes = DB::table('storage_locations')->where('type', 'box')->orderBy('id')->get();
        $n = 0;
        foreach ($boxes as $box) {
            $now = now();
            $labelId = DB::table('box_labels')->insertGetId([
                'box_number' => sprintf('BOX-%05d', ++$n),
                'name' => $box->name,
                'storage_location_id' => $box->id,
                'source' => 'migrated',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $rows = DB::table('inventory_locations')
                ->join('products', 'products.id', '=', 'inventory_locations.product_id')
                ->where('inventory_locations.storage_location_id', $box->id)
                ->whereNull('inventory_locations.deleted_at')
                ->where('inventory_locations.quantity', '>', 0)
                ->orderBy('products.sku')
                ->get(['inventory_locations.product_id', 'inventory_locations.quantity']);
            foreach ($rows as $i => $row) {
                DB::table('box_label_items')->insert([
                    'box_label_id' => $labelId, 'product_id' => $row->product_id, 'quantity' => $row->quantity,
                    'sort_order' => $i, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
        DB::table('storage_locations')->where('type', 'box')->update(['type' => 'other']);
    }

    /** The converted locations stay "other": which of them were boxes is only known from the migrated labels. */
    public function down(): void
    {
        $ids = DB::table('box_labels')->where('source', 'migrated')->pluck('storage_location_id')->filter();
        DB::table('storage_locations')->whereIn('id', $ids)->update(['type' => 'box']);
        Schema::dropIfExists('box_label_items');
        Schema::dropIfExists('box_labels');
    }
};
