<?php

namespace Tests\Feature;

use App\Models\InventoryLocation;
use App\Models\JobReservation;
use App\Models\JobReservationItem;
use App\Models\Product;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Commitments are the product's (open job reservations), not a bin's: the per-bin figure no longer counts. */
class BinCommitmentCleanupTest extends TestCase
{
    use RefreshDatabase;

    private Product $p;

    private InventoryLocation $a;

    private InventoryLocation $b;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $this->p = Product::create(['sku' => 'E4014-C2', 'description' => 'Part', 'supplier_id' => Supplier::create(['name' => 'Acme'])->id]);
        $this->a = InventoryLocation::create(['product_id' => $this->p->id, 'storage_location_id' => StorageLocation::create(['name' => 'A-5-5', 'type' => 'shelf'])->id, 'quantity' => 4, 'is_primary' => true]);
        $this->b = InventoryLocation::create(['product_id' => $this->p->id, 'storage_location_id' => StorageLocation::create(['name' => 'B-1', 'type' => 'shelf'])->id, 'quantity' => 6]);
        $this->p->recalculateQuantitiesFromLocations();

        $res = JobReservation::create(['job_number' => 'JOB-1', 'release_number' => 1, 'reservation_id' => 1, 'job_name' => 'Job', 'requested_by' => 'T', 'status' => 'active']);
        JobReservationItem::create(['reservation_id' => $res->id, 'product_id' => $this->p->id, 'requested_qty' => 3, 'committed_qty' => 3]);
    }

    public function test_location_stats_show_the_products_reservation_commitment(): void
    {
        $this->getJson("/api/v1/products/{$this->p->id}/locations/statistics")->assertOk()
            ->assertJsonPath('total_quantity', 10)
            ->assertJsonPath('total_committed', 3)
            ->assertJsonPath('total_available', 7);
    }

    public function test_a_leftover_bin_commitment_no_longer_blocks_a_transfer_and_is_cleared(): void
    {
        $this->a->forceFill(['quantity_committed' => 1])->save();

        $this->postJson("/api/v1/products/{$this->p->id}/locations/transfer", [
            'from_location_id' => $this->a->id, 'to_location_id' => $this->b->id, 'quantity' => 4,
        ])->assertOk();
        $this->assertSame(10.0, (float) $this->b->fresh()->quantity);

        (require database_path('migrations/2026_12_14_000002_clear_per_bin_committed_quantities.php'))->up();
        $this->assertSame(0, InventoryLocation::where('quantity_committed', '!=', 0)->count());
    }

    public function test_a_bin_change_keeps_the_products_committed_figure(): void
    {
        $this->assertSame(3.0, (float) $this->p->fresh()->quantity_committed);

        $this->a->update(['quantity' => 9]);
        $this->p->fresh()->recalculateQuantitiesFromLocations();

        $this->assertSame(15.0, (float) $this->p->fresh()->quantity_on_hand);
        $this->assertSame(3.0, (float) $this->p->fresh()->quantity_committed, 'bins no longer overwrite it');

        $this->p->forceFill(['quantity_committed' => 0])->save();
        $this->postJson('/api/v1/products/refresh-statuses')->assertOk();
        $this->assertSame(3.0, (float) $this->p->fresh()->quantity_committed, 'refresh recalculates it from reservations');
    }
}
