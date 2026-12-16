<?php

namespace Tests\Feature;

use App\Models\BoxLabel;
use App\Models\CycleCountItem;
use App\Models\InventoryLocation;
use App\Models\InventoryTransaction;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CycleCountCoverage;
use App\Services\InventoryDeductor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Counting labeled boxes (sealed, contents, missing, scanned), and approving counts while stock keeps moving. */
class CycleCountBoxTest extends TestCase
{
    use RefreshDatabase;

    private Product $p;

    private StorageLocation $shelf;

    private StorageLocation $other;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $this->p = $this->product('S196-0R');
        $this->shelf = StorageLocation::create(['name' => 'FAB D.5', 'code' => 'FAB-D-5', 'type' => 'shelf']);
        $this->other = StorageLocation::create(['name' => 'FAB D.8', 'code' => 'FAB-D-8', 'type' => 'shelf']);
    }

    private function product(string $sku, int $pack = 100): Product
    {
        return Product::create(['sku' => $sku, 'description' => $sku, 'pack_size' => $pack, 'is_active' => true,
            'supplier_id' => Supplier::firstOrCreate(['name' => 'Acme'])->id]);
    }

    private function box(array $contents, ?StorageLocation $at = null): BoxLabel
    {
        $id = $this->postJson('/api/v1/box-labels', [
            'storage_location_id' => $at?->id,
            'items' => array_map(fn ($c) => ['product_id' => $c[0]->id, 'quantity' => $c[1]], $contents),
        ])->assertCreated()->json('id');

        return BoxLabel::find($id);
    }

    private function bin(float $qty, ?Product $p = null): InventoryLocation
    {
        $bin = InventoryLocation::create(['product_id' => ($p ?? $this->p)->id, 'storage_location_id' => $this->shelf->id, 'quantity' => $qty, 'is_primary' => true]);
        $bin->product->recalculateQuantitiesFromLocations();

        return $bin;
    }

    /** @return array{0: string, 1: array} the session's URL and its lines */
    private function startCount(?array $products = null): array
    {
        $id = $this->postJson('/api/v1/cycle-counts', ['scheduled_date' => now()->toDateString(),
            'product_ids' => array_map(fn ($p) => $p->id, $products ?? [$this->p])])->assertCreated()->json('session.id');

        return ["/api/v1/cycle-counts/$id", $this->getJson("/api/v1/cycle-counts/$id")->assertOk()->json('items')];
    }

    private function record(string $url, int $item, int $qty)
    {
        return $this->postJson("$url/record-count", ['item_id' => $item, 'counted_quantity' => $qty]);
    }

    private function approve(string $url, int ...$items): void
    {
        $this->postJson("$url/approve-variances", ['item_ids' => $items])->assertOk();
    }

    public function test_box_lines_name_the_box_and_count_in_eaches(): void
    {
        $this->bin(250);
        $box = $this->box([[$this->p, 1050]], $this->shelf);
        [$url, $items] = $this->startCount();
        [$loose, $boxed] = collect($items)->partition(fn ($i) => ! $i['box_label_id'])->map->first();

        $this->assertSame([2, 100], [$loose['system_quantity'], $loose['pack_size']]);
        $this->assertSame([1050, 1, 'EA'], [$boxed['system_quantity'], $boxed['pack_size'], $boxed['counting_unit']]);
        $this->assertSame($box->box_number, $boxed['box_label']['box_number']);
        $this->assertSame('FAB D.5', $boxed['location']['storage_location']['name']);

        // An opened box is counted to the piece, and its lines follow.
        $this->record($url, $boxed['id'], 1020)->assertOk()->assertJsonPath('item.box_result', 'counted');
        $this->approve($url, $boxed['id']);
        $this->assertSame([1020.0], $box->items()->pluck('quantity')->all());
        $this->assertSame(1270.0, (float) $this->p->fresh()->quantity_on_hand);
        $tx = InventoryTransaction::where('type', 'cycle_count')->sole();
        $this->assertSame([-30.0, 1300.0, 1270.0], [(float) $tx->quantity, (float) $tx->quantity_before, (float) $tx->quantity_after]);
        $this->assertStringContainsString($box->box_number, $tx->notes);

        // Loose packs: one pack short takes off one pack, and keeps the 50 loose pieces.
        $this->record($url, $loose['id'], 1)->assertOk();
        $this->approve($url, $loose['id']);
        $this->assertSame(150.0, (float) InventoryLocation::loose()->where('product_id', $this->p->id)->sole()->quantity);
        $this->postJson("$url/complete")->assertOk();
        $this->get("$url/pdf")->assertOk();
    }

    public function test_a_sealed_box_is_confirmed_whole_with_what_it_holds_now(): void
    {
        $q = $this->product('S009-0R');
        $box = $this->box([[$this->p, 1000], [$q, 40]], $this->shelf);
        [$url] = $this->startCount([$this->p, $q]);
        app(InventoryDeductor::class)->deduct($q, 5, 'WO-1', 'pick');

        $items = collect($this->postJson("$url/boxes/{$box->id}/result", ['result' => 'sealed'])->assertOk()->json('items'));
        $this->assertSame(['sealed', 'sealed'], $items->pluck('box_result')->all());
        $this->assertEqualsCanonicalizing([1000, 35], $items->pluck('counted_quantity')->all());
        $this->assertSame([0, 0], $items->pluck('variance')->all());

        $this->postJson("$url/complete")->assertOk();
        $this->assertSame(0, InventoryTransaction::where('type', 'cycle_count')->count());
        $this->assertNotNull(app(CycleCountCoverage::class)->forProduct($q->id));
    }

    public function test_a_missing_box_is_held_until_it_is_found(): void
    {
        $this->bin(100);
        $box = $this->box([[$this->p, 1000]], $this->shelf);
        [$url] = $this->startCount();
        $item = $this->postJson("$url/boxes/{$box->id}/result", ['result' => 'missing'])->assertOk()->json('items.0');
        $this->assertSame(['requires_review', -1000], [$item['variance_status'], $item['variance']]);
        $this->assertNull($box->fresh()->missing_at, 'not until it is approved');

        $this->approve($url, $item['id']);
        $this->assertNotNull($box->fresh()->missing_at);
        $this->assertSame(1100.0, (float) $this->p->fresh()->quantity_on_hand, 'its stock is held');
        $this->assertSame(0, InventoryTransaction::where('type', 'cycle_count')->count());
        $this->assertNull(app(CycleCountCoverage::class)->forProduct($this->p->id), 'nobody counted it');
        $this->getJson('/api/v1/box-labels?missing=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.box_number', $box->box_number);

        // Stock is drawn from it last.
        $second = $this->box([[$this->p, 50]], $this->shelf);
        app(InventoryDeductor::class)->deduct($this->p->fresh(), 140, 'WO-1', 'pick');
        $this->assertSame([1000.0, 10.0], [$box->items()->sum('quantity') + 0.0, $second->items()->sum('quantity') + 0.0]);

        $this->postJson("/api/v1/box-labels/{$box->id}/found")->assertOk()->assertJsonPath('missing_at', null);
        $this->getJson('/api/v1/box-labels?missing=1')->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/box-labels/{$box->id}/write-off")->assertUnprocessable();
    }

    public function test_a_missing_box_can_be_written_off_and_stored_again_if_it_turns_up(): void
    {
        $box = $this->box([[$this->p, 1000]], $this->shelf);
        $box->update(['missing_at' => now()]);

        $this->postJson("/api/v1/box-labels/{$box->id}/write-off")->assertOk()->assertJsonPath('storage_location', null);
        $this->assertSame(0.0, (float) $this->p->fresh()->quantity_on_hand);
        $this->assertStringContainsString('(missing, written off)', InventoryTransaction::latest('id')->first()->notes);
        $this->assertStringContainsString('last at FAB-D-5', $box->fresh()->notes);

        $this->postJson("/api/v1/box-labels/{$box->id}/found", ['storage_location_id' => $this->other->id])->assertOk();
        $this->assertSame(1000.0, (float) $this->p->fresh()->quantity_on_hand);
    }

    public function test_scanning_finds_a_boxs_lines_and_a_misplaced_box_moves_with_its_stock(): void
    {
        $box = $this->box([[$this->p, 1000]], $this->shelf);
        [$url, $items] = $this->startCount();

        foreach ([$box->contentsUrl(), 'https://elsewhere.test/box-labels/'.$box->id.'?x=1', $box->box_number, strtolower($box->box_number), '1'] as $code) {
            $this->getJson("$url/scan-box?code=".urlencode($code))->assertOk()
                ->assertJsonPath('box.id', $box->id)->assertJsonPath('items.0.id', $items[0]['id']);
        }
        $this->getJson("$url/scan-box?code=https://example.com/x")->assertNotFound()->assertJsonPath('message', "That isn't a box label.");
        $this->getJson("$url/scan-box?code=BOX-99999")->assertNotFound();

        // Reported missing, then scanned on another shelf in the same count: it moves, and is counted there.
        $this->postJson("$url/boxes/{$box->id}/result", ['result' => 'missing'])->assertOk();
        $this->postJson("$url/boxes/{$box->id}/place", ['storage_location_id' => $this->other->id])->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.box_result', null)
            ->assertJsonPath('items.0.counted_quantity', null)
            ->assertJsonPath('items.0.location.storage_location.name', 'FAB D.8');
        $this->assertSame(1000.0, (float) $this->p->fresh()->quantity_on_hand);
    }

    public function test_a_box_outside_the_session_is_added_and_one_with_no_location_is_stocked(): void
    {
        $q = $this->product('S009-0R');
        $this->bin(5);
        $unplaced = $this->box([[$q, 300]]);
        [$url] = $this->startCount();

        $this->getJson("$url/scan-box?code={$unplaced->box_number}")->assertOk()->assertJsonCount(0, 'items')->assertJsonPath('box.storage_location_id', null);
        $this->postJson("$url/boxes/{$unplaced->id}/place", ['storage_location_id' => $this->shelf->id])->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.system_quantity', 300);
        $this->assertSame(300.0, (float) $q->fresh()->quantity_on_hand);
        $this->postJson("$url/boxes/{$unplaced->id}/place", ['storage_location_id' => $this->shelf->id])->assertOk()->assertJsonCount(1, 'items');
    }

    public function test_moving_a_box_needs_permission_to_edit_boxes(): void
    {
        $box = $this->box([[$this->p, 1000]], $this->shelf);
        [$url] = $this->startCount();
        $role = Role::create(['name' => 'counter', 'display_name' => 'Counter']);
        $role->permissions()->attach(Permission::where('name', 'cycle-count.record')->value('id'));
        Sanctum::actingAs(User::factory()->create(['role' => 'counter', 'is_active' => true]), ['*']);

        $this->postJson("$url/boxes/{$box->id}/place", ['storage_location_id' => $this->other->id])->assertForbidden();
        $this->postJson("$url/boxes/{$box->id}/place", ['storage_location_id' => $this->shelf->id])->assertOk();
        $this->postJson("$url/boxes/{$box->id}/result", ['result' => 'sealed'])->assertOk();
    }

    public function test_deleting_a_box_mid_count_does_not_block_the_session(): void
    {
        $q = $this->product('S009-0R');
        $counted = $this->box([[$this->p, 1000]], $this->shelf);
        $uncounted = $this->box([[$q, 40]], $this->shelf);
        [$url, $items] = $this->startCount([$this->p, $q]);
        $ids = collect($items)->pluck('id', 'box_label_id');
        $this->record($url, $ids[$counted->id], 900)->assertOk();
        $this->deleteJson("/api/v1/box-labels/{$counted->id}")->assertOk();
        $this->deleteJson("/api/v1/box-labels/{$uncounted->id}")->assertOk();

        $this->assertSame([true, true], collect($this->getJson($url)->json('items'))->pluck('bin_gone')->all());
        $this->record($url, $ids[$uncounted->id], 40)->assertUnprocessable();
        $this->approve($url, $ids[$counted->id]);
        $this->assertSame(0.0, (float) $this->p->fresh()->quantity_on_hand);
        $this->postJson("$url/complete")->assertOk();
    }

    public function test_approving_keeps_stock_moved_before_and_after_the_count_and_applies_once(): void
    {
        $bin = $this->bin(1000);
        [$url, $items] = $this->startCount();
        $item = $items[0]['id'];

        // 100 picked after the session was made: 9 packs is then what's expected.
        app(InventoryDeductor::class)->deduct($this->p->fresh(), 100, 'WO-1', 'pick');
        $this->record($url, $item, 8)->assertOk()->assertJsonPath('item.system_quantity', 9)->assertJsonPath('item.variance', -1);

        // 300 picked after the count: approving takes off only the pack that was missing.
        app(InventoryDeductor::class)->deduct($this->p->fresh(), 300, 'WO-2', 'pick');
        $this->approve($url, $item);
        $this->assertSame(500.0, (float) $bin->fresh()->quantity);

        $this->approve($url, $item);
        $this->assertSame(500.0, (float) $bin->fresh()->quantity);
        $this->assertSame(1, InventoryTransaction::where('type', 'cycle_count')->count());
    }

    public function test_counting_a_fractional_bin_sets_it_to_the_count(): void
    {
        $bin = $this->bin(14.6, $p = $this->product('EACH', 1));
        [$url, $items] = $this->startCount([$p]);
        $this->record($url, $items[0]['id'], 12)->assertOk();
        $this->approve($url, $items[0]['id']);
        $this->assertSame(12.0, (float) $bin->fresh()->quantity);
        $this->assertSame(1, CycleCountItem::where('adjustment_created', true)->count());
    }
}
