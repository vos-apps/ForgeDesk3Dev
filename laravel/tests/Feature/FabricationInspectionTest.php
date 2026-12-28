<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\ElevationInspectionSample;
use App\Models\FaiRequirement;
use App\Models\FdElevationType;
use App\Models\FdUser;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Models\FdWoStage;
use App\Models\InspectionCriterion;
use App\Models\QualityInspection;
use App\Models\Shipment;
use App\Models\ShipmentCriterion;
use App\Models\SystemNotification;
use App\Models\User;
use App\Services\KioskToken;
use App\Services\Quality\InspectionSampler;
use App\Services\Quality\QualityInspectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Fabrication inspections: the QC sample drawn at work order upload (hidden until the line is complete), the
 * shipping hold it puts on a load, inspections recorded on the kiosk, first article inspections per program per
 * job, and the compliance report.
 */
class FabricationInspectionTest extends TestCase
{
    use RefreshDatabase;

    private FdWorkOrder $wo;

    private FdUser $inspector;

    private FdUser $builder;

    protected function setUp(): void
    {
        parent::setUp();
        // Most tests here cover the optional shipping hold; shipping only tags pending QC by default.
        config(['quality.enforce_shipping' => true]);
        $job = BusinessJob::create(['job_number' => 'QC-1', 'job_name' => 'QC Job', 'status' => 'active', 'site_address' => '1 Main St']);
        $this->wo = FdWorkOrder::create(['business_job_id' => $job->id, 'release_number' => 1]);
        // Admin fab users see the QC step on picked lines; others are asked when they complete one.
        $this->inspector = FdUser::create(['name' => 'Ivy Inspector', 'initials' => 'II', 'role' => 'admin', 'active' => true]);
        $this->builder = FdUser::create(['name' => 'Bo Builder', 'initials' => 'BB', 'role' => 'admin', 'active' => true]);

        // A small, known check sheet in place of the seeded one.
        InspectionCriterion::query()->delete();
        InspectionCriterion::create(['kind' => 'elevation', 'section' => 'Dimensions', 'label' => 'Overall width', 'input_type' => 'measurement', 'unit' => 'in', 'tol_plus' => 0.0625, 'tol_minus' => 0.0625, 'sort_order' => 1]);
        InspectionCriterion::create(['kind' => 'elevation', 'section' => 'Assembly', 'label' => 'Joints sealed', 'input_type' => 'pass_fail', 'sort_order' => 2]);
        InspectionCriterion::create(['kind' => 'fai', 'section' => 'Dimensions', 'label' => 'Cut length', 'input_type' => 'measurement', 'unit' => 'in', 'tol_plus' => 0.0313, 'sort_order' => 1]);
        InspectionCriterion::create(['kind' => 'fai', 'section' => 'Machining', 'label' => 'Deburred', 'input_type' => 'pass_fail', 'sort_order' => 2]);
    }

    private function type(string $name, int $rate): FdElevationType
    {
        return FdElevationType::create(['name' => $name, 'sort_order' => 1, 'active' => true, 'inspection_rate' => $rate]);
    }

    private function line(FdElevationType $type, string $tag, array $attrs = []): FdWoElevation
    {
        return FdWoElevation::create($attrs + ['work_order_id' => $this->wo->id, 'elevation_type_id' => $type->id, 'elevation_tag' => $tag, 'quantity' => 1]);
    }

    /** A line of a 100% type, so it is always picked. */
    private function pickedLine(string $tag = 'A1', array $attrs = []): FdWoElevation
    {
        $type = FdElevationType::where('name', 'CW')->first() ?? $this->type('CW', 100);

        return $this->line($type, $tag, $attrs);
    }

    private function kiosk(FdUser $u): array
    {
        return ['X-Kiosk-Token' => KioskToken::issue($u)];
    }

    /** The kiosk's due list as the signed-in admin fab user sees it. */
    private function shopDue(?FdUser $as = null)
    {
        $as ??= $this->inspector;

        return $this->getJson("/api/v1/shop/quality-inspections/due?fab_user_id={$as->id}", $this->kiosk($as));
    }

    private function admin(string $role = 'admin'): User
    {
        $u = User::factory()->create(['role' => $role, 'is_active' => true]);
        Sanctum::actingAs($u, ['*']);

        return $u;
    }

    private function answers(string $width = '48 1/16', string $joints = 'pass', ?string $comment = null): string
    {
        $c = InspectionCriterion::where('kind', 'elevation')->orderBy('sort_order')->get();

        return json_encode([
            'c:'.$c[0]->id => ['nominal' => '48', 'measured' => $width, 'comment' => $comment],
            'c:'.$c[1]->id => ['result' => $joints, 'comment' => $comment],
        ]);
    }

    private function inspect(FdWoElevation $e, string $answers, ?FdUser $by = null)
    {
        $by ??= $this->inspector;

        return $this->post("/api/v1/shop/elevations/{$e->id}/qc-inspection", ['answers' => $answers, 'fab_user_id' => $by->id], $this->kiosk($by) + ['Accept' => 'application/json']);
    }

    private function onShipment(array $elevations, string $status = 'pre_check_done', array $partial = []): Shipment
    {
        $s = Shipment::create(['shipment_number' => Shipment::nextNumber(), 'status' => $status]);
        foreach ($elevations as $e) {
            $s->elevations()->attach($e->id, ['partial' => in_array($e->id, $partial, true)]);
        }

        return $s;
    }

    // ── Sampling ─────────────────────────────────────────────────────────────

