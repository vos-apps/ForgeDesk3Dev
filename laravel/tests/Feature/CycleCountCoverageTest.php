<?php

namespace Tests\Feature;

use App\Models\CycleCountItem;
use App\Models\CycleCountSession;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Cycle counting > Last Counted: last count per item and ABC class by annual usage value. */
class CycleCountCoverageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'name' => 'Jason Counter']);
        Sanctum::actingAs($this->user, ['*']);
    }

    private function product(string $sku, float $cost, float $dailyUse, int $pack = 1): Product
    {
        $supplier = Supplier::firstOrCreate(['name' => 'S']);

        return Product::create(['sku' => $sku, 'part_number' => $sku, 'description' => "Item {$sku}", 'supplier_id' => $supplier->id,
            'unit_cost' => $cost, 'pack_size' => $pack, 'average_daily_use' => $dailyUse, 'quantity_on_hand' => 5, 'quantity_committed' => 0, 'is_active' => true]);
    }

    private function counted(Product $p, string $at, string $status = 'completed'): void
    {
        $s = CycleCountSession::create(['session_number' => 'CC-'.uniqid(), 'status' => $status, 'scheduled_date' => substr($at, 0, 10)]);
        CycleCountItem::create(['session_id' => $s->id, 'product_id' => $p->id, 'system_quantity' => 5, 'counted_quantity' => 5,
            'counted_by' => $this->user->id, 'counted_at' => $at]);
    }

    public function test_items_get_their_last_count_and_an_abc_class(): void
    {
        $this->travelTo('2026-12-09 12:00:00');
        // Annual value = daily use × 365 × cost ÷ pack size; a pack of 365 at 1/day makes it the cost.
        $big = $this->product('BIG', 700, 1, 365);      // 70%: A
        $more = $this->product('MORE', 150, 1, 365);    // starts at 70%: still A
        $mid = $this->product('MID', 100, 1, 365);      // starts at 85%: B
        $small = $this->product('SMALL', 50, 1, 365);   // starts at 95%: C
        $idle = $this->product('IDLE', 50, 0);          // no usage: C
        $this->counted($big, '2026-12-01 10:00:00');
        $this->counted($big, '2026-06-01 10:00:00');
        $this->counted($mid, '2026-08-01 10:00:00');
        $this->counted($small, '2026-12-05 10:00:00', 'cancelled');   // a cancelled session doesn't count

        $res = $this->getJson('/api/v1/cycle-counts-coverage')->assertOk();
        $rows = collect($res->json('items'))->keyBy('sku');

        $this->assertSame('A', $rows['BIG']['abc']);
        $this->assertSame('A', $rows['MORE']['abc']);
        $this->assertSame('B', $rows['MID']['abc']);
        $this->assertSame('C', $rows['SMALL']['abc']);
        $this->assertSame('C', $rows['IDLE']['abc']);
        $this->assertEquals(100.0, $rows['MID']['annual_usage_value']);
        $this->assertSame(8, $rows['BIG']['days_since_count']);
        $this->assertSame(2, $rows['BIG']['times_counted']);
        $this->assertSame('Jason Counter', $rows['BIG']['last_counted_by']);
        $this->assertNull($rows['SMALL']['last_counted_at']);
        // The migrations seed other products too; summary counts cover them all.
        $this->assertSame(collect($res->json('items'))->whereNull('last_counted_at')->count(), $res->json('summary.never_counted'));
        $mine = fn ($url) => collect($this->getJson($url)->json('items'))->pluck('sku')->intersect(['BIG', 'MORE', 'MID', 'SMALL', 'IDLE'])->sort()->values()->all();

        $this->assertSame(['IDLE', 'MID', 'MORE', 'SMALL'], $mine('/api/v1/cycle-counts-coverage?due=overdue&days=90'));
        $this->assertSame(['IDLE', 'MORE', 'SMALL'], $mine('/api/v1/cycle-counts-coverage?due=never'));
        $this->assertSame(['BIG', 'MORE'], $mine('/api/v1/cycle-counts-coverage?abc=A'));

        $csv = $this->get('/api/v1/cycle-counts-coverage?format=csv&due=never')->assertOk()->getContent();
        $this->assertStringContainsString('SKU,Description', $csv);
        $this->assertStringContainsString('SMALL', $csv);
        $this->assertStringNotContainsString('BIG', $csv);

        $this->getJson("/api/v1/products/{$big->id}")->assertOk()->assertJsonPath('last_count.by', 'Jason Counter');
        $this->getJson("/api/v1/products/{$small->id}")->assertOk()->assertJsonPath('last_count', null);
    }
}
