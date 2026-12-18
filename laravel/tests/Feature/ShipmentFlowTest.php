<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\FdElevationType;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Models\Shipment;
use App\Models\ShipmentCheckItem;
use App\Models\ShipmentCriterion;
use App\Models\ShipmentType;
use App\Models\User;
use App\Services\Shipping\ShipmentInspectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShipmentFlowTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $u = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Sanctum::actingAs($u, ['*']);

        return $u;
    }

    private function wo(string $jobNumber = '2001'): FdWorkOrder
    {
        $job = BusinessJob::create(['job_number' => $jobNumber, 'job_name' => 'Job '.$jobNumber, 'status' => 'active', 'site_address' => '1 Main St']);

        return FdWorkOrder::create(['business_job_id' => $job->id, 'release_number' => 1]);
    }

    private function elev(FdWorkOrder $wo, string $tag, ?FdElevationType $type = null): FdWoElevation
    {
        // Finished in the shop: an elevation the work order doesn't have complete leaves partial (see the shipping tests).
        return FdWoElevation::create(['work_order_id' => $wo->id, 'elevation_tag' => $tag, 'quantity' => 2, 'elevation_type_id' => $type?->id, 'date_completed' => '2026-12-01']);
    }

    // ---- tagged criteria ----

    /** Labels of the questions a shipment is asked before shipping. */
    private function asked(Shipment $s, string $phase = 'pre'): array
    {
        return app(ShipmentInspectionService::class)->items($s->fresh(), $phase)->pluck('label')->values()->all();
    }

    private function criterion(string $label, array $tags = []): ShipmentCriterion
    {
        return ShipmentCriterion::create($tags + ['label' => $label, 'input_type' => 'pass_fail'])->fresh();
    }

    private function onShipment(array $loads, array $elevations): Shipment
    {
        $s = Shipment::create(['shipment_number' => Shipment::nextNumber(), 'status' => 'draft']);
        foreach ($loads as $type) {
            $s->loads()->create(['shipment_type_id' => $type->id]);
        }
        $s->elevations()->attach(collect($elevations)->pluck('id')->all());

        return $s;
    }

    public function test_criteria_follow_elevation_type_and_build_load_category_or_every_shipment(): void
    {
        ShipmentCriterion::query()->delete();
        $cw = FdElevationType::create(['name' => 'CW test', 'sort_order' => 1]);
        $sf = FdElevationType::create(['name' => 'SF test', 'sort_order' => 2]);
        $glass = ShipmentType::create(['name' => 'Glass test']);
        $this->criterion('Everywhere', ['every_shipment' => true]);
        $this->criterion('CW kitted', ['elevation_tags' => [['type_id' => $cw->id, 'build' => 'kit']]]);
        $this->criterion('SF either', ['elevation_tags' => [['type_id' => $sf->id, 'build' => 'assemble'], ['type_id' => $sf->id, 'build' => 'kit']]]);
        $this->criterion('Any assembled', ['elevation_tags' => [['type_id' => null, 'build' => 'assemble']]]);
        $this->criterion('Glass load', ['load_type_ids' => [$glass->id]]);
        $this->criterion('Untagged');
        $this->criterion('Switched off', ['every_shipment' => true, 'is_active' => false]);

        $wo = $this->wo();
        $assembledCw = $this->elev($wo, 'A', $cw);
        $kittedSf = $this->elev($wo, 'B', $sf);
        $kittedSf->update(['scope' => 'kit']);

        // Type and build must fit the same elevation: an assembled CW plus a kitted SF is not a kitted CW.
        $this->assertSame(['Everywhere', 'SF either', 'Any assembled'], $this->asked($this->onShipment([], [$assembledCw, $kittedSf])));
        $kittedCw = $this->elev($wo, 'C', $cw);
        $kittedCw->update(['scope' => 'kit']);
        $this->assertSame(['Everywhere', 'CW kitted', 'Glass load'], $this->asked($this->onShipment([$glass], [$kittedCw])));
        $this->assertSame(['Everywhere'], $this->asked($this->onShipment([], [])));
    }

    public function test_a_criterion_matching_several_tags_is_asked_once(): void
    {
        ShipmentCriterion::query()->delete();
        [$metal, $doors] = [ShipmentType::create(['name' => 'Metal test']), ShipmentType::create(['name' => 'Doors test'])];
        $door = FdElevationType::create(['name' => 'Door test', 'sort_order' => 1]);
        $this->criterion('No damage', ['load_type_ids' => [$metal->id, $doors->id], 'elevation_tags' => [['type_id' => $door->id, 'build' => 'assemble']], 'ask_post' => false]);
        $wo = $this->wo();
        $s = $this->onShipment([$metal, $doors], [$this->elev($wo, 'D1', $door), $this->elev($wo, 'D2', $door)]);

        $this->assertSame(['No damage'], $this->asked($s));
        $this->assertSame([], $this->asked($s, 'post'));
        $this->assertSame([], app(ShipmentInspectionService::class)->checklist($s, 'post'));
    }

    public function test_criteria_tags_are_validated_and_saved_through_the_api(): void
    {
        $this->admin();
        $type = FdElevationType::create(['name' => 'CW test', 'sort_order' => 1]);
        $tag = ['type_id' => $type->id, 'build' => 'kit'];
        $id = $this->postJson('/api/v1/shipment-criteria', ['label' => 'Parts bagged', 'input_type' => 'pass_fail', 'elevation_tags' => [$tag, $tag]])
            ->assertCreated()->assertJsonCount(1, 'elevation_tags')->json('id');
        $this->putJson("/api/v1/shipment-criteria/{$id}", ['elevation_tags' => [['type_id' => $type->id, 'build' => 'welded']]])->assertStatus(422);
        $this->putJson("/api/v1/shipment-criteria/{$id}", ['load_type_ids' => [999999]])->assertStatus(422);
        $this->putJson("/api/v1/shipment-criteria/{$id}", ['ask_pre' => false, 'ask_post' => false])->assertStatus(422);
        $this->putJson("/api/v1/shipment-criteria/{$id}", ['elevation_tags' => []])->assertOk()->assertJsonCount(0, 'elevation_tags');
        $this->getJson('/api/v1/shipment-criteria/tag-options')->assertOk()->assertJsonFragment(['name' => 'CW test']);
        $this->deleteJson("/api/v1/shipment-criteria/{$id}")->assertOk();
    }

    public function test_deleting_a_category_removes_its_tag(): void
    {
        $this->admin();
        [$a, $b] = [ShipmentType::create(['name' => 'Louvers']), ShipmentType::create(['name' => 'Panels'])];
        $c = $this->criterion('Straight', ['load_type_ids' => [$a->id, $b->id]]);
        $this->deleteJson("/api/v1/shipment-types/{$a->id}")->assertOk();
        $this->assertSame([$b->id], $c->fresh()->load_type_ids);
    }

    public function test_answers_keyed_by_retired_checklist_ids_still_apply(): void
    {
        ShipmentCriterion::query()->delete();
        [$metal, $doors] = [ShipmentType::create(['name' => 'Metal test']), ShipmentType::create(['name' => 'Doors test'])];
        $shared = $this->criterion('No damage', ['load_type_ids' => [$metal->id, $doors->id]]);
        // The two per-category rows a phone saw before they became one criterion.
        $old = collect([$metal, $doors])->map(fn ($t) => $t->items()->create(['criterion_id' => $shared->id, 'phase' => 'pre', 'label' => 'No damage', 'input_type' => 'pass_fail'])->id);
        $s = $this->onShipment([$metal, $doors], []);

        $inspection = app(ShipmentInspectionService::class)->record($s, 'pre', [
            $old[0] => ['value' => 'pass', 'comment' => 'metal fine'],
            $old[1] => ['value' => 'fail', 'comment' => 'door dented'],
        ], [], ['source' => 'field_app', 'external' => 'Crew']);

        $item = $inspection->items()->sole();
        $this->assertSame('fail', $item->value);
        $this->assertStringContainsString('metal fine', $item->comment);
        $this->assertStringContainsString('door dented', $item->comment);
        $this->assertNull($item->type_name);
    }

    public function test_migration_carries_category_checklists_over_as_load_tags(): void
    {
        $migration = require database_path('migrations/2026_12_01_000007_flatten_shipment_criteria.php');
        $migration->down();
        DB::table('shipment_check_items')->delete();
        DB::table('shipment_criteria')->delete();

        [$a, $b] = [ShipmentType::create(['name' => 'A test']), ShipmentType::create(['name' => 'B test'])];
        $insert = fn (string $label) => DB::table('shipment_criteria')->insertGetId(['label' => $label, 'input_type' => 'pass_fail']);
        $same = $insert('Same both phases');
        $split = $insert('Differs by phase');
        $unused = $insert('Never attached');
        $row = fn (int $c, ShipmentType $t, string $phase, array $x = []) => ShipmentCheckItem::create($x + ['criterion_id' => $c, 'shipment_type_id' => $t->id, 'phase' => $phase, 'label' => 'x', 'input_type' => 'pass_fail'])->id;
        $row($same, $a, 'pre');
        $row($same, $a, 'post');
        $row($split, $a, 'pre', ['critical' => false]);
        $row($split, $b, 'pre', ['critical' => true]);
        $postRow = $row($split, $b, 'post');

        $migration->up();

        $one = ShipmentCriterion::find($same);
        $this->assertSame([[$a->id], true, true], [$one->load_type_ids, $one->ask_pre, $one->ask_post]);
        $pre = ShipmentCriterion::find($split);
        $this->assertSame([[$a->id, $b->id], true, false, true], [$pre->load_type_ids, $pre->ask_pre, $pre->ask_post, $pre->critical]);
        $post = ShipmentCriterion::where('label', 'Differs by phase')->where('id', '!=', $split)->sole();
        $this->assertSame([[$b->id], false, true, false], [$post->load_type_ids, $post->ask_pre, $post->ask_post, $post->critical]);
        $this->assertSame($post->id, (int) ShipmentCheckItem::find($postRow)->criterion_id);
        $this->assertNull(ShipmentCriterion::find($unused)->load_type_ids);
    }

    // ---- auto draft ----

    public function test_work_order_gets_a_draft_shipment_and_elevations_join_it(): void
    {
        $door = ShipmentType::create(['name' => 'Doors X']);
        $et = FdElevationType::create(['name' => 'Door', 'default_shipment_type_id' => $door->id, 'sort_order' => 1]);
        $wo = $this->wo();

        $s = Shipment::where('work_order_id', $wo->id)->first();
        $this->assertNotNull($s);
        $this->assertSame('draft', $s->status);
        $this->assertSame('1 Main St', $s->destination);
        $this->assertSame([$wo->business_job_id], $s->jobs()->pluck('business_jobs.id')->all());

        $e1 = $this->elev($wo, 'E1', $et);
        $e2 = $this->elev($wo, 'E2');
        $this->assertEqualsCanonicalizing([$e1->id, $e2->id], $s->elevations()->pluck('fd_wo_elevations.id')->all());
        $this->assertSame([$door->id], $s->loads()->pluck('shipment_type_id')->all());
        $this->assertSame(1, Shipment::count());
    }

    public function test_the_automatic_draft_goes_from_vos_gr_to_the_jobsite(): void
    {
        $wo = $this->wo();
        $s = Shipment::where('work_order_id', $wo->id)->first();

        $this->assertSame('Vos - GR', \App\Models\ShipmentLocation::find($s->pickup_location_id)?->name);
        $this->assertSame('Jobsite', \App\Models\ShipmentLocation::find($s->dropoff_location_id)?->name);
        $this->assertSame('1 Main St', $s->dropoff_address);
    }

    public function test_load_types_are_optional_when_elevations_are_tagged_and_piece_counts_always(): void
    {
        $this->admin();
        $wo = $this->wo();
        $s = Shipment::where('work_order_id', $wo->id)->first();
        $legs = ['pickup_location_id' => $s->pickup_location_id, 'dropoff_location_id' => $s->dropoff_location_id, 'dropoff_address' => '1 Main St'];

        // No elevations tagged to the work order yet: a load type is still needed.
        $this->putJson("/api/v1/shipments/{$s->id}", $legs + ['loads' => []])->assertStatus(422)->assertJsonValidationErrors('loads');

        $this->elev($wo, 'E1');
        $this->putJson("/api/v1/shipments/{$s->id}", $legs + ['loads' => []])->assertOk();

        // A load type without a piece count is fine.
        $type = ShipmentType::create(['name' => 'Metal X']);
        $this->putJson("/api/v1/shipments/{$s->id}", $legs + ['loads' => [['shipment_type_id' => $type->id]]])->assertOk();
        $this->assertNull($s->loads()->value('piece_count'));
    }

    public function test_jobs_starting_with_3_get_no_draft_but_can_ship_manually(): void
    {
        $u = $this->admin();
        $wo = $this->wo('3050');
        $e = $this->elev($wo, 'E1');
        $this->assertSame(0, Shipment::count());

        $type = ShipmentType::first();
        $loc = \App\Models\ShipmentLocation::first();
        $id = $this->postJson('/api/v1/shipments', [
            'job_ids' => [$wo->business_job_id], 'loads' => [['shipment_type_id' => $type->id]],
            'pickup_location_id' => $loc?->id, 'dropoff_location_id' => $loc?->id,
        ])->assertCreated()->json('id');

        $r = $this->getJson("/api/v1/shipments/$id/elevations")->assertOk();
        $this->assertSame($e->id, $r->json('work_orders.0.elevations.0.id'));
        $this->putJson("/api/v1/shipments/$id/elevations", ['elevation_ids' => [$e->id]])->assertOk();
        $this->assertSame(1, Shipment::find($id)->elevations()->count());
    }

    // ---- split / move / partial ----

    public function test_split_moves_elevations_to_a_sibling_trip(): void
    {
        $this->admin();
        $type = ShipmentType::first();
        $wo = $this->wo();
        $e1 = $this->elev($wo, 'E1');
        $e2 = $this->elev($wo, 'E2');
        $e3 = $this->elev($wo, 'E3');
        $s = Shipment::where('work_order_id', $wo->id)->first();
        $s->loads()->create(['shipment_type_id' => $type->id]);

        $new = $this->postJson("/api/v1/shipments/{$s->id}/split", ['elevation_ids' => [$e2->id, $e3->id]])->assertCreated()->json();
        $n = Shipment::find($new['id']);
        $this->assertSame($wo->id, $n->work_order_id);
        $this->assertSame('draft', $n->status);
        $this->assertSame([$type->id], $n->loads()->pluck('shipment_type_id')->all());
        $this->assertSame([$e1->id], $s->elevations()->pluck('fd_wo_elevations.id')->all());
        $this->assertEqualsCanonicalizing([$e2->id, $e3->id], $n->elevations()->pluck('fd_wo_elevations.id')->all());

        $this->assertSame('Trip 1 of 2', $this->getJson("/api/v1/shipments/{$s->id}")->json('trip'));
        $this->assertSame('Trip 2 of 2', $this->getJson("/api/v1/shipments/{$n->id}")->json('trip'));

        // picking an elevation from the sibling draft moves it back
        $this->putJson("/api/v1/shipments/{$s->id}/elevations", ['elevation_ids' => [$e1->id, $e2->id]])->assertOk();
        $this->assertSame([$e3->id], $n->elevations()->pluck('fd_wo_elevations.id')->all());

        // can't move what isn't on the source
        $this->postJson("/api/v1/shipments/{$s->id}/split", ['elevation_ids' => [$e3->id]])->assertStatus(422);
    }

    public function test_shipped_shipments_cannot_change_elevations_or_split(): void
    {
        $this->admin();
        $wo = $this->wo();
        $e = $this->elev($wo, 'E1');
        $s = Shipment::where('work_order_id', $wo->id)->first();
        $s->update(['status' => 'shipped']);
        $this->putJson("/api/v1/shipments/{$s->id}/elevations", ['elevation_ids' => []])->assertStatus(422);
        $this->postJson("/api/v1/shipments/{$s->id}/split", [])->assertStatus(422);

        $other = Shipment::create(['shipment_number' => Shipment::nextNumber(), 'status' => 'draft', 'work_order_id' => $wo->id]);
        $other->jobs()->sync([$wo->business_job_id]);
        $this->putJson("/api/v1/shipments/{$other->id}/elevations", ['elevation_ids' => [$e->id]])->assertStatus(422);
    }

    public function test_partial_delivery_keeps_the_elevation_selectable_for_a_later_trip(): void
    {
        $this->admin();
        $wo = $this->wo();
        $e1 = $this->elev($wo, 'E1');
        $e2 = $this->elev($wo, 'E2');
        $s = Shipment::where('work_order_id', $wo->id)->first();

        $this->patchJson("/api/v1/shipments/{$s->id}/elevations/{$e1->id}", ['partial' => true])->assertStatus(422); // note required
        $this->patchJson("/api/v1/shipments/{$s->id}/elevations/{$e1->id}", ['partial' => true, 'partial_note' => 'Glass only; frames next week'])->assertOk();

        $s->update(['status' => 'delivered']);
        $svc = app(\App\Services\Shipping\WorkOrderShipmentService::class);
        $st = $svc->states([$e1->id, $e2->id]);
        $this->assertSame('partial', $st[$e1->id]['state']);
        $this->assertSame('delivered', $st[$e2->id]['state']);

        $this->assertEqualsCanonicalizing([$e1->id], collect($this->getJson('/api/v1/shipments/unscheduled')->json())->flatMap(fn ($w) => collect($w['elevations'])->pluck('id'))->all());

        // a new trip can take it again; the delivered one cannot be re-added
        $n = Shipment::create(['shipment_number' => Shipment::nextNumber(), 'status' => 'draft', 'work_order_id' => $wo->id]);
        $n->jobs()->sync([$wo->business_job_id]);
        $this->putJson("/api/v1/shipments/{$n->id}/elevations", ['elevation_ids' => [$e2->id]])->assertStatus(422);
        $this->putJson("/api/v1/shipments/{$n->id}/elevations", ['elevation_ids' => [$e1->id]])->assertOk();
        $this->assertSame('scheduled', $svc->states([$e1->id])[$e1->id]['state']);
        $this->assertTrue($svc->states([$e1->id])[$e1->id]['partial_history']);
    }

    // ---- new shipment from picked unscheduled elevations ----

    private function newShipmentPayload(array $jobIds, array $elevationIds, ShipmentType $type): array
    {
        return [
            'job_ids' => $jobIds, 'elevation_ids' => $elevationIds, 'loads' => [['shipment_type_id' => $type->id]],
            'pickup_location_id' => \App\Models\ShipmentLocation::where('name', 'Vos - GR')->value('id'),
            'dropoff_location_id' => \App\Models\ShipmentLocation::where('name', 'Vos - Lansing')->value('id'),
        ];
    }

    public function test_a_shipment_can_be_created_from_unscheduled_elevations_across_work_orders(): void
    {
        $this->admin();
        $glass = ShipmentType::create(['name' => 'Glass test']);
        $metal = ShipmentType::create(['name' => 'Metal test']);
        $type = FdElevationType::create(['name' => 'CW test', 'sort_order' => 1, 'default_shipment_type_id' => $metal->id]);
        [$one, $two] = [$this->wo('2001'), $this->wo('2002')];
        $a = $this->elev($one, 'A', $type);
        $b = $this->elev($two, 'B');
        $left = $this->elev($two, 'C');
        DB::table('shipment_elevations')->delete();   // nothing is scheduled yet

        $listed = collect($this->getJson('/api/v1/shipments/unscheduled')->assertOk()->json());
        $this->assertSame('1 Main St', $listed->firstWhere('work_order_id', $one->id)['job']['site_address']);

        $id = $this->postJson('/api/v1/shipments', $this->newShipmentPayload([$one->business_job_id, $two->business_job_id], [$a->id, $b->id], $glass))
            ->assertCreated()->assertJsonCount(2, 'elevations')->json('id');

        $s = Shipment::findOrFail($id);
        $this->assertSame($one->id, $s->work_order_id);
        $this->assertEqualsCanonicalizing([$glass->id, $metal->id], $s->loads()->pluck('shipment_type_id')->all());   // plus the type's default category
        $this->assertSame([$left->id], collect($this->getJson('/api/v1/shipments/unscheduled')->json())->flatMap(fn ($w) => collect($w['elevations'])->pluck('id'))->all());
    }

    public function test_creating_from_elevations_refuses_stale_picks_and_dropped_jobs(): void
    {
        $this->admin();
        $glass = ShipmentType::create(['name' => 'Glass test']);
        $wo = $this->wo();
        $e = $this->elev($wo, 'E1');   // joins the work order's automatic draft
        $count = Shipment::count();

        $this->postJson('/api/v1/shipments', $this->newShipmentPayload([$wo->business_job_id], [$e->id], $glass))
            ->assertStatus(422)->assertJsonValidationErrors('elevation_ids');   // already scheduled
        DB::table('shipment_elevations')->delete();
        $this->postJson('/api/v1/shipments', $this->newShipmentPayload([], [$e->id], $glass))
            ->assertStatus(422)->assertJsonValidationErrors('elevation_ids');   // its job was taken off the form
        $this->postJson('/api/v1/shipments', $this->newShipmentPayload([$wo->business_job_id], [999999], $glass))->assertStatus(422);
        $this->assertSame($count, Shipment::count());
    }

    // ---- follow-up for elevations left behind ----

    private function ship(Shipment $s): void
    {
        $s->update(['status' => 'pre_check_done']);
        $this->postJson("/api/v1/shipments/{$s->id}/ship")->assertOk();
    }

    public function test_shipping_without_every_elevation_creates_a_follow_up_with_the_rest(): void
    {
        $this->admin();
        $wo = $this->wo();
        $e1 = $this->elev($wo, 'E1');
        $e2 = $this->elev($wo, 'E2');
        $e3 = $this->elev($wo, 'E3');
        $s = Shipment::where('work_order_id', $wo->id)->first();
        $this->putJson("/api/v1/shipments/{$s->id}/elevations", ['elevation_ids' => [$e1->id]])->assertOk();

        $this->ship($s);

        $next = Shipment::where('work_order_id', $wo->id)->where('id', '!=', $s->id)->sole();
        $this->assertSame('draft', $next->status);
        $this->assertNull($next->ship_date);
        $this->assertSame('1 Main St', $next->destination);
        $this->assertSame([$wo->business_job_id], $next->jobs()->pluck('business_jobs.id')->all());
        $this->assertEqualsCanonicalizing([$e2->id, $e3->id], $next->elevations()->pluck('fd_wo_elevations.id')->all());
    }

    public function test_no_follow_up_when_every_elevation_ships(): void
    {
        $this->admin();
        $wo = $this->wo();
        $this->elev($wo, 'E1');
        $this->elev($wo, 'E2');

        $this->ship(Shipment::where('work_order_id', $wo->id)->sole());

        $this->assertSame(1, Shipment::where('work_order_id', $wo->id)->count());
    }

    public function test_the_rest_joins_an_existing_draft_and_planned_elevations_stay_put(): void
    {
        $this->admin();
        $wo = $this->wo();
        $e1 = $this->elev($wo, 'E1');
        $e2 = $this->elev($wo, 'E2');
        $e3 = $this->elev($wo, 'E3');
        $s = Shipment::where('work_order_id', $wo->id)->first();
        $planned = $this->postJson("/api/v1/shipments/{$s->id}/split", ['elevation_ids' => [$e2->id]])->assertCreated()->json('id');
        $this->putJson("/api/v1/shipments/{$s->id}/elevations", ['elevation_ids' => [$e1->id]])->assertOk();

        $this->ship($s);

        $this->assertSame(2, Shipment::where('work_order_id', $wo->id)->count());
        $this->assertEqualsCanonicalizing([$e2->id, $e3->id], Shipment::find($planned)->elevations()->pluck('fd_wo_elevations.id')->all());
    }

    public function test_pickup_creates_one_follow_up_and_repeating_it_adds_no_more(): void
    {
        $this->admin();
        $wo = $this->wo();
        $e1 = $this->elev($wo, 'E1');
        $this->elev($wo, 'E2');
        $s = Shipment::where('work_order_id', $wo->id)->first();
        $this->putJson("/api/v1/shipments/{$s->id}/elevations", ['elevation_ids' => [$e1->id]])->assertOk();

        $pickUp = fn () => $this->postJson("/api/v1/shipments/{$s->id}/picked-up", ['picked_up_by' => 'Sam'])->assertOk();
        $pickUp();
        $this->postJson("/api/v1/shipments/{$s->id}/reopen-pickup")->assertOk();
        $pickUp();

        $this->assertSame(2, Shipment::where('work_order_id', $wo->id)->count());
    }

    public function test_exempt_jobs_get_no_follow_up(): void
    {
        $this->admin();
        $wo = $this->wo('3001');
        $this->elev($wo, 'E1');
        $s = Shipment::create(['shipment_number' => Shipment::nextNumber(), 'status' => 'draft', 'work_order_id' => $wo->id]);

        $this->ship($s);

        $this->assertSame(1, Shipment::count());
    }

    // ---- previously delivered + partial carry-over ----

    public function test_previously_delivered_elevations_leave_open_shipments_and_read_as_delivered(): void
    {
        $this->admin();
        $wo = $this->wo();
        $e1 = $this->elev($wo, 'E1');
        $e2 = $this->elev($wo, 'E2');
        $s = Shipment::where('work_order_id', $wo->id)->first();
        $svc = app(\App\Services\Shipping\WorkOrderShipmentService::class);

        $this->postJson('/api/v1/shipments/elevations/previously-delivered', [
            'elevation_ids' => [$e1->id], 'delivered' => true, 'delivered_on' => '2026-10-01', 'note' => 'Hand delivered',
        ])->assertOk();

        $this->assertSame([$e2->id], $s->elevations()->pluck('fd_wo_elevations.id')->all());
        $st = $svc->states([$e1->id])[$e1->id];
        $this->assertSame('delivered', $st['state']);
        $this->assertSame('Hand delivered', $st['previously_delivered']['note']);
        $this->assertSame([], collect($this->getJson('/api/v1/shipments/unscheduled')->json())->flatMap(fn ($w) => collect($w['elevations'])->pluck('id'))->diff([$e2->id])->all());

        // cannot be put back on a shipment while marked
        $this->putJson("/api/v1/shipments/{$s->id}/elevations", ['elevation_ids' => [$e1->id, $e2->id]])->assertStatus(422);

        // un-marking makes it schedulable again
        $this->postJson('/api/v1/shipments/elevations/previously-delivered', ['elevation_ids' => [$e1->id], 'delivered' => false])->assertOk();
        $this->assertSame('unscheduled', $svc->states([$e1->id])[$e1->id]['state']);
    }

    public function test_cannot_mark_an_elevation_on_a_truck_as_previously_delivered(): void
    {
        $this->admin();
        $wo = $this->wo();
        $e = $this->elev($wo, 'E1');
        Shipment::where('work_order_id', $wo->id)->first()->update(['status' => 'shipped']);

        $this->postJson('/api/v1/shipments/elevations/previously-delivered', ['elevation_ids' => [$e->id], 'delivered' => true])->assertStatus(422);
    }

    public function test_partial_elevations_carry_over_to_the_next_open_shipment_when_received(): void
    {
        $this->admin();
        $wo = $this->wo();
        $e1 = $this->elev($wo, 'E1');
        $e2 = $this->elev($wo, 'E2');
        $s = Shipment::where('work_order_id', $wo->id)->first();
        $svc = app(\App\Services\Shipping\WorkOrderShipmentService::class);

        $this->patchJson("/api/v1/shipments/{$s->id}/elevations/{$e1->id}", ['partial' => true, 'partial_note' => 'Glass only'])->assertOk();
        $this->assertNull($svc->carryOverPartials($s), 'not received yet: nothing owed');

        $s->update(['status' => 'awaiting_verification']);
        $target = $svc->carryOverPartials($s->fresh());
        $this->assertNotNull($target);
        $this->assertNotSame($s->id, $target->id);
        $this->assertSame('draft', $target->status);
        $this->assertSame($wo->id, $target->work_order_id);
        $this->assertSame([$e1->id], $target->elevations()->pluck('fd_wo_elevations.id')->all());
        $this->assertFalse((bool) $target->elevations()->first()->pivot->partial);
        $this->assertSame('scheduled', $svc->states([$e1->id])[$e1->id]['state']);

        // idempotent
        $this->assertNull($svc->carryOverPartials($s->fresh()));
        $this->assertSame(1, $target->elevations()->count());

        // the next trip's detail tells the loader what is still owed
        $d = $this->getJson("/api/v1/shipments/{$target->id}")->assertOk()->json('elevations.0.outstanding');
        $this->assertSame('Glass only', $d[0]['note']);
        $this->assertSame($s->id, $d[0]['id']);
        $this->assertArrayHasKey('date', $d[0]);
        $picker = collect($this->getJson("/api/v1/shipments/{$target->id}/elevations")->json('work_orders.0.elevations'))->firstWhere('id', $e1->id);
        $this->assertSame([$s->id], collect($picker['outstanding'])->pluck('id')->all());

        // a second partial goes onto the same open draft rather than a third trip
        $this->patchJson("/api/v1/shipments/{$s->id}/elevations/{$e2->id}", ['partial' => true, 'partial_note' => 'Frame only'])->assertOk();
        // (flagging on an already-received shipment carries it over straight away)
        $this->assertSame(2, $target->elevations()->count());
        $this->assertSame(2, Shipment::where('work_order_id', $wo->id)->count(), 'no third trip was opened');
    }

    public function test_shipping_some_units_of_an_elevation_makes_it_partial_and_the_rest_rides_next(): void
    {
        $this->admin();
        $wo = $this->wo();
        $e = $this->elev($wo, 'E1');
        $e->update(['quantity' => 5]);
        $s = Shipment::where('work_order_id', $wo->id)->first();
        $svc = app(\App\Services\Shipping\WorkOrderShipmentService::class);
        $url = "/api/v1/shipments/{$s->id}/elevations/{$e->id}";

        $this->patchJson($url, ['partial' => false, 'quantity' => 6])->assertStatus(422);
        // 3 of 5, no note: partial, with the count as the note
        $this->patchJson($url, ['partial' => false, 'quantity' => 3])->assertOk();
        $pivot = $s->elevations()->first()->pivot;
        $this->assertSame(3, (int) $pivot->quantity);
        $this->assertTrue((bool) $pivot->partial);
        $this->assertSame('3 of 5 shipped', $pivot->partial_note);
        $row = collect($this->getJson("/api/v1/shipments/{$s->id}")->json('elevations'))->firstWhere('id', $e->id);
        $this->assertSame(3, $row['ship_quantity']);

        // all units back: not partial unless ticked (e.g. bottoms only)
        $this->patchJson($url, ['partial' => false, 'quantity' => 5])->assertOk();
        $this->assertNull($s->elevations()->first()->pivot->quantity);
        $this->assertFalse((bool) $s->elevations()->first()->pivot->partial);
        $this->patchJson($url, ['partial' => true, 'partial_note' => 'Bottoms only'])->assertOk();
        $this->assertNull($s->elevations()->first()->pivot->quantity);

        // received with 3 of 5: the next trip is pre-filled with the 2 still owed
        $this->patchJson($url, ['partial' => false, 'quantity' => 3, 'partial_note' => ''])->assertOk();
        $s->update(['status' => 'awaiting_verification']);
        $target = $svc->carryOverPartials($s->fresh());
        $this->assertSame(2, (int) $target->elevations()->first()->pivot->quantity);
    }

    public function test_partial_on_a_shipped_truck_can_be_added_to_another_shipment(): void
    {
        $this->admin();
        $wo = $this->wo();
        $e = $this->elev($wo, 'E1');
        $s = Shipment::where('work_order_id', $wo->id)->first();
        $svc = app(\App\Services\Shipping\WorkOrderShipmentService::class);
        $n = Shipment::create(['shipment_number' => Shipment::nextNumber(), 'status' => 'draft', 'work_order_id' => $wo->id]);
        $n->jobs()->sync([$wo->business_job_id]);

        // Full load on a truck: blocked.
        $s->update(['status' => 'shipped']);
        $this->putJson("/api/v1/shipments/{$n->id}/elevations", ['elevation_ids' => [$e->id]])->assertStatus(422);
        $this->assertSame('in_transit', $svc->states([$e->id])[$e->id]['state']);

        // Tagged partial while on the road: the rest is still owed and can ride another shipment.
        $s->elevations()->updateExistingPivot($e->id, ['partial' => true, 'partial_note' => 'Glass only']);
        $this->assertSame('partial', $svc->states([$e->id])[$e->id]['state']);
        $this->putJson("/api/v1/shipments/{$n->id}/elevations", ['elevation_ids' => [$e->id]])->assertOk();
        $this->assertSame('scheduled', $svc->states([$e->id])[$e->id]['state']);
    }

    // ---- picked up by others ----

    public function test_pickup_by_others_needs_no_loads_locations_or_inspection_and_can_be_marked_picked_up(): void
    {
        $this->admin();
        $wo = $this->wo();
        $e1 = $this->elev($wo, 'E1');
        $e2 = $this->elev($wo, 'E2');
        $svc = app(\App\Services\Shipping\WorkOrderShipmentService::class);

        // No categories, no pickup/drop-off legs.
        $id = $this->postJson('/api/v1/shipments', ['pickup_by_others' => true, 'job_ids' => [$wo->business_job_id], 'picked_up_by' => 'ACME Glazing'])
            ->assertCreated()->json('id');
        $s = Shipment::find($id);
        $this->assertTrue($s->pickup_by_others);
        $this->assertSame('draft', $s->status);
        $this->assertSame(0, $s->loads()->count());

        // A normal shipment still needs them.
        $this->postJson('/api/v1/shipments', ['job_ids' => [$wo->business_job_id]])->assertStatus(422);

        // No inspections, no shipping.
        $this->postJson("/api/v1/shipments/$id/pre-inspection", ['answers' => '{}'])->assertStatus(422);
        $this->postJson("/api/v1/shipments/$id/ship")->assertStatus(422);

        // Elevations ride along; E2 is tagged partial.
        $this->putJson("/api/v1/shipments/$id/elevations", ['elevation_ids' => [$e1->id, $e2->id]])->assertOk();
        $this->patchJson("/api/v1/shipments/$id/elevations/{$e2->id}", ['partial' => true, 'partial_note' => 'Frame only'])->assertOk();

        $this->postJson("/api/v1/shipments/$id/picked-up", ['note' => 'x'])->assertStatus(422); // who?
        $r = $this->postJson("/api/v1/shipments/$id/picked-up", ['picked_up_by' => 'ACME Glazing', 'picked_up_at' => '2026-11-18', 'note' => 'Signed at the dock'])->assertOk();
        $this->assertSame('picked_up', $r->json('status'));
        $this->assertSame('ACME Glazing', $r->json('picked_up_by'));
        $s->refresh();
        $this->assertSame('2026-11-18', $s->ship_date->toDateString());
        $this->assertStringContainsString('Signed at the dock', (string) $s->notes);

        $st = $svc->states([$e1->id, $e2->id]);
        $this->assertSame('delivered', $st[$e1->id]['state']);
        $this->assertSame('scheduled', $st[$e2->id]['state'], 'partial pickup carried over to a new trip');

        // Closed: cannot be cancelled or deleted, but can be undone.
        $this->postJson("/api/v1/shipments/$id/cancel", ['reason' => 'oops'])->assertStatus(422);
        $this->deleteJson("/api/v1/shipments/$id")->assertStatus(422);
        $this->postJson("/api/v1/shipments/$id/reopen-pickup")->assertOk()->assertJsonPath('status', 'draft');
        $this->assertNull($s->fresh()->picked_up_at);
    }

    public function test_pickup_shipments_accept_photos_before_and_after_pickup(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->admin();
        $wo = $this->wo();
        $id = $this->postJson('/api/v1/shipments', ['pickup_by_others' => true, 'job_ids' => [$wo->business_job_id]])->assertCreated()->json('id');
        $photo = fn () => \Illuminate\Http\UploadedFile::fake()->image('load.jpg', 40, 40);

        $this->post("/api/v1/shipments/$id/documents", ['files' => [$photo()]], ['Accept' => 'application/json'])->assertCreated();
        $this->postJson("/api/v1/shipments/$id/picked-up", ['picked_up_by' => 'Rita'])->assertOk();
        $r = $this->post("/api/v1/shipments/$id/documents", ['files' => [$photo()]], ['Accept' => 'application/json'])->assertCreated();
        $this->assertCount(2, $r->json('documents'));
        $this->assertSame('pickup_photo', $r->json('documents.0.kind'));

        // A normal draft shipment still refuses tickets until it has shipped.
        $other = $this->wo('2002');
        $nid = Shipment::where('work_order_id', $other->id)->value('id');
        $this->post("/api/v1/shipments/$nid/documents", ['files' => [$photo()]], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_work_order_shipments_tab_lists_shipments_and_elevation_states(): void
    {
        $this->admin();
        $wo = $this->wo();
        $e1 = $this->elev($wo, 'E1');
        $e2 = $this->elev($wo, 'E2');
        $e3 = $this->elev($wo, 'E3');
        $s = Shipment::where('work_order_id', $wo->id)->first();
        $this->postJson('/api/v1/shipments/elevations/previously-delivered', ['elevation_ids' => [$e3->id], 'delivered' => true, 'note' => 'Hand delivered'])->assertOk();
        $this->patchJson("/api/v1/shipments/{$s->id}/elevations/{$e1->id}", ['partial' => true, 'partial_note' => 'Glass only'])->assertOk();
        $s->update(['status' => 'awaiting_verification']);
        app(\App\Services\Shipping\WorkOrderShipmentService::class)->carryOverPartials($s->fresh());

        $r = $this->getJson("/api/v1/work-orders/{$wo->id}/shipments")->assertOk();
        $this->assertCount(2, $r->json('shipments'));
        $this->assertContains('Trip 1 of 2', collect($r->json('shipments'))->pluck('trip')->all());
        $els = collect($r->json('elevations'))->keyBy('id');
        $this->assertSame('scheduled', $els[$e1->id]['state']);
        $this->assertSame('Glass only', $els[$e1->id]['outstanding'][0]['note']);
        $this->assertSame($s->id, $els[$e1->id]['outstanding'][0]['id']);
        $this->assertSame('delivered', $els[$e2->id]['state']);
        $this->assertSame('Hand delivered', $els[$e3->id]['previously_delivered']['note']);
    }

    public function test_cancelled_shipments_free_their_elevations(): void
    {
        $wo = $this->wo();
        $e = $this->elev($wo, 'E1');
        $s = Shipment::where('work_order_id', $wo->id)->first();
        $svc = app(\App\Services\Shipping\WorkOrderShipmentService::class);
        $this->assertSame('scheduled', $svc->states([$e->id])[$e->id]['state']);
        $s->update(['status' => 'cancelled']);
        $this->assertSame('unscheduled', $svc->states([$e->id])[$e->id]['state']);
    }

    public function test_elevation_type_default_category_is_saved(): void
    {
        $this->admin();
        $type = ShipmentType::first();
        $id = $this->postJson('/api/v1/elevation-types', ['name' => 'Louver Wall', 'default_shipment_type_id' => $type->id])->assertCreated()->json('id');
        $this->assertSame($type->id, FdElevationType::find($id)->default_shipment_type_id);
        $this->putJson("/api/v1/elevation-types/$id", ['default_shipment_type_id' => null])->assertOk();
        $this->assertNull(FdElevationType::find($id)->default_shipment_type_id);
    }

    public function test_index_and_detail_carry_elevation_counts(): void
    {
        $this->admin();
        $wo = $this->wo();
        $this->elev($wo, 'E1');
        $row = collect($this->getJson('/api/v1/shipments')->assertOk()->json())->first();
        $this->assertSame(1, $row['elevations_count']);
    }
}