    public function test_one_line_in_every_block_of_four_is_picked_at_25_percent(): void
    {
        $sf = $this->type('SF', 25);
        $lines = collect(range(1, 12))->map(fn ($n) => $this->line($sf, "S{$n}"));

        $samples = ElevationInspectionSample::whereIn('elevation_id', $lines->pluck('id'))->orderBy('id')->get();
        $this->assertCount(12, $samples);
        $this->assertSame(3, $samples->where('selected', true)->count());
        foreach ($samples->chunk(4) as $block) {
            $this->assertSame(1, $block->where('selected', true)->count(), 'exactly one per block of four');
        }
        $this->assertSame('required', $samples->firstWhere('selected', true)->status);
        $this->assertSame('not_selected', $samples->firstWhere('selected', false)->status);
        $this->assertSame(4, InspectionSampler::blockSize(25));
        $this->assertSame(1, InspectionSampler::blockSize(100));
    }

    public function test_curtain_wall_is_always_picked_and_a_zero_rate_type_is_never_drawn(): void
    {
        $a = $this->pickedLine('CW1');
        $b = $this->pickedLine('CW2');
        $none = $this->line($this->type('Misc', 0), 'M1');

        $this->assertTrue($a->inspectionSample->selected);
        $this->assertTrue($b->inspectionSample->selected);
        $this->assertNull($none->inspectionSample);
    }

    public function test_any_rate_comes_out_exact(): void
    {
        foreach ([75 => [4, 3], 60 => [5, 3], 40 => [5, 2], 10 => [10, 1]] as $rate => [$size, $picks]) {
            $type = $this->type("R{$rate}", $rate);
            $this->assertSame($size, InspectionSampler::blockSize($rate));
            $ids = collect(range(1, $size * 2))->map(fn ($n) => $this->line($type, "R{$rate}-{$n}")->id);
            $samples = ElevationInspectionSample::whereIn('elevation_id', $ids)->orderBy('id')->get();
            foreach ($samples->chunk($size) as $block) {
                $this->assertSame($picks, $block->where('selected', true)->count(), "{$rate}%");
            }
        }
    }

    public function test_an_admin_changes_the_rate_and_zero_turns_it_off(): void
    {
        $this->admin();
        $type = $this->type('CW', 100);
        $url = "/api/v1/elevation-types/{$type->id}";
        $picked = $this->line($type, 'P1');
        $failed = $this->line($type, 'P2');
        $failed->inspectionSample->update(['status' => 'failed']);
        $this->assertSame(1, collect($this->getJson('/api/v1/elevation-types')->assertOk()->json('elevation_types'))->firstWhere('id', $type->id)['pending_qc_picks']);
        $this->putJson($url, ['inspection_rate' => 101])->assertStatus(422);

        // Off: new lines are not drawn. Lines already picked stay due unless cleared as well.
        $this->putJson($url, ['inspection_rate' => 0])->assertOk()->assertJsonPath('elevation_type.inspection_rate', 0);
        $off = $this->line($type, 'OFF');
        $this->assertNull($off->inspectionSample);
        $this->assertSame('required', $picked->inspectionSample->fresh()->status);
        $this->putJson($url, ['inspection_rate' => 0, 'clear_qc_picks' => true])->assertOk()->assertJsonPath('cleared_qc_picks', 1);
        $this->assertSame('voided', $picked->inspectionSample->fresh()->status);
        $this->assertSame('failed', $failed->inspectionSample->fresh()->status);

        // Back on: the nightly catch-up leaves the line made while it was off alone.
        $this->travel(1)->hours();
        $this->putJson($url, ['inspection_rate' => 100])->assertOk();
        $this->artisan('quality:inspections-reconcile')->assertSuccessful();
        $this->assertNull($off->fresh()->inspectionSample);
        $this->travel(1)->hours();
        $this->assertTrue($this->line($type, 'ON')->inspectionSample->selected);
    }

    public function test_clearing_picks_needs_the_override_permission(): void
    {
        $e = $this->pickedLine();
        $role = \App\Models\Role::create(['name' => 'shop_setup', 'display_name' => 'Shop setup']);
        $role->permissions()->sync(\App\Models\Permission::whereIn('name', ['fabrication.view', 'fabrication.work-orders.view', 'fabrication.shop-setup.manage'])->pluck('id'));
        $this->admin('shop_setup');
        $url = "/api/v1/elevation-types/{$e->elevation_type_id}";
        $this->putJson($url, ['inspection_rate' => 0, 'clear_qc_picks' => true])->assertForbidden();
        $this->assertSame(100, FdElevationType::find($e->elevation_type_id)->inspection_rate);
        $this->putJson($url, ['inspection_rate' => 0])->assertOk();
        $this->assertSame('required', $e->inspectionSample->fresh()->status);
    }

    public function test_a_picked_line_is_due_once_complete_and_a_qc_step_for_admins_before(): void
    {
        $e = $this->pickedLine();
        $this->shopDue()->assertOk()->assertJsonCount(0, 'elevations')
            ->assertJsonPath('picked.0.elevation_id', $e->id)->assertJsonPath('picked.0.complete', false);

        $e->update(['date_completed' => now()->toDateString()]);
        $this->assertNotNull($e->inspectionSample->fresh()->revealed_at);
        $this->shopDue()->assertOk()
            ->assertJsonCount(1, 'elevations')->assertJsonPath('elevations.0.elevation_id', $e->id);
        $this->getJson("/api/v1/shop/elevations/{$e->id}/qc-checklist?fab_user_id={$this->inspector->id}", $this->kiosk($this->inspector))->assertOk()
            ->assertJsonPath('source', 'checklist')->assertJsonCount(2, 'items');
    }

