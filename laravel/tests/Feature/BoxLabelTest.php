<?php

namespace Tests\Feature;

use App\Models\BoxLabel;
use App\Models\InventoryLocation;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BoxLabelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.label_printer.fake' => true]);
    }

    private function admin(): User
    {
        $u = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Sanctum::actingAs($u, ['*']);

        return $u;
    }

    private function product(string $sku): Product
    {
        return Product::create(['sku' => $sku, 'description' => "Desc $sku", 'supplier_id' => Supplier::firstOrCreate(['name' => 'Acme'])->id]);
    }

    public function test_a_box_is_made_from_parts_and_free_text(): void
    {
        $this->admin();
        $p = $this->product('HNG-1');
        $loc = StorageLocation::create(['name' => 'Shelf 4', 'code' => 'FAB-E-2-4', 'type' => 'shelf']);
        $ship = Shipment::create(['shipment_number' => Shipment::nextNumber(), 'status' => 'draft']);

        $res = $this->postJson('/api/v1/box-labels', [
            'name' => 'Riverside hinges',
            'storage_location_id' => $loc->id,
            'shipment_id' => $ship->id,
            'items' => [['product_id' => $p->id, 'quantity' => 12], ['description' => 'Shim pack', 'quantity' => 3]],
        ])->assertCreated()
            ->assertJsonPath('box_number', 'BOX-00001')
            ->assertJsonPath('items.0.product.sku', 'HNG-1')
            ->assertJsonPath('items.1.description', 'Shim pack')
            ->assertJsonPath('storage_location.code', 'FAB-E-2-4')
            ->assertJsonPath('shipment.shipment_number', $ship->shipment_number);

        // Kept at a storage location, the box stocks its product lines there (BoxStockTest covers the rest).
        $this->assertSame(12.0, (float) $p->fresh()->quantity_on_hand);

        $id = $res->json('id');
        $this->getJson('/api/v1/box-labels?search=shim')->assertJsonPath('data.0.id', $id);
        $this->getJson("/api/v1/box-labels?shipment_id={$ship->id}")->assertJsonPath('data.0.items_count', 2);
        $this->getJson('/api/v1/box-labels?search=nothing-like-this')->assertJsonCount(0, 'data');

        // Neither a location nor a shipment is needed, and an edit replaces the lines.
        $this->putJson("/api/v1/box-labels/$id", ['items' => [['description' => 'Loose screws', 'quantity' => 1.5]]])
            ->assertOk()->assertJsonPath('storage_location', null)->assertJsonPath('shipment', null)->assertJsonCount(1, 'items');
        $this->assertSame(0.0, (float) $p->fresh()->quantity_on_hand, 'a box with no location holds no stock');
    }

    public function test_every_line_needs_a_part_or_a_description(): void
    {
        $this->admin();
        $this->postJson('/api/v1/box-labels', ['items' => [['quantity' => 1]]])->assertUnprocessable();
        $this->postJson('/api/v1/box-labels', ['items' => []])->assertUnprocessable();
    }

    public function test_label_renders_and_prints_with_a_qr_to_the_contents_page(): void
    {
        $this->admin();
        $box = app(\App\Services\BoxLabelService::class)->save(null, ['items' => [['product_id' => $this->product('A-1')->id, 'quantity' => 2]]]);

        $this->get("/api/v1/box-labels/{$box->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $shop = \App\Models\LabelPrinter::updateOrCreate(['legacy_key' => 'shop'], ['name' => 'Shop printer', 'type' => 'zebra', 'host' => '192.168.4.60']);
        $this->postJson("/api/v1/box-labels/{$box->id}/print", ['printer' => 'shop'])->assertOk()->assertJsonPath('fake', true)->assertJsonPath('printer', $shop->id);
        $this->assertNotNull($box->fresh()->last_printed_at);
        $this->assertStringEndsWith("/box-labels/{$box->id}", $box->contentsUrl());
        $this->get("/box-labels/{$box->id}")->assertOk()->assertSee('boxEditorModal', false);
        $this->get('/box-labels')->assertOk()->assertSee('boxEditorModal', false);
        $this->get('/shipments/1')->assertOk()->assertSee('data-section="boxes"', false);
    }

    public function test_viewers_without_inventory_edit_cannot_change_boxes(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'viewer', 'is_active' => true]), ['*']);
        $this->postJson('/api/v1/box-labels', ['items' => [['description' => 'x', 'quantity' => 1]]])->assertForbidden();
    }

    public function test_managers_and_office_staff_can_make_edit_and_delete_boxes(): void
    {
        // (Fabricator is granted it too, but that role is retired unless someone is assigned to it.)
        foreach (['manager', 'office_staff'] as $role) {
            $u = User::factory()->create(['role' => $role, 'is_active' => true]);
            $this->assertTrue($u->hasPermission('box_labels.manage'), $role);
            Sanctum::actingAs($u, ['*']);
            $id = $this->postJson('/api/v1/box-labels', ['items' => [['description' => 'Shims', 'quantity' => 4]]])->assertCreated()->json('id');
            $this->putJson("/api/v1/box-labels/{$id}", ['items' => [['description' => 'Shims', 'quantity' => 6]]])->assertOk();
            $this->postJson("/api/v1/box-labels/{$id}/print", [])->assertOk();
            $this->deleteJson("/api/v1/box-labels/{$id}")->assertOk();
        }
    }

    public function test_box_is_no_longer_a_storage_location_type(): void
    {
        $this->admin();
        $this->postJson('/api/v1/storage-locations', ['name' => 'Top box', 'type' => 'box'])->assertUnprocessable();
    }

    public function test_migration_turns_box_locations_into_box_labels_and_keeps_their_stock(): void
    {
        $boxStock = require database_path('migrations/2026_12_14_000001_stock_boxes_at_their_storage_locations.php');
        $migration = require database_path('migrations/2026_12_08_000001_create_box_labels.php');
        $boxStock->down();
        $migration->down();

        $p = $this->product('OV-1');
        $box = StorageLocation::create(['name' => 'BOX-FAB-E-2-4', 'code' => 'BOX-1', 'type' => 'box']);
        InventoryLocation::create(['product_id' => $p->id, 'storage_location_id' => $box->id, 'quantity' => 40]);

        $migration->up();

        $this->assertSame('other', $box->fresh()->type);
        $this->assertSame(40.0, (float) InventoryLocation::sole()->quantity, 'stock stays where it was');
        $label = BoxLabel::with('items')->sole();
        $this->assertSame('BOX-FAB-E-2-4', $label->name);
        $this->assertSame($box->id, $label->storage_location_id);
        $this->assertSame($p->id, $label->items->sole()->product_id);
        $this->assertSame(40.0, $label->items->sole()->quantity);
        $this->assertSame(0, DB::table('storage_locations')->where('type', 'box')->count());

        // Then the box stocking backfill takes that stock over as the box's own, without counting it twice.
        $boxStock->up();
        $this->assertSame($label->id, InventoryLocation::sole()->box_label_id);
        $this->assertSame(40.0, (float) InventoryLocation::sole()->quantity);
        $this->assertSame(40.0, (float) $p->fresh()->quantity_on_hand);
    }

    public function test_quantities_are_eaches_and_pack_items_also_show_packs(): void
    {
        $this->admin();
        $screws = Product::create(['sku' => 'SCR-100', 'description' => 'Screws', 'pack_size' => 100, 'purchase_uom' => 'BX',
            'supplier_id' => Supplier::firstOrCreate(['name' => 'Acme'])->id]);
        $hinge = $this->product('HNG-1');

        $id = $this->postJson('/api/v1/box-labels', ['items' => [
            ['product_id' => $screws->id, 'quantity' => 250], ['product_id' => $hinge->id, 'quantity' => 4], ['description' => 'Shims', 'quantity' => 3],
        ]])->assertCreated()
            ->assertJsonPath('items.0.eaches', '250 EA')->assertJsonPath('items.0.pack', '2.5 BX')
            ->assertJsonPath('items.1.eaches', '4')->assertJsonPath('items.1.pack', null)
            ->assertJsonPath('items.2.pack', null)
            ->json('id');

        $html = view('pdfs.box-label-4x6', ['name' => 'x', 'code' => 'BOX-1', 'path' => '', 'more' => 0, 'qr' => '',
            'items' => [['sku' => 'SCR-100', 'qty' => '250 EA', 'pack' => '2.5 BX']]])->render();
        $this->assertStringContainsString('250 EA', $html);
        $this->assertStringContainsString('(2.5 BX)', $html);
        $this->get("/api/v1/box-labels/$id/pdf")->assertOk();
    }
}
