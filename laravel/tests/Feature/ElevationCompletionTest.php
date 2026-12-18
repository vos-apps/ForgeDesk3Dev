<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\FdStageLog;
use App\Models\FdUser;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Models\FdWoStage;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Shipping\WorkOrderShipmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** An elevation is complete as soon as its last step is, so shipping isn't asked about finished work. */
class ElevationCompletionTest extends TestCase
{
    use RefreshDatabase;

    private FdWorkOrder $wo;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-14 17:00:00');
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true, 'name' => 'Office Person']), ['*']);
        $job = BusinessJob::create(['job_number' => '2002', 'job_name' => 'Annex', 'status' => 'active']);
        $this->wo = FdWorkOrder::create(['business_job_id' => $job->id, 'release_number' => 1, 'release_code' => '1A']);
    }

    /** @param array<string, string> $steps name => status */
    private function elevation(string $tag, array $steps): FdWoElevation
    {
        $e = FdWoElevation::create(['work_order_id' => $this->wo->id, 'elevation_tag' => $tag, 'quantity' => 1]);
        $i = 0;
        foreach ($steps as $name => $status) {
            FdWoStage::create(['work_order_id' => $this->wo->id, 'elevation_id' => $e->id, 'name' => $name, 'sort_order' => ++$i, 'status' => $status, 'blocks_next' => false]);
        }

        return $e;
    }

    private function stage(FdWoElevation $e, string $name): FdWoStage
    {
        return $e->stages()->where('name', $name)->firstOrFail();
    }

    private function shipment(): Shipment
    {
        return Shipment::where('work_order_id', $this->wo->id)->orderBy('id')->firstOrFail();
    }

    public function test_the_last_step_completes_the_elevation_with_its_date_and_credit(): void
    {
        $fab = FdUser::create(['name' => 'Sam Fab', 'active' => true]);
        $e = $this->elevation('E1', ['Cut' => 'in_progress', 'Assemble' => 'in_progress', 'Glaze' => 'not_required']);

        $this->patchJson('/api/v1/shop/stages/'.$this->stage($e, 'Cut')->id, ['fab_user_id' => $fab->id])->assertOk();
        $this->assertNull($e->fresh()->date_completed, 'a step is still open');

        Carbon::setTestNow('2026-12-15 02:30:00');   // 9:30 pm on the 14th at the shop
        $token = $this->patchJson('/api/v1/shop/stages/'.$this->stage($e, 'Assemble')->id, ['fab_user_id' => $fab->id])->assertOk()->json('undo_token');
        $this->assertSame('2026-12-14', $e->fresh()->date_completed->toDateString());
        $this->assertSame($fab->id, $e->fresh()->completed_by_id);

        // Undo on the tablet still takes the completion back with the step.
        $this->postJson('/api/v1/shop/undo', ['token' => $token])->assertOk();
        $this->assertNull($e->fresh()->date_completed);
    }

    public function test_held_steps_and_steps_that_were_never_needed_do_not_complete_it(): void
    {
        $held = $this->elevation('E1', ['Cut' => 'in_progress', 'Assemble' => 'on_hold']);
        $this->stage($held, 'Cut')->update(['status' => 'complete', 'completed_at' => now()]);
        $this->assertNull($held->fresh()->date_completed);

        $none = $this->elevation('E2', ['Cut' => 'pending']);
        $this->stage($none, 'Cut')->update(['status' => 'not_required']);
        $this->assertNull($none->fresh()->date_completed);
    }

    public function test_a_backdated_completion_keeps_its_date(): void
    {
        $e = $this->elevation('E1', ['Cut' => 'pending']);
        $this->patchJson("/api/v1/elevations/{$e->id}/complete-all-stages", ['completed_at' => '2026-12-07'])->assertOk()->assertJsonPath('date_completed', '2026-12-07');
        $this->assertSame('2026-12-07', $e->fresh()->date_completed->toDateString());
    }

    public function test_shipping_shows_the_open_steps_and_can_complete_finished_elevations(): void
    {
        $done = $this->elevation('E1', ['Cut' => 'complete', 'Assemble' => 'on_hold']);
        $open = $this->elevation('E2', ['Cut' => 'pending']);
        $s = $this->shipment();
        $s->update(['status' => 'pre_check_done']);

        $row = collect($this->getJson("/api/v1/shipments/{$s->id}")->assertOk()->json('elevations'))->firstWhere('id', $done->id);
        $this->assertSame([['name' => 'Assemble', 'status' => 'on_hold']], $row['open_steps']);

        $this->postJson("/api/v1/shipments/{$s->id}/ship", ['complete_elevation_ids' => [$done->id]])->assertOk();

        $this->assertSame('2026-12-14', $done->fresh()->date_completed->toDateString());
        $this->assertStringContainsString('by Office Person', FdStageLog::where('stage_id', $this->stage($done, 'Assemble')->id)->latest('id')->value('message'));
        $pivots = $s->elevations()->get()->keyBy('id');
        $this->assertFalse((bool) $pivots[$done->id]->pivot->partial);
        $this->assertTrue((bool) $pivots[$open->id]->pivot->partial);
        $next = Shipment::where('work_order_id', $this->wo->id)->where('id', '!=', $s->id)->sole();
        $this->assertSame([$open->id], $next->elevations()->pluck('fd_wo_elevations.id')->all());
    }

    public function test_completing_elevations_from_a_shipment_needs_work_order_access(): void
    {
        $role = Role::firstOrCreate(['name' => 'dispatcher'], ['display_name' => 'Dispatcher']);
        $role->permissions()->sync([Permission::firstOrCreate(['name' => 'shipments.manage'], ['display_name' => 'x'])->id]);
        $e = $this->elevation('E1', ['Cut' => 'pending']);
        $s = $this->shipment();
        $s->update(['status' => 'pre_check_done']);
        Sanctum::actingAs(User::factory()->create(['role' => 'dispatcher', 'is_active' => true]), ['*']);

        $this->postJson("/api/v1/shipments/{$s->id}/ship", ['complete_elevation_ids' => [$e->id]])->assertForbidden();
        $this->assertSame('pre_check_done', $s->fresh()->status);
        $this->assertNull($e->fresh()->date_completed);
        $this->postJson("/api/v1/shipments/{$s->id}/ship")->assertOk();
    }

    public function test_marking_it_complete_late_takes_the_automatic_partial_tag_off_again(): void
    {
        $a = $this->elevation('E1', ['Cut' => 'pending']);
        $b = $this->elevation('E2', ['Cut' => 'pending']);
        $s = $this->shipment();
        $s->update(['status' => 'shipped', 'shipped_at' => now(), 'ship_date' => '2026-12-14']);
        $s->update(['status' => 'awaiting_verification']);
        $next = Shipment::where('work_order_id', $this->wo->id)->where('id', '!=', $s->id)->sole();
        $partial = fn ($e) => (bool) $s->elevations()->find($e->id)->pivot->partial;
        $this->assertTrue($partial($a) && $partial($b));

        // Finished on the 7th, entered after the truck had left.
        $this->patchJson("/api/v1/elevations/{$a->id}", ['date_completed' => '2026-12-07'])->assertOk();
        $this->assertFalse($partial($a));
        $this->assertSame([$b->id], $next->elevations()->pluck('fd_wo_elevations.id')->all());

        // The same day as the truck could be before or after it: stays a question for verification.
        $this->patchJson("/api/v1/elevations/{$b->id}", ['date_completed' => '2026-12-14'])->assertOk();
        $this->assertTrue($partial($b));
        $this->assertTrue(collect($this->getJson("/api/v1/shipments/{$s->id}")->json('elevations'))->firstWhere('id', $b->id)['auto_partial']);

        $this->postJson("/api/v1/shipments/{$s->id}/verify", ['partial_elevation_ids' => [], 'delivered_elevation_ids' => [$b->id]])->assertOk();
        $this->assertFalse($partial($b));
        $this->assertSoftDeleted($next);
        $this->assertSame('delivered', app(WorkOrderShipmentService::class)->states([$b->id])[$b->id]['state']);
        $this->assertSame(1, Shipment::where('work_order_id', $this->wo->id)->count(), 'nothing is left to deliver');
    }

    public function test_a_partial_tag_someone_wrote_is_never_removed(): void
    {
        $e = $this->elevation('E1', ['Cut' => 'pending']);
        $s = $this->shipment();
        $s->elevations()->updateExistingPivot($e->id, ['partial' => true, 'partial_note' => 'Lowers only']);
        $s->update(['status' => 'shipped', 'shipped_at' => now()]);
        $s->update(['status' => 'awaiting_verification']);

        $e->update(['date_completed' => '2026-12-01']);
        $this->postJson("/api/v1/shipments/{$s->id}/verify", ['delivered_elevation_ids' => [$e->id]])->assertOk();

        $this->assertSame('Lowers only', $s->elevations()->find($e->id)->pivot->partial_note);
    }

    public function test_verifying_can_complete_what_was_fully_delivered(): void
    {
        $e = $this->elevation('E1', ['Assemble' => 'on_hold']);
        $s = $this->shipment();
        $s->update(['status' => 'shipped', 'shipped_at' => now()]);
        $s->update(['status' => 'awaiting_verification']);
        Carbon::setTestNow('2026-12-16 17:00:00');

        $this->postJson("/api/v1/shipments/{$s->id}/verify", ['delivered_elevation_ids' => [$e->id], 'complete_elevation_ids' => [$e->id]])->assertOk();

        $this->assertSame('2026-12-14', $e->fresh()->date_completed->toDateString(), 'complete as of the day it shipped');
        $this->assertFalse((bool) $s->elevations()->find($e->id)->pivot->partial);
    }
}
