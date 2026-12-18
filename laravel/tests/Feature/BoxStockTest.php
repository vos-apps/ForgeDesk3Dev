<?php

namespace Tests\Feature;

use App\Models\BoxLabel;
use App\Models\InventoryLocation;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryDeductor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A box kept at a storage location is a second place its products are stocked (App\Services\BoxStock). */
class BoxStockTest extends TestCase
{
    use RefreshDatabase;

    private Product $p;

    private StorageLocation $bin;

    private StorageLocation $shelf;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $this->p = Product::create(['sku' => 'S196-0R', 'description' => 'Screw', 'supplier_id' => Supplier::firstOrCreate(['name' => 'Acme'])->id]);
        $this->bin = StorageLocation::create(['name' => 'FAB D.8', 'code' => 'FAB-D-8', 'type' => 'shelf']);
        $this->shelf = StorageLocation::create(['name' => 'FAB D.5', 'code' => 'FAB-D-5', 'type' => 'shelf']);
        InventoryLocation::create(['product_id' => $this->p->id, 'storage_location_id' => $this->bin->id, 'quantity' => 500, 'is_primary' => true]);
        $this->p->recalculateQuantitiesFromLocations();
    }

    private function box(float $qty, ?int $locationId = null, array $extra = []): int
    {
        return $this->postJson('/api/v1/box-labels', [
            'storage_location_id' => $locationId ?? $this->shelf->id,
            'items' => [['product_id' => $this->p->id, 'quantity' => $qty], ...$extra],
        ])->assertCreated()->json('id');
    }

    private function boxRow(int $boxId): ?InventoryLocation
    {
        return InventoryLocation::where('box_label_id', $boxId)->first();
    }

    public function test_a_box_at_a_location_adds_its_stock_there_without_taking_from_the_primary_bin(): void
    {
        $id = $this->box(2000, null, [['description' => 'Free text', 'quantity' => 5]]);

        $row = $this->boxRow($id);
        $this->assertSame($this->shelf->id, $row->storage_location_id);
        $this->assertSame(2000.0, (float) $row->quantity);
        $this->assertFalse($row->is_primary);
        $this->assertSame(500.0, (float) InventoryLocation::where('storage_location_id', $this->bin->id)->value('quantity'));
        $this->assertSame(2500.0, (float) $this->p->fresh()->quantity_on_hand);

        $tx = InventoryTransaction::where('reference_type', 'box_label')->sole();
        $this->assertSame('adjustment', $tx->type);
        $this->assertSame(2000.0, (float) $tx->quantity);
        $this->assertSame(500.0, (float) $tx->quantity_before);
        $this->assertSame(2500.0, (float) $tx->quantity_after);

        // The product's locations list the box's stock and name the box.
        $this->getJson("/api/v1/products/{$this->p->id}/locations")->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('1.box_label.box_number', 'BOX-00001')
            ->assertJsonPath('1.storage_location.code', 'FAB-D-5');
    }

    public function test_editing_moving_untagging_and_deleting_the_box_follow_through_to_stock(): void
    {
        $id = $this->box(2000);

        $this->putJson("/api/v1/box-labels/$id", ['storage_location_id' => $this->shelf->id, 'items' => [['product_id' => $this->p->id, 'quantity' => 1500]]])->assertOk();
        $this->assertSame(2000.0, (float) $this->p->fresh()->quantity_on_hand);

        $other = StorageLocation::create(['name' => 'FAB E.1', 'code' => 'FAB-E-1', 'type' => 'shelf']);
        $this->putJson("/api/v1/box-labels/$id", ['storage_location_id' => $other->id, 'items' => [['product_id' => $this->p->id, 'quantity' => 1500]]])->assertOk();
        $this->assertSame($other->id, $this->boxRow($id)->storage_location_id, 'the stock moves with the box');
        $this->assertSame(2000.0, (float) $this->p->fresh()->quantity_on_hand);
        $this->assertSame(1, InventoryLocation::where('box_label_id', $id)->count());

        $this->putJson("/api/v1/box-labels/$id", ['items' => [['product_id' => $this->p->id, 'quantity' => 1500]]])->assertOk();
        $this->assertNull($this->boxRow($id), 'a box with no location holds no stock');
        $this->assertSame(500.0, (float) $this->p->fresh()->quantity_on_hand);

        $this->putJson("/api/v1/box-labels/$id", ['storage_location_id' => $other->id, 'items' => [['product_id' => $this->p->id, 'quantity' => 300]]])->assertOk();
        $this->assertSame(800.0, (float) $this->p->fresh()->quantity_on_hand);
        $this->deleteJson("/api/v1/box-labels/$id")->assertOk();
        $this->assertNull($this->boxRow($id));
        $this->assertSame(500.0, (float) $this->p->fresh()->quantity_on_hand);
    }

    public function test_stock_drawn_from_the_box_comes_off_its_lines(): void
    {
        $id = $this->postJson('/api/v1/box-labels', [
            'storage_location_id' => $this->shelf->id,
            'items' => [['product_id' => $this->p->id, 'quantity' => 100], ['product_id' => $this->p->id, 'quantity' => 50]],
        ])->assertCreated()->json('id');

        // The primary bin goes first (500), then the box (150 of it, in two lines: the last line empties first).
        app(InventoryDeductor::class)->deduct($this->p, 580, 'WO-1', 'pick');
        $this->assertSame(70.0, (float) $this->boxRow($id)->quantity);
        $this->assertSame([70.0, 0.0], BoxLabel::find($id)->items->pluck('quantity')->all());

        // Stock transferred into the box goes on its first line.
        $bin = InventoryLocation::where('storage_location_id', $this->bin->id)->first();
        $bin->update(['quantity' => 20]);
        $this->postJson("/api/v1/products/{$this->p->id}/locations/transfer", [
            'from_location_id' => $bin->id, 'to_location_id' => $this->boxRow($id)->id, 'quantity' => 20,
        ])->assertOk();
        $this->assertSame([90.0, 0.0], BoxLabel::find($id)->items->pluck('quantity')->all());
    }

    public function test_receipts_go_to_loose_bins_and_box_rows_are_changed_through_the_box(): void
    {
        $id = $this->box(2000);
        $row = $this->boxRow($id);

        // Loose stock at the box's location is its own row.
        $this->postJson("/api/v1/products/{$this->p->id}/locations", ['storage_location_id' => $this->shelf->id, 'quantity' => 0])->assertCreated();

        $this->putJson("/api/v1/products/{$this->p->id}/locations/{$row->id}", ['storage_location_id' => $this->shelf->id, 'quantity' => 1])
            ->assertUnprocessable()->assertJsonPath('message', 'This stock is packed in BOX-00001. Edit the box to change it.');
        $this->deleteJson("/api/v1/products/{$this->p->id}/locations/{$row->id}")->assertUnprocessable();

        // A product whose only stock is in a box gets a loose bin for a receipt.
        $q = Product::create(['sku' => 'Q-1', 'description' => 'Q', 'supplier_id' => $this->p->supplier_id]);
        $qBox = $this->postJson('/api/v1/box-labels', ['storage_location_id' => $this->shelf->id, 'items' => [['product_id' => $q->id, 'quantity' => 10]]])->json('id');
        app(InventoryDeductor::class)->seed($q, 5);
        $this->assertSame(10.0, (float) $this->boxRow($qBox)->quantity);
        $this->assertSame(15.0, (float) $q->fresh()->quantity_on_hand);
    }

    public function test_backfill_takes_over_loose_stock_already_at_the_boxs_location_and_adds_the_rest(): void
    {
        $migration = require database_path('migrations/2026_12_14_000001_stock_boxes_at_their_storage_locations.php');
        $migration->down();

        // S196: someone entered the box's 5000 as loose stock at FAB D.5. S009: nothing at the box's location.
        $s009 = Product::create(['sku' => 'S009-0R', 'description' => 'S009', 'supplier_id' => $this->p->supplier_id]);
        InventoryLocation::create(['product_id' => $this->p->id, 'storage_location_id' => $this->shelf->id, 'quantity' => 5000]);
        $this->p->recalculateQuantitiesFromLocations();
        $now = now();
        $b19 = DB::table('box_labels')->insertGetId(['box_number' => 'BOX-00019', 'storage_location_id' => $this->shelf->id, 'created_at' => $now, 'updated_at' => $now]);
        $b20 = DB::table('box_labels')->insertGetId(['box_number' => 'BOX-00020', 'storage_location_id' => $this->shelf->id, 'created_at' => $now, 'updated_at' => $now]);
        $unplaced = DB::table('box_labels')->insertGetId(['box_number' => 'BOX-00002', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('box_label_items')->insert([
            ['box_label_id' => $b19, 'product_id' => $this->p->id, 'quantity' => 5000, 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['box_label_id' => $b20, 'product_id' => $s009->id, 'quantity' => 2000, 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['box_label_id' => $unplaced, 'product_id' => $s009->id, 'quantity' => 300, 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $migration->up();

        $this->assertSame(5500.0, (float) $this->p->fresh()->quantity_on_hand, 'the loose 5000 became the box\'s, not counted twice');
        $this->assertSame(5000.0, (float) $this->boxRow($b19)->quantity);
        $this->assertSame(0, InventoryLocation::loose()->where('product_id', $this->p->id)->where('storage_location_id', $this->shelf->id)->count());

        $this->assertSame(2000.0, (float) $this->boxRow($b20)->quantity);
        $this->assertSame(2000.0, (float) $s009->fresh()->quantity_on_hand, 'an unplaced box adds nothing');
        $tx = InventoryTransaction::where('product_id', $s009->id)->sole();
        $this->assertSame(['adjustment', 0.0, 2000.0], [$tx->type, (float) $tx->quantity_before, (float) $tx->quantity_after]);
    }
}