    public function test_which_lines_were_picked_is_shown_to_admins_only_until_complete(): void
    {
        $e = $this->pickedLine('A7');
        $s = $this->onShipment([$e]);

        $manager = $this->admin('manager');
        $this->getJson('/api/v1/quality-inspections/due')->assertOk()->assertJsonPath('upcoming', null)->assertJsonCount(0, 'elevations');
        $this->getJson("/api/v1/work-orders/{$this->wo->id}")->assertOk()->assertJsonPath('elevations.0.qc_step', null);
        $held = $this->getJson("/api/v1/shipments/{$s->id}")->assertOk()->assertJsonPath('qc_hold', true)
            ->assertJsonPath('qc_blockers.0.hidden', true)->assertJsonPath('qc_blockers.0.elevation_id', null);
        $this->assertStringNotContainsString('A7', $held->json('qc_hold_reason'));
        $this->postJson("/api/v1/shipments/{$s->id}/ship")->assertStatus(422)->assertJsonPath('qc_blockers.0.hidden', true);

        $this->admin();
        $this->getJson('/api/v1/quality-inspections/due')->assertJsonCount(1, 'upcoming')->assertJsonPath('upcoming.0.elevation_id', $e->id);
        // The admin sees it as a QC step on the line.
        $this->getJson("/api/v1/work-orders/{$this->wo->id}")->assertJsonPath('elevations.0.qc_step.status', 'required');
        $this->getJson("/api/v1/shipments/{$s->id}")->assertJsonPath('qc_blockers.0.elevation_id', $e->id);

        // Once complete, everyone sees it (and the floor is prompted to inspect it).
        $e->update(['date_completed' => now()->toDateString()]);
        $this->admin('manager');
        $this->getJson("/api/v1/shipments/{$s->id}")->assertJsonPath('qc_blockers.0.elevation_id', $e->id);
        $this->getJson('/api/v1/quality-inspections/due')->assertJsonCount(1, 'elevations');
    }

    public function test_the_backfill_draws_lines_on_open_work_orders_only(): void
    {
        $cw = $this->type('CW', 0);   // rate off while the "existing" lines are made: they get no draw
        $open = $this->line($cw, 'OPEN');
        $done = $this->line($cw, 'DONE', ['date_completed' => now()->toDateString()]);
        $delivered = $this->line($cw, 'PREV', ['previously_delivered_on' => now()->toDateString()]);
        $shipped = $this->line($cw, 'SHIP', ['date_completed' => now()->toDateString()]);
        $this->onShipment([$shipped], 'delivered');
        $closedWo = FdWorkOrder::create(['business_job_id' => $this->wo->business_job_id, 'release_number' => 2, 'status' => 'complete']);
        $closed = FdWoElevation::create(['work_order_id' => $closedWo->id, 'elevation_type_id' => $cw->id, 'elevation_tag' => 'CLOSED', 'quantity' => 1]);
        $this->assertSame(0, ElevationInspectionSample::count());

        $cw->update(['inspection_rate' => 100]);
        $this->artisan('quality:inspections-backfill --dry-run')->expectsOutputToContain('2 line(s)')->assertSuccessful();
        $this->assertSame(0, ElevationInspectionSample::count());

        $this->artisan('quality:inspections-backfill')->assertSuccessful();
        $this->assertEqualsCanonicalizing([$open->id, $done->id], ElevationInspectionSample::pluck('elevation_id')->all());
        // Already complete: due straight away. Still open: hidden until it is complete.
        $this->assertNotNull($done->inspectionSample->revealed_at);
        $this->assertNull($open->inspectionSample->revealed_at);
        foreach ([$delivered, $shipped, $closed] as $skipped) {
            $this->assertNull($skipped->fresh()->inspectionSample);
        }

        // Re-running draws nothing new.
        $this->artisan('quality:inspections-backfill')->assertSuccessful();
        $this->assertSame(2, ElevationInspectionSample::count());
    }

    public function test_on_the_shop_floor_only_admins_see_which_lines_were_picked(): void
    {
        $worker = FdUser::create(['name' => 'Wes Worker', 'initials' => 'WW', 'role' => 'worker', 'active' => true]);
        $e = $this->pickedLine('A1', ['date_completed' => now()->toDateString()]);

        // Nobody signed in, or a regular fab user: no QC lines or steps.
        $this->getJson('/api/v1/shop/quality-inspections/due')->assertOk()->assertJsonCount(0, 'elevations')->assertJsonCount(0, 'picked')->assertJsonPath('qc_visible', false);
        $this->shopDue($worker)->assertJsonCount(0, 'elevations')->assertJsonCount(0, 'picked');
        $this->getJson("/api/v1/shop/quality-inspections/due?fab_user_id={$this->inspector->id}")->assertJsonCount(0, 'elevations');   // no PIN token

        // An admin fab user sees it.
        $this->shopDue()->assertJsonCount(1, 'elevations')->assertJsonCount(1, 'picked')->assertJsonPath('qc_visible', true);
        // A fab user who is asked to inspect it (the completion prompt) may record it.
        $this->inspect($e, $this->answers(), $worker)->assertCreated();
    }

