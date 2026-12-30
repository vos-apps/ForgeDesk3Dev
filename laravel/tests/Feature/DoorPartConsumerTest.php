<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\DoorFrameConfiguration;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Models\InventoryTransaction;
use App\Models\JobReservation;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Configurator\ConfigurationReservationBridge;
use App\Services\InventoryDeductor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Finishing a door takes its reserved parts out of stock, once, and reopening it puts them back (dev item #81). */
class DoorPartConsumerTest extends TestCase
{
    use RefreshDatabase;

    private BusinessJob $job;

    private Product $hinge;

    private FdWorkOrder $workOrder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->job = BusinessJob::create(['job_number' => 'DP1', 'job_name' => 'DP', 'status' => 'active']);
        $this->hinge = Product::create(['sku' => 'P092-C2', 'part_number' => 'P092', 'finish' => 'C2', 'description' => 'Hinge',
            'supplier_id' => Supplier::create(['name' => 'S'])->id, 'unit_cost' => 1, 'quantity_on_hand' => 0, 'quantity_committed' => 0]);
        app(InventoryDeductor::class)->seed($this->hinge, 20);
        $this->workOrder = FdWorkOrder::create(['business_job_id' => $this->job->id, 'release_number' => 1]);
    }

    /** An opening with $qty hinges and a frame line and a door line. */
    private function opening(int $qty, bool $reserved = true): array
    {
        $config = DoorFrameConfiguration::create(['business_job_id' => $this->job->id, 'job_scope' => 'door_and_frame', 'status' => 'released', 'quantity' => 1]);
        $config->forceFill(['inventory_reserved' => $reserved])->save();
        $config->hardwareParts()->create(['part_label' => 'Hinge', 'product_id' => $this->hinge->id, 'quantity' => $qty, 'source_type' => 'item', 'is_auto_generated' => true]);
        app(ConfigurationReservationBridge::class)->syncJob($this->job);

        return array_map(fn ($tag) => FdWoElevation::create(['work_order_id' => $this->workOrder->id, 'elevation_tag' => $tag,
            'door_frame_configuration_id' => $config->id]), ['frame', 'door']);
    }

    private function assertStock(float $onHand, float $consumed): void
    {
        $this->assertEquals($onHand, $this->hinge->fresh()->quantity_on_hand);
        $this->assertEquals($consumed, JobReservation::where('business_job_id', $this->job->id)->first()->items()->first()->consumed_qty);
    }

    public function test_parts_come_out_once_with_the_last_line_and_go_back_when_reopened(): void
    {
        [$frame, $door] = $this->opening(3);
        $this->opening(4);

        $frame->update(['date_completed' => today()]);
        $this->assertStock(20, 0);

        $door->update(['date_completed' => today()]);
        $this->assertStock(17, 3);
        $this->assertSame('in_progress', JobReservation::first()->status);
        $door->update(['date_completed' => today()->subDay()]); // only a corrected date
        $this->assertStock(17, 3);

        $door->update(['date_completed' => null]);
        $this->assertStock(20, 0);
        $door->update(['date_completed' => today()]);
        $this->assertStock(17, 3);
        $this->assertSame(['fulfillment', 'return', 'fulfillment'], InventoryTransaction::where('product_id', $this->hinge->id)->orderBy('id')->pluck('type')->all());
    }

    public function test_doors_finished_before_this_are_never_counted(): void
    {
        [$frame, $door] = $this->opening(3);
        FdWoElevation::whereKey([$frame->id, $door->id])->update(['date_completed' => '2026-10-01']); // no event, as before
        [$frame2, $door2] = $this->opening(4);

        $frame2->update(['date_completed' => today()]);
        $door2->update(['date_completed' => today()]);

        $this->assertStock(16, 4);
    }

    public function test_unreserved_and_previously_delivered_doors_take_nothing(): void
    {
        $this->opening(1);
        foreach ([$this->opening(3, false), $this->opening(5)] as $i => $lines) {
            foreach ($lines as $line) {
                $line->update(['date_completed' => today()] + ($i ? ['previously_delivered_on' => '2026-09-01'] : []));
            }
        }

        $this->assertStock(20, 0);
    }

    public function test_a_completed_reservation_keeps_the_count_entered_for_it(): void
    {
        [$frame, $door] = $this->opening(3);
        JobReservation::where('business_job_id', $this->job->id)->update(['status' => 'fulfilled']);

        $frame->update(['date_completed' => today()]);
        $door->update(['date_completed' => today()]);

        $this->assertStock(20, 0);
    }

    public function test_a_failure_does_not_stop_the_line_from_completing(): void
    {
        [$frame, $door] = $this->opening(3);
        $this->mock(InventoryDeductor::class)->shouldReceive('adjust')->andThrow(new \RuntimeException('no'));

        $frame->update(['date_completed' => today()]);
        $door->update(['date_completed' => today()]);

        $this->assertNotNull($door->fresh()->date_completed);
        $this->assertStock(20, 0);
        $this->assertNull(DoorFrameConfiguration::first()->parts_consumed_at);
    }

    public function test_the_reservation_closes_with_the_jobs_last_door_and_opens_again(): void
    {
        [$frame, $door] = $this->opening(3);
        [$plainFrame, $plainDoor] = $this->opening(4, false);
        $reservation = JobReservation::where('business_job_id', $this->job->id)->first();
        foreach ([$frame, $door, $plainFrame] as $line) {
            $line->update(['date_completed' => today()]);
        }
        $this->assertSame('in_progress', $reservation->fresh()->status); // an unreserved door is still open

        $plainDoor->update(['date_completed' => today()]);
        $this->assertSame('fulfilled', $reservation->fresh()->status);
        $this->assertNotNull($reservation->fresh()->fulfilled_at);
        $this->assertStock(17, 3);

        $door->update(['date_completed' => null]);
        $this->assertSame('in_progress', $reservation->fresh()->status);
        $this->assertNull($reservation->fresh()->fulfilled_at);
        $this->assertStock(20, 0);
        $this->assertEquals(3, $this->hinge->fresh()->quantity_committed);
        $door->update(['date_completed' => today()]);
        $this->assertSame('fulfilled', $reservation->fresh()->status);
        $this->assertStock(17, 3);
    }

    public function test_unused_material_is_released_not_consumed_when_the_reservation_closes(): void
    {
        [$frame, $door] = $this->opening(3);
        $stile = Product::create(['sku' => 'E1-C2', 'part_number' => 'E1', 'finish' => 'C2', 'description' => 'Stile',
            'supplier_id' => Supplier::first()->id, 'unit_cost' => 1, 'quantity_on_hand' => 0, 'quantity_committed' => 0]);
        app(InventoryDeductor::class)->seed($stile, 5);
        $reservation = JobReservation::first();
        $reservation->items()->create(['product_id' => $stile->id, 'requested_qty' => 2, 'committed_qty' => 2, 'consumed_qty' => 0]);
        $this->assertEquals(2, $stile->fresh()->quantity_committed);

        $frame->update(['date_completed' => today()]);
        $door->update(['date_completed' => today()]);

        $this->assertSame('fulfilled', $reservation->fresh()->status);
        $this->assertEquals(5, $stile->fresh()->quantity_on_hand);
        $this->assertEquals(0, $stile->fresh()->quantity_committed);
    }

    public function test_a_door_added_after_closing_holds_its_parts_again(): void
    {
        foreach ($this->opening(3) as $line) {
            $line->update(['date_completed' => today()]);
        }
        $this->assertSame('fulfilled', JobReservation::first()->status);

        $this->opening(4);

        $this->assertSame('in_progress', JobReservation::first()->status);
        $this->assertStock(17, 3);
        $this->assertEquals(4, $this->hinge->fresh()->quantity_committed);
    }
}
