<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShipmentQueueSequenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::firstOrCreate(['name' => 'manager'], ['display_name' => 'manager']);
        foreach (['shipments.view', 'shipments.manage'] as $p) {
            Permission::firstOrCreate(['name' => $p], ['display_name' => $p, 'description' => $p, 'category' => 'shipments']);
            $role->assignPermission($p);
        }
        Sanctum::actingAs(User::factory()->create(['role' => 'manager', 'is_active' => true]), ['*']);
    }

    private function ship(string $number, ?string $date, string $status = 'draft'): Shipment
    {
        return Shipment::create(['shipment_number' => $number, 'ship_date' => $date, 'status' => $status]);
    }

    /** @return array<int, string> */
    private function day(string $date): array
    {
        return collect($this->getJson('/api/v1/shipments/queue?from=2026-11-30&to=2026-12-13')->assertOk()->json('shipments'))
            ->where('ship_date', $date)->pluck('shipment_number')->values()->all();
    }

    private function place(Shipment $s, ?string $date, array $extra = [])
    {
        return $this->patchJson("/api/v1/shipments/{$s->id}/schedule", ['ship_date' => $date] + $extra);
    }

    public function test_sequence_within_a_day_and_across_days(): void
    {
        $a = $this->ship('SHP-00001', '2026-12-01');
        $b = $this->ship('SHP-00002', '2026-12-01');
        $c = $this->ship('SHP-00003', '2026-12-01');
        $d = $this->ship('SHP-00004', '2026-12-02');

        $this->place($c, '2026-12-01', ['before_id' => $a->id])->assertOk();
        $this->assertSame(['SHP-00003', 'SHP-00001', 'SHP-00002'], $this->day('2026-12-01'));

        $this->place($c, '2026-12-01', ['before_id' => null])->assertOk();
        $this->assertSame(['SHP-00001', 'SHP-00002', 'SHP-00003'], $this->day('2026-12-01'));

        $this->place($d, '2026-12-01', ['before_id' => $b->id])->assertOk();
        $this->assertSame(['SHP-00001', 'SHP-00004', 'SHP-00002', 'SHP-00003'], $this->day('2026-12-01'));

        // Rescheduled without a position (edit form, field app): goes to the end of the new day.
        $e = $this->ship('SHP-00005', '2026-12-03');
        $this->place($e, '2026-12-03', ['before_id' => null])->assertOk();
        $a->refresh()->update(['ship_date' => '2026-12-03']);
        $this->assertSame(['SHP-00005', 'SHP-00001'], $this->day('2026-12-03'));
    }

    public function test_shipped_shipment_can_be_resequenced_but_not_moved(): void
    {
        $a = $this->ship('SHP-00001', '2026-12-01');
        $b = $this->ship('SHP-00002', '2026-12-01', 'shipped');

        $this->place($b, '2026-12-01', ['before_id' => $a->id])->assertOk();
        $this->assertSame(['SHP-00002', 'SHP-00001'], $this->day('2026-12-01'));
        $this->place($b, '2026-12-02', ['before_id' => null])->assertStatus(422);
        $this->assertSame('2026-12-01', $b->fresh()->ship_date->toDateString());
    }
}