    public function test_completing_a_picked_line_on_the_kiosk_asks_for_qc_first(): void
    {
        $worker = FdUser::create(['name' => 'Wes Worker', 'initials' => 'WW', 'role' => 'worker', 'active' => true]);
        $e = $this->pickedLine('A1');
        $first = FdWoStage::create(['elevation_id' => $e->id, 'name' => 'Assemble', 'status' => 'complete', 'sort_order' => 1]);
        $last = FdWoStage::create(['elevation_id' => $e->id, 'name' => 'Glaze', 'status' => 'in_progress', 'sort_order' => 2]);
        $other = $this->pickedLine('A2');
        $otherStage = FdWoStage::create(['elevation_id' => $other->id, 'name' => 'Glaze', 'status' => 'in_progress', 'sort_order' => 1]);
        FdWoStage::create(['elevation_id' => $other->id, 'name' => 'Pack', 'status' => 'pending', 'sort_order' => 2]);

        // Not the last step: no question.
        $this->patchJson("/api/v1/shop/stages/{$otherStage->id}", ['fab_user_id' => $worker->id], $this->kiosk($worker))->assertOk();

        // The last step of a picked line: inspect first.
        $this->patchJson("/api/v1/shop/stages/{$last->id}", ['fab_user_id' => $worker->id], $this->kiosk($worker))
            ->assertStatus(409)->assertJsonPath('code', 'qc_before_complete')->assertJsonPath('lines.0.elevation_id', $e->id);
        $this->assertSame('in_progress', $last->fresh()->status);

        // They inspect it before it is complete, then the step goes through without asking again.
        $this->inspect($e, $this->answers(), $worker)->assertCreated()->assertJsonPath('result', 'pass');
        $this->patchJson("/api/v1/shop/stages/{$last->id}", ['fab_user_id' => $worker->id], $this->kiosk($worker))->assertOk();
        $this->assertNotNull($e->fresh()->date_completed);
        $this->assertSame('passed', $e->inspectionSample->fresh()->status);

        // Completing without it: allowed with qc_ack; the inspection stays due.
        $b = $this->pickedLine('B1');
        $bStage = FdWoStage::create(['elevation_id' => $b->id, 'name' => 'Glaze', 'status' => 'pending', 'sort_order' => 1]);
        $this->patchJson("/api/v1/shop/elevations/{$b->id}/complete-stages", ['fab_user_id' => $worker->id], $this->kiosk($worker))->assertStatus(409);
        $this->patchJson("/api/v1/shop/elevations/{$b->id}/complete-stages", ['fab_user_id' => $worker->id, 'qc_ack' => true], $this->kiosk($worker))->assertOk();
        $this->assertSame('complete', $bStage->fresh()->status);
        $this->assertNotNull($b->fresh()->date_completed);
        $this->assertSame('required', $b->inspectionSample->fresh()->status);

        // An admin signed in by PIN sees the QC step, so is not asked.
        $c = $this->pickedLine('C1');
        $cStage = FdWoStage::create(['elevation_id' => $c->id, 'name' => 'Glaze', 'status' => 'in_progress', 'sort_order' => 1]);
        $this->patchJson("/api/v1/shop/stages/{$cStage->id}", ['fab_user_id' => $this->inspector->id], $this->kiosk($this->inspector))->assertOk();
    }

    public function test_completing_a_picked_line_in_the_office_asks_non_admins_first(): void
    {
        $e = $this->pickedLine('A1');
        $stage = FdWoStage::create(['elevation_id' => $e->id, 'name' => 'Glaze', 'status' => 'in_progress', 'sort_order' => 1]);

        $this->admin('manager');
        $this->patchJson("/api/v1/work-order-stages/{$stage->id}", ['status' => 'complete'])->assertStatus(409)->assertJsonPath('code', 'qc_before_complete');
        $this->patchJson("/api/v1/work-orders/{$this->wo->id}/stages/bulk-complete", [])->assertStatus(409);
        $this->patchJson("/api/v1/elevations/{$e->id}/complete-all-stages", [])->assertStatus(409);
        $this->assertNull($e->fresh()->date_completed);
        // The manager can inspect it before completing (reached from the prompt).
        $this->getJson("/api/v1/quality-inspections/elevations/{$e->id}/checklist")->assertOk();

        $this->admin();
        $this->patchJson("/api/v1/work-order-stages/{$stage->id}", ['status' => 'complete'])->assertOk();
        $this->assertNotNull($e->fresh()->date_completed);
    }

    public function test_by_default_shipping_only_tags_pending_qc(): void
    {
        config(['quality.enforce_shipping' => false]);
        $this->admin('manager');
        $done = $this->pickedLine('A1', ['date_completed' => now()->toDateString()]);
        $open = $this->pickedLine('A2');
        $s = $this->onShipment([$done, $open], 'pre_check_done', [$open->id]);
        $s->update(['ship_date' => now()->toDateString()]);

        $d = $this->getJson("/api/v1/shipments/{$s->id}")->assertOk()->assertJsonPath('qc_hold', false);
        $tags = collect($d->json('elevations'))->pluck('qc_pending', 'id');
        $this->assertSame('required', $tags[$done->id]);
        $this->assertNull($tags[$open->id]);   // not complete: not named to a non-admin
        $this->getJson('/api/v1/shipments/queue?from='.now()->startOfWeek()->toDateString())->assertOk()
            ->assertJsonPath('shipments.0.qc_pending', 1);

        $this->postJson("/api/v1/shipments/{$s->id}/ship")->assertOk();
    }

    public function test_deleting_a_line_voids_its_draw_but_keeps_the_record(): void
    {
        $e = $this->pickedLine();
        $sampleId = $e->inspectionSample->id;
        $e->delete();

        $sample = ElevationInspectionSample::find($sampleId);
        $this->assertSame('voided', $sample->status);
        $this->assertNull($sample->elevation_id);
        $this->assertStringContainsString('A1', $sample->elevation_label);
    }

    // ── Shipping hold ────────────────────────────────────────────────────────

