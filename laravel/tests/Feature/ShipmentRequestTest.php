<?php

namespace Tests\Feature;

use App\Jobs\SendShipmentRequestNotice;
use App\Mail\ShipmentRequestMail;
use App\Models\BusinessJob;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShipmentRequest;
use App\Models\ShipmentType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShipmentRequestTest extends TestCase
{
    use RefreshDatabase;

    private function as(string $role): User
    {
        foreach (['shipments.view', 'shipments.request', 'shipments.approve'] as $p) {
            Permission::firstOrCreate(['name' => $p], ['display_name' => $p, 'description' => $p, 'category' => 'shipments']);
        }
        $r = Role::firstOrCreate(['name' => $role], ['display_name' => $role]);
        $r->assignPermission('shipments.view');
        $r->assignPermission('shipments.request');
        if (in_array($role, ['admin', 'manager'], true)) {
            $r->assignPermission('shipments.approve');
        }
        $u = User::factory()->create(['role' => $role, 'is_active' => true]);
        Sanctum::actingAs($u, ['*']);

        return $u;
    }

    private function payload(): array
    {
        $job = BusinessJob::create(['job_number' => '2001', 'job_name' => 'Job', 'status' => 'active']);
        $type = ShipmentType::firstOrCreate(['name' => 'Metal'], ['is_active' => true, 'sort_order' => 1]);

        return ['requested_date' => '2026-11-20', 'job_id' => $job->id, 'destination' => 'Site', 'shipment_type_ids' => [$type->id], 'notes' => 'hi'];
    }

    public function test_staff_can_request_but_not_approve_and_manager_approval_creates_draft(): void
    {
        $this->as('office_staff');
        $p = $this->payload();
        $id = $this->postJson('/api/v1/shipment-requests', $p)->assertCreated()->json('id');
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0);
        $this->postJson("/api/v1/shipment-requests/$id/approve")->assertForbidden();

        $this->as('manager');
        $n = $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1)->json('0');
        $this->assertSame('shipment_request', $n['type']);
        $res = $this->postJson("/api/v1/shipment-requests/$id/approve")->assertOk();
        $req = ShipmentRequest::find($id);
        $this->assertSame('approved', $req->status);
        $s = $req->shipment;
        $this->assertSame('2026-11-20', $s->ship_date->toDateString());
        $this->assertSame('draft', $s->status);
        $this->assertSame([$p['job_id']], $s->jobs()->pluck('business_jobs.id')->all());
        $this->assertCount(1, $s->loads);
        $this->postJson("/api/v1/shipment-requests/$id/approve")->assertStatus(422);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0);
    }

    public function test_reschedule_stays_pending_until_approved(): void
    {
        $staff = $this->as('office_staff');
        Role::where('name', 'office_staff')->first()->assignPermission(
            Permission::firstOrCreate(['name' => 'shipments.manage'], ['display_name' => 'm', 'category' => 'shipments'])->name
        );
        $s = Shipment::create(['shipment_number' => 'SHP-00001', 'ship_date' => null, 'status' => 'draft']);
        $move = fn (?string $d) => $this->postJson('/api/v1/shipment-requests/reschedule', ['shipment_id' => $s->id, 'requested_date' => $d]);

        $this->patchJson("/api/v1/shipments/{$s->id}/schedule", ['ship_date' => '2026-12-10'])->assertForbidden();
        $id = $move('2026-12-10')->assertCreated()->json('id');
        $this->assertNull($s->fresh()->ship_date);
        $move('2026-12-11')->assertOk()->assertJsonPath('id', $id);   // revised, not duplicated
        $this->assertSame(1, ShipmentRequest::where('status', 'pending')->count());
        $this->getJson('/api/v1/shipment-requests')->assertJsonPath('0.mine', true)->assertJsonPath('0.shipment.shipment_number', 'SHP-00001');

        $this->as('manager');
        $this->getJson('/api/v1/notifications')->assertJsonCount(1);
        $this->postJson("/api/v1/shipment-requests/$id/approve")->assertOk();
        $this->assertSame('2026-12-11', $s->fresh()->ship_date->toDateString());
        $this->assertSame('approved', ShipmentRequest::find($id)->status);
        $this->assertSame(1, Shipment::count());
        $this->getJson('/api/v1/notifications')->assertJsonCount(0);

        // Dragging back to the current date cancels; clearing the date is refused.
        Sanctum::actingAs($staff, ['*']);
        $move(null)->assertStatus(422);
        $second = $move('2026-12-14')->assertCreated()->json('id');
        $move('2026-12-11')->assertOk()->assertJsonPath('withdrawn', true);
        $this->assertSame('withdrawn', ShipmentRequest::find($second)->status);

        // Moving or shipping it some other way closes the pending request.
        $third = $move('2026-12-15')->assertCreated()->json('id');
        $s->fresh()->update(['ship_date' => '2026-12-16']);
        $this->assertSame('withdrawn', ShipmentRequest::find($third)->status);
        $fourth = $move('2026-12-17')->assertCreated()->json('id');
        $s->fresh()->update(['status' => 'cancelled']);
        $this->assertSame('withdrawn', ShipmentRequest::find($fourth)->status);
        $move('2026-12-18')->assertStatus(422);
    }

    public function test_reject_leaves_the_date_and_others_cannot_take_over_a_pending_move(): void
    {
        $this->as('office_staff');
        $s = Shipment::create(['shipment_number' => 'SHP-00001', 'ship_date' => '2026-12-10', 'status' => 'draft']);
        $p = ['shipment_id' => $s->id, 'requested_date' => '2026-12-11'];
        $id = $this->postJson('/api/v1/shipment-requests/reschedule', $p)->assertCreated()->json('id');
        $this->as('office_staff');   // a second person
        $this->postJson('/api/v1/shipment-requests/reschedule', ['requested_date' => '2026-12-12'] + $p)->assertStatus(422);

        $this->as('manager');
        $this->postJson("/api/v1/shipment-requests/$id/reject")->assertOk();
        $this->assertSame('2026-12-10', $s->fresh()->ship_date->toDateString());
    }

    public function test_configured_people_are_emailed_on_request_and_with_the_requester_on_approval(): void
    {
        Mail::fake();
        $jon = User::factory()->create(['email' => 'jon@example.com', 'is_active' => true]);
        $gone = User::factory()->create(['email' => 'gone@example.com', 'is_disabled' => true]);

        $this->as('admin');
        $this->putJson('/api/v1/company-settings/shipment-notifications', ['user_ids' => [$jon->id, $gone->id]])->assertOk();

        $staff = $this->as('office_staff');
        $this->putJson('/api/v1/company-settings/shipment-notifications', ['user_ids' => []])->assertForbidden();
        $id = $this->postJson('/api/v1/shipment-requests', $this->payload())->assertCreated()->json('id');
        Mail::assertQueued(ShipmentRequestMail::class, 1);
        Mail::assertQueued(ShipmentRequestMail::class, fn ($m) => $m->hasTo('jon@example.com') && ! $m->hasTo('gone@example.com') && ! $m->hasTo($staff->email)
            && str_contains($m->render(), 'Fri, Nov 20, 2026'));

        $this->as('manager');
        $this->postJson("/api/v1/shipment-requests/$id/approve")->assertOk();
        Mail::assertQueued(ShipmentRequestMail::class, 2);
        $approved = Mail::queued(ShipmentRequestMail::class)->last();
        $this->assertTrue($approved->hasTo('jon@example.com') && $approved->hasTo($staff->email));
        $this->assertSame('Shipping request approved', $approved->heading);

        // Rescheduling emails the same people.
        $s = Shipment::firstOrFail();
        Sanctum::actingAs($staff, ['*']);
        $move = $this->postJson('/api/v1/shipment-requests/reschedule', ['shipment_id' => $s->id, 'requested_date' => '2026-12-01'])->assertCreated()->json('id');
        $this->assertSame('Reschedule request awaiting approval', Mail::queued(ShipmentRequestMail::class)->last()->heading);
        $this->as('manager');
        $this->postJson("/api/v1/shipment-requests/$move/approve")->assertOk();
        $last = Mail::queued(ShipmentRequestMail::class)->last();
        $this->assertTrue($last->hasTo($staff->email));
        $this->assertSame('Tue, Dec 1, 2026', $last->details['Moving to']);
        Mail::assertQueued(ShipmentRequestMail::class, 4);
    }

    public function test_reject_and_validation(): void
    {
        $this->as('admin');
        $this->postJson('/api/v1/shipment-requests', ['requested_date' => '2026-11-20'])->assertStatus(422);
        $id = $this->postJson('/api/v1/shipment-requests', ['requested_date' => '2026-11-20', 'custom_job' => 'Walk-in'])->assertCreated()->json('id');
        $this->postJson("/api/v1/shipment-requests/$id/reject", ['decision_note' => 'no'])->assertOk();
        $this->assertSame('rejected', ShipmentRequest::find($id)->status);
        $this->getJson('/api/v1/shipment-requests')->assertOk()->assertJsonCount(0);
    }

    public function test_other_material_needs_notes_and_is_carried_to_the_shipment(): void
    {
        Mail::fake();
        $jon = User::factory()->create(['email' => 'jon@example.com', 'is_active' => true]);
        $this->as('admin');
        $this->putJson('/api/v1/company-settings/shipment-notifications', ['user_ids' => [$jon->id]])->assertOk();
        $p = ['other_material' => true] + $this->payload();

        $this->postJson('/api/v1/shipment-requests', ['notes' => '  '] + $p)->assertStatus(422)->assertJsonValidationErrors('notes');
        $id = $this->postJson('/api/v1/shipment-requests', ['notes' => 'Two crates of brackets'] + $p)->assertCreated()->json('id');
        $this->getJson('/api/v1/shipment-requests')->assertOk()
            ->assertJsonPath('0.other_material', true)->assertJsonPath('0.notes', 'Two crates of brackets')
            ->assertJsonPath('0.type_names', ['Metal', 'Other'])->assertJsonPath('0.load_lines', ['Metal', 'Other']);
        $this->assertSame('Metal, Other', Mail::queued(ShipmentRequestMail::class)->last()->details['Material']);

        $this->postJson("/api/v1/shipment-requests/$id/approve")->assertOk();
        $s = ShipmentRequest::find($id)->shipment;
        $this->assertSame('[Material: Other] Two crates of brackets', $s->notes);
        $this->assertCount(1, $s->loads);   // Other isn't a shipment type, so it has no load
        $this->assertSame('Metal, Other', Mail::queued(ShipmentRequestMail::class)->last()->details['Material']);
    }

    public function test_the_hotfix_notes_prefix_becomes_the_other_material_flag(): void
    {
        $migration = require database_path('migrations/2026_12_15_000009_add_other_material_to_shipment_requests.php');
        $migration->down();
        $row = ['requested_date' => '2026-12-18', 'status' => 'pending', 'custom_job' => 'Walk-in'];
        $hot = DB::table('shipment_requests')->insertGetId($row + ['notes' => '[Material: Other] Brackets']);
        $plain = DB::table('shipment_requests')->insertGetId($row + ['notes' => 'Call first']);
        $migration->up();

        $this->assertSame([true, 'Brackets'], [ShipmentRequest::find($hot)->other_material, ShipmentRequest::find($hot)->notes]);
        $this->assertSame([false, 'Call first'], [ShipmentRequest::find($plain)->other_material, ShipmentRequest::find($plain)->notes]);
    }

    public function test_a_move_changed_within_the_quiet_period_emails_only_its_final_date(): void
    {
        Mail::fake();
        Queue::fake();
        $jon = User::factory()->create(['email' => 'jon@example.com', 'is_active' => true]);
        $this->as('admin');
        $this->putJson('/api/v1/company-settings/shipment-notifications', ['user_ids' => [$jon->id]])->assertOk();
        $s = Shipment::create(['shipment_number' => 'SHP-00001', 'ship_date' => '2026-12-07', 'status' => 'draft']);
        $other = Shipment::create(['shipment_number' => 'SHP-00002', 'ship_date' => '2026-12-07', 'status' => 'draft']);

        $this->as('office_staff');
        $this->postJson('/api/v1/shipment-requests/reschedule', ['shipment_id' => $s->id, 'requested_date' => '2026-12-09'])->assertCreated();   // Wednesday
        $this->postJson('/api/v1/shipment-requests/reschedule', ['shipment_id' => $s->id, 'requested_date' => '2026-12-10'])->assertOk();        // then Thursday
        $this->postJson('/api/v1/shipment-requests/reschedule', ['shipment_id' => $other->id, 'requested_date' => '2026-12-09'])->assertCreated();
        $this->postJson('/api/v1/shipment-requests/reschedule', ['shipment_id' => $other->id, 'requested_date' => '2026-12-07'])->assertOk();     // dragged back: withdrawn

        Queue::assertPushed(SendShipmentRequestNotice::class, 3);
        Queue::assertPushed(SendShipmentRequestNotice::class, fn ($job) => $job->delay !== null);
        Mail::assertNothingQueued();   // held, not sent

        foreach (Queue::pushed(SendShipmentRequestNotice::class) as $job) {
            app()->call([$job, 'handle']);
        }
        Mail::assertQueued(ShipmentRequestMail::class, 1);
        $mail = Mail::queued(ShipmentRequestMail::class)->first();
        $this->assertSame('SHP-00001', $mail->details['Shipment']);
        $this->assertSame('Thu, Dec 10, 2026', $mail->details['Moving to']);
    }

    public function test_office_staff_date_changes_from_the_form_or_a_new_shipment_become_requests(): void
    {
        Permission::firstOrCreate(['name' => 'shipments.manage'], ['display_name' => 'm', 'description' => 'm', 'category' => 'shipments']);
        $staff = $this->as('office_staff');
        Role::where('name', 'office_staff')->first()->assignPermission('shipments.manage');
        $type = ShipmentType::firstOrCreate(['name' => 'Metal'], ['is_active' => true, 'sort_order' => 1]);
        $base = ['pickup_by_others' => true, 'loads' => [['shipment_type_id' => $type->id]]];

        // Created with a date: unscheduled, with that date pending approval.
        $res = $this->postJson('/api/v1/shipments', $base + ['ship_date' => '2026-12-14'])->assertCreated();
        $res->assertJsonPath('date_requested', '2026-12-14');
        $s = Shipment::findOrFail($res->json('id'));
        $this->assertNull($s->ship_date);
        $this->assertSame('2026-12-14', ShipmentRequest::where('shipment_id', $s->id)->where('status', 'pending')->first()->requested_date->toDateString());

        // Editing the date on the form revises the pending move; everything else saves.
        $this->putJson("/api/v1/shipments/{$s->id}", $base + ['ship_date' => '2026-12-15', 'notes' => 'Call first'])
            ->assertOk()->assertJsonPath('date_requested', '2026-12-15');
        $s->refresh();
        $this->assertNull($s->ship_date);
        $this->assertSame('Call first', $s->notes);
        $this->assertSame(1, ShipmentRequest::where('shipment_id', $s->id)->where('status', 'pending')->count());
        $this->putJson("/api/v1/shipments/{$s->id}", $base + ['ship_date' => null])->assertOk();   // unchanged (still unscheduled): fine

        // A manager's edit still saves the date straight away.
        $this->as('manager');
        $this->putJson("/api/v1/shipments/{$s->id}", $base + ['ship_date' => '2026-12-16'])->assertOk()->assertJsonPath('date_requested', null);
        $this->assertSame('2026-12-16', $s->fresh()->ship_date->toDateString());
    }
}
