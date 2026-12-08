<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\Shipment;
use App\Models\ShipmentLocation;
use App\Models\ShipmentType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShipmentAddressBookTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $u = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Sanctum::actingAs($u, ['*']);

        return $u;
    }

    private function loc(string $name): int
    {
        return (int) ShipmentLocation::where('name', $name)->value('id');
    }

    public function test_jobsite_can_be_the_pickup_and_its_searched_address_saved_to_the_job(): void
    {
        $this->admin();
        $job = BusinessJob::create(['job_number' => '3001', 'job_name' => 'Riverside', 'status' => 'active']);
        $type = ShipmentType::create(['name' => 'Glass test']);

        $this->assertSame('both', ShipmentLocation::where('name', 'Jobsite')->value('kind'));
        $this->getJson('/api/v1/shipments/locations')->assertOk();

        $id = $this->postJson('/api/v1/shipments', [
            'job_ids' => [$job->id], 'loads' => [['shipment_type_id' => $type->id]],
            'pickup_location_id' => $this->loc('Jobsite'), 'pickup_address' => '12 Site Rd, Grand Rapids, MI', 'pickup_lat' => 42.9, 'pickup_lng' => -85.6,
            'dropoff_location_id' => $this->loc('Vos - GR'),
            'save_site_to_job_id' => $job->id, 'save_site_from' => 'pickup',
        ])->assertCreated()->json('id');

        $s = Shipment::findOrFail($id);
        $this->assertSame('12 Site Rd, Grand Rapids, MI', $s->pickup_address);
        $this->assertSame('3800 Stahl Dr SE, Grand Rapids, MI 49546', $s->dropoff_address);
        $this->assertSame('12 Site Rd, Grand Rapids, MI', $job->fresh()->site_address);
    }

    public function test_address_book_lists_fixed_addresses_only_and_manages_them(): void
    {
        $this->admin();
        $names = collect($this->getJson('/api/v1/shipment-locations')->assertOk()->json())->pluck('name');
        $this->assertTrue($names->contains('Vos - GR'));
        $this->assertFalse($names->contains('Jobsite'), 'per-shipment entries are not in the address book');
        $this->assertFalse($names->contains('Other'));

        $id = $this->postJson('/api/v1/shipment-locations', ['name' => 'Acme Glass', 'kind' => 'pickup', 'address' => '1 Glass Way', 'lat' => 42.1, 'lng' => -85.1, 'sort_order' => 50])
            ->assertCreated()->json('id');
        $this->postJson('/api/v1/shipment-locations', ['name' => 'acme glass', 'kind' => 'both'])->assertUnprocessable();

        // A hand-typed address loses the old pin.
        $this->putJson("/api/v1/shipment-locations/$id", ['name' => 'Acme Glass', 'kind' => 'both', 'address' => '2 Glass Way', 'is_active' => false])
            ->assertOk()->assertJsonPath('address', '2 Glass Way')->assertJsonPath('lat', null)->assertJsonPath('is_active', false);
        $this->getJson('/api/v1/shipments/locations')->assertOk()->assertJsonMissing(['name' => 'Acme Glass']);

        // Built-in entries can't be edited here.
        $this->putJson('/api/v1/shipment-locations/'.$this->loc('Jobsite'), ['name' => 'X', 'kind' => 'both'])->assertNotFound();

        $this->deleteJson("/api/v1/shipment-locations/$id")->assertOk();
        $this->assertNull(ShipmentLocation::find($id));
    }

    public function test_an_address_on_shipments_cannot_be_deleted_only_deactivated(): void
    {
        $this->admin();
        Shipment::create(['shipment_number' => Shipment::nextNumber(), 'status' => 'draft', 'pickup_location_id' => $this->loc('Vos - GR')]);

        $row = collect($this->getJson('/api/v1/shipment-locations')->json())->firstWhere('name', 'Vos - GR');
        $this->assertTrue($row['in_use']);
        $this->deleteJson('/api/v1/shipment-locations/'.$this->loc('Vos - GR'))->assertUnprocessable();
    }

    public function test_address_book_needs_settings_edit(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'viewer', 'is_active' => true]), ['*']);
        $this->getJson('/api/v1/shipment-locations')->assertForbidden();
        $this->postJson('/api/v1/shipment-locations', ['name' => 'X', 'kind' => 'both'])->assertForbidden();
    }
}