    public function test_a_picked_line_holds_ship_and_pickup_until_it_passes(): void
    {
        $this->admin();
        $e = $this->pickedLine('A1', ['date_completed' => now()->toDateString()]);
        $s = $this->onShipment([$e]);

        $this->postJson("/api/v1/shipments/{$s->id}/ship")->assertStatus(422)->assertJsonPath('code', 'qc_hold')
            ->assertJsonPath('qc_blockers.0.elevation_id', $e->id);
        $this->postJson("/api/v1/shipments/{$s->id}/picked-up", ['picked_up_by' => 'Sam'])->assertStatus(422)->assertJsonPath('code', 'qc_hold');
        $this->getJson("/api/v1/shipments/{$s->id}")->assertOk()->assertJsonPath('qc_hold', true);
        $this->assertSame('pre_check_done', $s->fresh()->status);

        $this->inspect($e, $this->answers())->assertCreated()->assertJsonPath('result', 'pass');
        $this->getJson("/api/v1/shipments/{$s->id}")->assertJsonPath('qc_hold', false);
        $this->postJson("/api/v1/shipments/{$s->id}/ship")->assertOk();
        $this->assertSame('shipped', $s->fresh()->status);
    }

    public function test_a_partial_line_does_not_hold_the_load(): void
    {
        $this->admin();
        $e = $this->pickedLine();
        $s = $this->onShipment([$e], partial: [$e->id]);

        $this->postJson("/api/v1/shipments/{$s->id}/ship")->assertOk();
    }

    public function test_a_passing_pre_check_holds_a_qc_load_instead_of_shipping_it(): void
    {
        $this->admin();
        ShipmentCriterion::query()->delete();
        $check = ShipmentCriterion::create(['label' => 'Strapped', 'input_type' => 'pass_fail', 'every_shipment' => true, 'ask_pre' => true]);
        $e = $this->pickedLine('A1', ['date_completed' => now()->toDateString()]);
        $s = $this->onShipment([$e], 'draft');

        $this->post("/api/v1/shipments/{$s->id}/pre-inspection", ['answers' => json_encode([$check->itemId() => ['value' => 'pass']])], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('status', 'pre_check_done');
        $this->assertSame('pre_check_done', $s->fresh()->status);
        $this->assertTrue(SystemNotification::where('type', 'shipment_qc_hold')->exists());
    }

    public function test_only_an_admin_can_override_the_hold_and_it_needs_a_reason(): void
    {
        $e = $this->pickedLine('A1', ['date_completed' => now()->toDateString()]);
        $s = $this->onShipment([$e]);
        $sample = $e->inspectionSample;

        $this->admin('manager');
        $this->postJson("/api/v1/quality-inspections/samples/{$sample->id}/override", ['reason' => 'Customer pickup'])->assertForbidden();

        $admin = $this->admin();
        $this->postJson("/api/v1/quality-inspections/samples/{$sample->id}/override", ['reason' => 'x'])->assertStatus(422);
        $this->postJson("/api/v1/quality-inspections/samples/{$sample->id}/override", ['reason' => 'GC needs it today, inspected on site'])->assertOk()
            ->assertJsonPath('status', 'overridden');
        $this->assertSame($admin->id, $sample->fresh()->override_by_user_id);
        $this->postJson("/api/v1/shipments/{$s->id}/ship")->assertOk();

        $report = $this->getJson('/api/v1/quality-inspections/compliance')->assertOk();
        $report->assertJsonCount(1, 'overrides')->assertJsonPath('shipped_without_pass.0.breach', false);
    }

    public function test_the_hold_can_be_switched_off(): void
    {
        config(['quality.enforce_shipping' => false]);
        $this->admin();
        $e = $this->pickedLine('A1', ['date_completed' => now()->toDateString()]);

        $this->postJson('/api/v1/shipments/'.$this->onShipment([$e])->id.'/ship')->assertOk();
        $this->getJson('/api/v1/quality-inspections/compliance')->assertJsonPath('shipped_without_pass.0.breach', true);
    }

    // ── Recording ────────────────────────────────────────────────────────────

    public function test_recording_needs_the_pin_and_every_item(): void
    {
        $e = $this->pickedLine('A1', ['date_completed' => now()->toDateString()]);

        $this->post("/api/v1/shop/elevations/{$e->id}/qc-inspection", ['answers' => $this->answers(), 'fab_user_id' => $this->inspector->id], ['Accept' => 'application/json'])
            ->assertStatus(401);
        $c = InspectionCriterion::where('kind', 'elevation')->orderBy('sort_order')->first();
        $this->inspect($e, json_encode(['c:'.$c->id => ['nominal' => '48', 'measured' => '48']]))->assertStatus(422);
        $this->inspect($e, $this->answers(joints: 'fail'))->assertStatus(422);   // a fail needs a comment
        $this->assertSame(0, QualityInspection::count());
    }

    public function test_a_failed_inspection_keeps_the_hold_and_a_re_inspection_supersedes_it(): void
    {
        $this->admin();
        $e = $this->pickedLine('A1', ['date_completed' => now()->toDateString()]);
        $s = $this->onShipment([$e]);

        // 1/8" over on a ±1/16" tolerance.
        $failed = $this->inspect($e, $this->answers('48 1/8', 'pass', 'Frame racked'))->assertCreated()->assertJsonPath('result', 'fail')->json('id');
        $this->assertSame('failed', $e->inspectionSample->fresh()->status);
        $this->assertTrue(SystemNotification::where('type', 'quality_inspection_failed')->exists());
        $this->postJson("/api/v1/shipments/{$s->id}/ship")->assertStatus(422);

        $passed = $this->inspect($e, $this->answers())->assertCreated()->json('id');
        $this->assertSame($failed, QualityInspection::find($passed)->supersedes_id);
        $this->assertSame('passed', $e->inspectionSample->fresh()->status);
        $this->getJson("/api/v1/quality-inspections/{$failed}")->assertOk()->assertJsonPath('superseded_by_id', $passed)
            ->assertJsonPath('items.0.measured', 48.125)->assertJsonPath('items.0.result', 'fail');

        // A failure can raise a quality report for review.
        $qr = $this->postJson("/api/v1/quality-inspections/{$failed}/quality-report")->assertCreated()->json('quality_report_id');
        $this->assertSame($qr, QualityInspection::find($failed)->quality_report_id);
    }

    public function test_a_submitted_inspection_cannot_be_changed(): void
    {
        $e = $this->pickedLine('A1', ['date_completed' => now()->toDateString()]);
        $id = $this->inspect($e, $this->answers())->assertCreated()->json('id');

        $this->expectException(\RuntimeException::class);
        QualityInspection::find($id)->update(['result' => 'fail']);
    }

    public function test_an_inspector_who_worked_on_the_line_is_flagged(): void
    {
        $e = $this->pickedLine('A1', ['date_completed' => now()->toDateString()]);
        FdWoStage::create(['work_order_id' => $this->wo->id, 'elevation_id' => $e->id, 'name' => 'Assemble', 'sort_order' => 1, 'status' => 'complete', 'completed_by_id' => $this->builder->id]);

        $this->getJson("/api/v1/shop/elevations/{$e->id}/qc-self-check?fab_user_id={$this->builder->id}", $this->kiosk($this->builder))->assertJsonPath('worked_on', true);
        $this->inspect($e, $this->answers(), $this->builder)->assertCreated()->assertJsonPath('self_inspected', true);
        $this->admin();
        $this->getJson('/api/v1/quality-inspections/compliance')->assertJsonPath('inspections.self_inspected', 1);
    }

    public function test_tolerance_and_shop_fractions(): void
    {
        $svc = app(QualityInspectionService::class);
        $this->assertTrue($svc->withinTolerance(48, 48.0625, 0.0625, 0.0625));
        $this->assertFalse($svc->withinTolerance(48, 48.07, 0.0625, 0.0625));
        $this->assertTrue($svc->withinTolerance(48, 47.97, 0.0625, null));   // minus defaults to plus
        $this->assertFalse($svc->withinTolerance(10, 9.99, 0.05, 0));
    }

    // ── First article ────────────────────────────────────────────────────────

    public function test_a_program_needs_a_first_article_once_per_job(): void
    {
        $this->admin();
        $type = $this->type('SF', 0);
        $a = $this->line($type, 'A');
        $b = $this->line($type, 'B');
        $otherJob = BusinessJob::create(['job_number' => 'QC-2', 'job_name' => 'Other', 'status' => 'active']);
        $c = FdWoElevation::create(['work_order_id' => FdWorkOrder::create(['business_job_id' => $otherJob->id, 'release_number' => 1])->id,
            'elevation_type_id' => $type->id, 'elevation_tag' => 'C', 'quantity' => 1]);

        $this->postJson("/api/v1/elevations/{$a->id}/programs", ['program_number' => ' sf-head 1 ', 'revision' => 'b'])->assertCreated()
            ->assertJsonPath('0.label', 'SF-HEAD 1 rev B')->assertJsonPath('0.fai_status', 'required');
        $this->postJson("/api/v1/elevations/{$b->id}/programs", ['program_number' => 'SF-HEAD 1', 'revision' => 'B'])->assertCreated();
        $this->assertSame(1, FaiRequirement::count(), 'same program on the same job: one first article');
        $this->postJson("/api/v1/elevations/{$c->id}/programs", ['program_number' => 'SF-HEAD 1', 'revision' => 'B'])->assertCreated();
        $this->assertSame(2, FaiRequirement::count(), 'a new job runs it first again');

        $req = FaiRequirement::where('business_job_id', $this->wo->business_job_id)->first();
        $this->getJson('/api/v1/shop/quality-inspections/due')->assertJsonCount(2, 'fai');   // first articles: every fab user
        $c1 = InspectionCriterion::where('kind', 'fai')->orderBy('sort_order')->get();
        $answers = json_encode(['c:'.$c1[0]->id => ['nominal' => '96', 'measured' => '96 1/32'], 'c:'.$c1[1]->id => ['result' => 'pass']]);
        $this->post("/api/v1/shop/fai/{$req->id}/inspection", ['answers' => $answers, 'fab_user_id' => $this->inspector->id, 'part' => 'Head', 'operator' => 'Bo'],
            $this->kiosk($this->inspector) + ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('result', 'pass');
        $this->assertSame('passed', $req->fresh()->status);
        $this->getJson("/api/v1/elevations/{$b->id}/programs")->assertJsonPath('0.fai_status', 'passed');

        // The other job's first article can be waived with a reason.
        $other = FaiRequirement::where('business_job_id', $otherJob->id)->first();
        $this->postJson("/api/v1/quality-inspections/fai/{$other->id}/waive", ['reason' => 'Same setup verified this morning'])->assertOk()->assertJsonPath('status', 'waived');

        $fai = $this->getJson('/api/v1/quality-inspections/compliance')->assertOk()->json('fai.totals');
        $this->assertSame(['opened' => 2, 'passed' => 1, 'waived' => 1, 'open' => 0, 'ran_before_fai' => 0, 'first_pass_yield' => 100], $fai);
    }

    public function test_production_before_the_first_article_passes_is_reported(): void
    {
        $this->admin();
        $a = $this->line($this->type('SF', 0), 'A');
        FdWoStage::create(['work_order_id' => $this->wo->id, 'elevation_id' => $a->id, 'name' => 'CNC', 'sort_order' => 2, 'status' => 'complete', 'completed_at' => now()]);
        $this->postJson("/api/v1/elevations/{$a->id}/programs", ['program_number' => 'P100'])->assertCreated();

        $this->getJson('/api/v1/quality-inspections/compliance')->assertJsonPath('fai.totals.ran_before_fai', 1)
            ->assertJsonPath('fai.rows.0.ran_before_fai', true);
    }

    public function test_removing_a_mistaken_program_drops_its_untouched_first_article(): void
    {
        $this->admin();
        $a = $this->line($this->type('SF', 0), 'A');
        $id = $this->postJson("/api/v1/elevations/{$a->id}/programs", ['program_number' => 'OOPS'])->assertCreated()->json('0.id');
        $this->deleteJson("/api/v1/elevations/{$a->id}/programs/{$id}")->assertOk()->assertJsonCount(0);
        $this->assertSame(0, FaiRequirement::count());
    }

    // ── Reporting ────────────────────────────────────────────────────────────

    public function test_compliance_counts_and_exports(): void
    {
        $this->admin();
        $sf = $this->type('SF', 25);
        foreach (range(1, 8) as $n) {
            $this->line($sf, "S{$n}");
        }
        $cw = $this->pickedLine('CW1', ['date_completed' => now()->toDateString()]);
        $this->inspect($cw, $this->answers())->assertCreated();

        $res = $this->getJson('/api/v1/quality-inspections/compliance')->assertOk();
        $byType = collect($res->json('sampling.by_type'))->keyBy('type');
        $this->assertSame(['drawn' => 8, 'selected' => 2, 'selected_pct' => 25], collect($byType['SF'])->only(['drawn', 'selected', 'selected_pct'])->all());
        $this->assertSame(1, $byType['CW']['passed']);
        $this->assertSame(1, $byType['CW']['passed_first_time']);

        $this->get('/api/v1/quality-inspections/export/csv')->assertOk();
        $this->get('/api/v1/quality-inspections/export/audit-pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/api/v1/quality-inspections/blank-sheet/fai')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/api/v1/quality-inspections/blank-sheet/elevation')->assertOk();
        $this->getJson('/api/v1/quality-inspections?kind=elevation')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/quality-inspections/due')->assertOk()->assertJsonPath('enforced', true);
    }

    public function test_office_staff_can_view_but_not_record(): void
    {
        $e = $this->pickedLine('A1', ['date_completed' => now()->toDateString()]);
        $this->admin('office_staff');
        $this->getJson('/api/v1/quality-inspections/due')->assertOk();
        $this->post("/api/v1/quality-inspections/elevations/{$e->id}", ['answers' => $this->answers()], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_the_check_sheet_editor_retires_lines_instead_of_deleting(): void
    {
        $this->admin();
        $id = $this->postJson('/api/v1/quality-inspections/criteria', ['kind' => 'elevation', 'label' => 'Glass clean', 'input_type' => 'pass_fail'])->assertCreated()->json('id');
        $this->putJson("/api/v1/quality-inspections/criteria/{$id}", ['critical' => true, 'elevation_type_ids' => []])->assertOk()->assertJsonPath('critical', true)->assertJsonPath('elevation_type_ids', null);
        $this->deleteJson("/api/v1/quality-inspections/criteria/{$id}")->assertOk();
        $this->assertFalse(InspectionCriterion::find($id)->is_active);
    }

    // ── Review fixes ─────────────────────────────────────────────────────────

    /** A picked line with one open step, so completing the step completes the line. */
    private function almostDone(string $tag = 'A1'): array
    {
        $e = $this->pickedLine($tag);
        $stage = FdWoStage::create(['work_order_id' => $this->wo->id, 'elevation_id' => $e->id, 'name' => 'Assemble', 'sort_order' => 1, 'status' => 'in_progress']);

        return [$e, $stage];
    }

    public function test_a_two_digit_fraction_is_not_read_as_a_mixed_number(): void
    {
        $e = $this->pickedLine();
        $answers = json_decode($this->answers(), true);
        $key = array_key_first($answers);
        $answers[$key] = ['nominal' => '13/16', 'measured' => '0.8125'];
        $this->inspect($e, json_encode($answers))->assertCreated()->assertJsonPath('result', 'pass');
        $this->assertEquals(0.8125, QualityInspection::first()->items->firstWhere('input_type', 'measurement')->nominal);
    }

    public function test_an_all_na_or_empty_sheet_is_not_a_pass(): void
    {
        $e = $this->pickedLine();
        $na = json_encode(array_map(fn () => ['result' => 'na'], json_decode($this->answers(), true)));
        $this->inspect($e, $na)->assertStatus(422);
        InspectionCriterion::query()->delete();
        $this->inspect($e, '{"x":{}}')->assertStatus(422);
        $this->assertSame('required', $e->inspectionSample->fresh()->status);
        // A refused submission does not give the pick away either.
        $this->assertNull($e->inspectionSample->fresh()->revealed_at);
    }

    public function test_the_check_sheet_does_not_give_away_an_unfinished_pick(): void
    {
        [$e, $stage] = $this->almostDone();
        $worker = FdUser::create(['name' => 'Wes Worker', 'initials' => 'WW', 'role' => 'worker', 'active' => true]);
        $url = "/api/v1/shop/elevations/{$e->id}/qc-checklist?fab_user_id={$worker->id}";
        $plain = $this->line($this->type('Misc', 0), 'M1');

        $this->getJson($url)->assertStatus(401);
        $picked = $this->getJson($url, $this->kiosk($worker))->assertStatus(422)->json();
        $this->assertSame($picked, $this->getJson("/api/v1/shop/elevations/{$plain->id}/qc-checklist?fab_user_id={$worker->id}", $this->kiosk($worker))->assertStatus(422)->json());
        $this->inspect($e, $this->answers(), $worker)->assertStatus(422);

        // Asked on completing it: now they may, and it counts as inspecting their own work.
        $this->patchJson("/api/v1/shop/stages/{$stage->id}", ['fab_user_id' => $worker->id])->assertStatus(409);
        $this->getJson($url, $this->kiosk($worker))->assertOk();
        $this->getJson("/api/v1/shop/elevations/{$e->id}/qc-self-check?fab_user_id={$worker->id}", $this->kiosk($worker))->assertJsonPath('worked_on', true);
        $this->inspect($e, $this->answers(), $worker)->assertCreated()->assertJsonPath('self_inspected', true);
    }

    public function test_reopening_a_line_hides_its_pick_again(): void
    {
        [$e, $stage] = $this->almostDone();
        $undo = $this->patchJson("/api/v1/shop/stages/{$stage->id}", ['qc_ack' => true])->assertOk()->json('undo_token');
        $this->assertNotNull($e->inspectionSample->fresh()->revealed_at);
        $this->postJson('/api/v1/shop/undo', ['token' => $undo])->assertOk();
        $this->assertNull($e->fresh()->date_completed);
        $this->assertNull($e->inspectionSample->fresh()->revealed_at);

        $e->fresh()->update(['date_completed' => now()->toDateString()]);
        $this->assertNotNull($e->inspectionSample->fresh()->revealed_at);
        $e->fresh()->update(['date_completed' => null]);
        $this->assertNull($e->inspectionSample->fresh()->revealed_at);
    }

    public function test_a_previously_delivered_line_owes_no_qc(): void
    {
        $e = $this->pickedLine();
        $svc = app(\App\Services\Shipping\WorkOrderShipmentService::class);
        $this->assertNull($svc->markPreviouslyDelivered([$e->id], true, now()->toDateString(), null, null));
        $this->assertSame('voided', $e->inspectionSample->fresh()->status);
        $this->assertNull($svc->markPreviouslyDelivered([$e->id], false, null, null, null));
        $this->assertSame('required', $e->inspectionSample->fresh()->status);
    }

    public function test_completing_from_a_shipment_asks_for_qc_first(): void
    {
        config(['quality.enforce_shipping' => false]);
        $e = $this->pickedLine();
        $s = $this->onShipment([$e]);
        $manager = $this->admin('manager');
        if (! $manager->hasPermission('fabrication.work-orders.edit')) {
            $manager->update(['role' => 'admin']);
            $this->markTestSkipped('The manager role cannot complete work order lines.');
        }
        $this->postJson("/api/v1/shipments/{$s->id}/ship", ['complete_elevation_ids' => [$e->id]])
            ->assertStatus(409)->assertJsonPath('code', 'qc_before_complete');
        $this->assertSame('pre_check_done', $s->fresh()->status);
        $this->postJson("/api/v1/shipments/{$s->id}/ship", ['complete_elevation_ids' => [$e->id], 'qc_ack' => true])->assertOk();
        $this->assertNotNull($e->fresh()->date_completed);
    }

    public function test_the_audit_lists_lines_inspected_or_released_only_after_shipping(): void
    {
        $lines = collect(['LATE', 'INTIME', 'RELLATE', 'RELOK', 'NONE', 'CLEARED'])->mapWithKeys(fn ($t) => [$t => $this->pickedLine($t)]);
        $this->inspect($lines['INTIME'], $this->answers())->assertCreated();
        $admin = $this->admin();
        $release = fn ($e) => $this->postJson("/api/v1/quality-inspections/samples/{$e->inspectionSample->id}/override", ['reason' => 'Customer waiting'])->assertOk();
        $release($lines['RELOK']);

        $this->travel(1)->hours();
        $this->onShipment($lines->values()->all(), 'shipped')->update(['shipped_at' => now()]);
        $this->travel(1)->hours();
        $this->inspect($lines['LATE'], $this->answers())->assertCreated();
        $release($lines['RELLATE']);
        $lines['CLEARED']->inspectionSample->update(['status' => 'voided']);

        $rows = collect($this->getJson('/api/v1/quality-inspections/compliance')->assertOk()->json('shipped_without_pass'))
            ->mapWithKeys(fn ($r) => [\Illuminate\Support\Str::afterLast($r['elevation_label'], ' ') => [$r['outcome'], $r['breach']]]);
        $this->assertEqualsCanonicalizing([
            'LATE' => ['Inspected after shipping', true], 'RELLATE' => ['Overridden after shipping', true],
            'RELOK' => ['Overridden', false], 'NONE' => ['Not inspected', true], 'CLEARED' => ['Cleared after shipping', true],
        ], $rows->all());
        $this->assertArrayNotHasKey('INTIME', $rows->all());
    }

    public function test_pages_that_complete_lines_load_the_qc_dialog(): void
    {
        $this->admin();
        foreach (['/fabrication/programming-queue', '/fabrication/quality'] as $page) {
            $this->get($page)->assertOk()->assertSee('QcForm', false);
        }
        $this->get('/fabrication/programming-queue')->assertSee('QcGuard', false);
    }
}
