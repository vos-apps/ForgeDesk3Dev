<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\FieldSyncLog;
use App\Models\Shipment;
use App\Models\ShipmentCriterion;
use App\Models\ShipmentType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShipmentInspectionTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['fleet.sync.enabled' => true]);
        cache()->flush();

        $s = Schema::connection('fieldsync');
        $s->create('fa_assets', function ($t) {
            $t->string('asset_number')->primary();
            $t->string('name');
            $t->string('type_name');
            $t->string('meter_type')->nullable();
            $t->string('status');
            $t->decimal('current_meter', 12, 1)->nullable();
            $t->string('current_job_label')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('synced_at')->nullable();
        });
        $s->create('fa_checklists', function ($t) {
            $t->string('type_name')->primary();
            $t->string('template_name');
            $t->text('items');
            $t->string('updated_at')->nullable();
        });
        $s->create('fa_submissions', function ($t) {
            $t->id();
            $t->string('submission_uuid')->unique();
            $t->string('kind');
            $t->string('asset_number');
            $t->string('submitted_by')->nullable();
            $t->unsignedBigInteger('submitted_by_user_id')->nullable();
            $t->string('submitted_at')->nullable();
            $t->text('payload');
            $t->string('ingested_at')->nullable();
        });
        $s->create('fa_users', function ($t) {
            $t->unsignedBigInteger('forgedesk_user_id')->primary();
            $t->string('login');
            $t->string('display_name');
            $t->string('password_hash');
            $t->text('permissions')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('synced_at')->nullable();
        });
        $s->create('fa_shipments', function ($t) {
            $t->string('shipment_number')->primary();
            $t->string('job_label')->nullable();
            $t->string('destination')->nullable();
            $t->string('ship_date')->nullable();
            $t->text('checklist');
            $t->string('carrier')->nullable();
            $t->string('status')->default('shipped');
            $t->string('loads')->nullable();
            $t->text('pre_checklist')->nullable();
            foreach (['pickup', 'dropoff'] as $p) {
                $t->string("{$p}_name")->nullable();
                $t->string("{$p}_address")->nullable();
                $t->double("{$p}_lat")->nullable();
                $t->double("{$p}_lng")->nullable();
            }
            $t->text('work_orders')->nullable();
            $t->text('pre_trip')->nullable();
            $t->text('notes')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('synced_at')->nullable();
        });
        $s->create('fa_jobs', function ($t) {
            $t->string('job_number')->primary();
            $t->string('job_name')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('synced_at')->nullable();
        });
        $s->create('fa_shipment_types', function ($t) {
            $t->unsignedBigInteger('type_id')->primary();
            $t->string('name');
            $t->integer('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('synced_at')->nullable();
        });
        $s->create('fa_photos', function ($t) {
            $t->id();
            $t->string('submission_uuid');
            $t->string('filename');
            $t->string('mime')->nullable();
            $t->text('data_b64');
        });
    }

    private function as(string $role): User
    {
        $u = User::factory()->create(['role' => $role, 'is_active' => true]);
        Sanctum::actingAs($u, ['*']);

        return $u;
    }

    /** Pickup / drop-off picks the create form requires (seeded company locations). */
    private function places(): array
    {
        return ['pickup_location_id' => \App\Models\ShipmentLocation::where('name', 'Vos - GR')->value('id'), 'dropoff_location_id' => \App\Models\ShipmentLocation::where('name', 'Vos - Lansing')->value('id')];
    }

    private function shipment(string $status = 'draft', array $types = ['Metal', 'Glass']): Shipment
    {
        $job = BusinessJob::create(['job_number' => 'A-'.random_int(1000, 99999), 'job_name' => 'Tower', 'status' => 'active']);
        $s = Shipment::create(['shipment_number' => Shipment::nextNumber(), 'status' => $status, 'destination' => 'Site 1']);
        $s->jobs()->attach($job->id);
        foreach ($types as $name) {
            $s->loads()->create(['shipment_type_id' => ShipmentType::where('name', $name)->value('id')]);
        }

        return $s;
    }

    /** Answers that pass every item of a phase, by item id. */
    private function passAll(Shipment $s, string $phase): array
    {
        $a = [];
        foreach (app(\App\Services\Shipping\ShipmentInspectionService::class)->items($s, $phase) as $id => $i) {
            $a[$id] = ['value' => $i->input_type === 'number' ? '4' : 'pass'];
        }

        return $a;
    }

    private function criterion(string $label, string $phase): ShipmentCriterion
    {
        return ShipmentCriterion::where('label', $label)->where($phase === 'pre' ? 'ask_pre' : 'ask_post', true)->firstOrFail();
    }

    public function test_starter_types_are_seeded_with_criteria_for_both_phases(): void
    {
        foreach (['Metal', 'Glass', 'Doors'] as $n) {
            $s = $this->shipment('draft', [$n]);
            $service = app(\App\Services\Shipping\ShipmentInspectionService::class);
            $this->assertNotEmpty($service->items($s, 'pre'));
            $this->assertNotEmpty($service->items($s, 'post'));
        }
    }

    public function test_admin_can_add_a_type_with_criteria_and_it_drives_the_checklist(): void
    {
        $this->as('admin');
        $type = $this->postJson('/api/v1/shipment-types', ['name' => 'Louvers'])->assertCreated()->json();
        $tag = ['load_type_ids' => [$type['id']]];
        $this->postJson('/api/v1/shipment-criteria', $tag + ['label' => 'Blade count', 'input_type' => 'number', 'unit' => 'ea', 'ask_post' => false])->assertCreated();
        $this->postJson('/api/v1/shipment-criteria', $tag + ['label' => 'Finish', 'input_type' => 'choice', 'ask_pre' => false])->assertStatus(422); // choice needs options
        $this->postJson('/api/v1/shipment-criteria', $tag + ['label' => 'Finish', 'input_type' => 'choice', 'options' => ['Good', 'Scuffed'], 'ask_pre' => false])->assertCreated();

        $id = $this->postJson('/api/v1/shipments', $this->places() + ['loads' => [['shipment_type_id' => $type['id']]]])->assertCreated()
            ->assertJsonPath('pre_checklist.0.items.0.label', 'Blade count')->assertJsonCount(1, 'pre_checklist.0.items')
            ->assertJsonPath('post_checklist.0.items.0.options.1', 'Scuffed')->json('id');
        $this->assertNotNull($id);
    }

    public function test_type_management_requires_permission(): void
    {
        $this->as('office_staff');
        $this->postJson('/api/v1/shipment-types', ['name' => 'Nope'])->assertForbidden();
        $this->getJson('/api/v1/shipment-types')->assertOk();
    }

    public function test_a_used_type_cannot_be_deleted(): void
    {
        $this->as('admin');
        $this->shipment();
        $this->deleteJson('/api/v1/shipment-types/'.ShipmentType::where('name', 'Metal')->value('id'))->assertStatus(422);
    }

    public function test_pre_inspection_saves_with_photos_and_moves_shipment_forward(): void
    {
        $this->as('admin');
        $s = $this->shipment();
        $answers = $this->passAll($s, 'pre');
        $firstId = array_key_first($answers);
        $answers[$firstId]['photos'] = [0];

        $this->post("/api/v1/shipments/{$s->id}/pre-inspection", [
            'answers' => json_encode($answers), 'notes' => 'ok',
            'photos' => [UploadedFile::fake()->createWithContent('a.png', base64_decode(self::PNG)), UploadedFile::fake()->createWithContent('b.png', base64_decode(self::PNG))],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('status', 'shipped');

        $insp = $s->inspections()->first();
        $this->assertSame('pass', $insp->result);
        $this->assertSame(2, $insp->photos()->count());
        $this->assertSame(1, $insp->photos()->whereNotNull('item_id')->count());
        Storage::disk('local')->assertExists($insp->photos()->first()->file_path);
    }

    public function test_required_items_and_failure_photos_are_enforced(): void
    {
        $this->as('admin');
        $s = $this->shipment('draft', ['Glass']);
        $answers = $this->passAll($s, 'pre');
        $damage = $this->criterion('No chips, cracks or edge damage', 'pre')->itemId();
        $answers[$damage] = ['value' => 'fail'];   // photo_required, no photo
        $this->post("/api/v1/shipments/{$s->id}/pre-inspection", ['answers' => json_encode($answers)], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors(["items.{$damage}"]);

        unset($answers[$damage]);
        $this->post("/api/v1/shipments/{$s->id}/pre-inspection", ['answers' => json_encode($answers)], ['Accept' => 'application/json'])
            ->assertStatus(422);  // required item missing
    }

    public function test_critical_failure_fails_inspection_and_blocks_shipping(): void
    {
        $this->as('admin');
        $s = $this->shipment('draft', ['Glass']);
        $answers = $this->passAll($s, 'pre');
        $answers[$this->criterion('No chips, cracks or edge damage', 'pre')->itemId()] = ['value' => 'fail', 'photos' => [0]];
        $this->post("/api/v1/shipments/{$s->id}/pre-inspection", [
            'answers' => json_encode($answers), 'photos' => [UploadedFile::fake()->createWithContent('a.png', base64_decode(self::PNG))],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('status', 'draft');

        $this->assertSame('fail', $s->inspections()->first()->result);
        $this->postJson("/api/v1/shipments/{$s->id}/ship")->assertStatus(422);
        $this->assertDatabaseHas('system_notifications', ['type' => 'shipment_pre_fail']);
    }

    public function test_non_image_upload_is_never_stored(): void
    {
        $this->as('admin');
        $s = $this->shipment('draft', ['Metal']);
        $this->post("/api/v1/shipments/{$s->id}/pre-inspection", [
            'answers' => json_encode($this->passAll($s, 'pre')),
            'photos' => [UploadedFile::fake()->createWithContent('x.png', '<?php echo 1;')],
        ], ['Accept' => 'application/json']);

        // Whether the validator or the service catches it, a disguised file must not end up on disk.
        $this->assertSame(0, \App\Models\ShipmentInspectionPhoto::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_ship_requires_a_passed_pre_check_and_then_publishes_to_field(): void
    {
        $this->as('admin');
        $s = $this->shipment();
        $this->postJson("/api/v1/shipments/{$s->id}/ship")->assertStatus(422);

        // The manual ship step is gone for now: a completed pre-check ships the load by itself.
        $this->post("/api/v1/shipments/{$s->id}/pre-inspection", ['answers' => json_encode($this->passAll($s, 'pre'))], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('status', 'shipped');
        $this->assertNotNull($s->fresh()->shipped_at);

        $this->artisan('fleet:sync-out')->assertSuccessful();
        $row = DB::connection('fieldsync')->table('fa_shipments')->where('shipment_number', $s->shipment_number)->first();
        $this->assertEquals(1, $row->is_active);
        $this->assertStringContainsString('Tower', $row->job_label);
        $list = json_decode($row->checklist, true);
        $this->assertCount(1, $list);   // one flat list, however many categories are on the truck
        $labels = array_column($list[0]['items'], 'label');
        $this->assertSame($labels, array_unique($labels));
        $this->assertArrayNotHasKey('critical', $list[0]['items'][0]);   // criticality never leaves ForgeDesk
    }

    public function test_open_shipments_are_published_with_status_and_both_checklists_and_closed_ones_hidden(): void
    {
        $draft = $this->shipment('draft');
        $shipped = $this->shipment('shipped');
        $gone = $this->shipment('cancelled');
        $this->artisan('fleet:sync-out')->assertSuccessful();
        $remote = DB::connection('fieldsync')->table('fa_shipments');
        $this->assertEqualsCanonicalizing([$draft->shipment_number, $shipped->shipment_number], $remote->pluck('shipment_number')->all());

        $row = DB::connection('fieldsync')->table('fa_shipments')->where('shipment_number', $draft->shipment_number)->first();
        $this->assertSame('draft', $row->status);
        $this->assertNotEmpty(json_decode($row->pre_checklist, true));
        $this->assertNotEmpty(json_decode($row->checklist, true));
        $this->assertArrayNotHasKey('critical', json_decode($row->pre_checklist, true)[0]['items'][0]);

        $shipped->update(['status' => 'delivered']);
        $this->artisan('fleet:sync-out')->assertSuccessful();
        $this->assertEquals(0, DB::connection('fieldsync')->table('fa_shipments')->where('shipment_number', $shipped->shipment_number)->value('is_active'));
    }

    /** A draft carrying one of a work order's two elevations, tagged partial. */
    private function workOrderShipment(): Shipment
    {
        $job = BusinessJob::create(['job_number' => '2001', 'job_name' => 'Tower', 'status' => 'active']);
        $wo = \App\Models\FdWorkOrder::create(['business_job_id' => $job->id, 'release_number' => 1, 'release_code' => '1B']);
        $s = Shipment::where('work_order_id', $wo->id)->sole();
        $on = \App\Models\FdWoElevation::create(['work_order_id' => $wo->id, 'elevation_tag' => 'E1', 'quantity' => 2]);
        $off = \App\Models\FdWoElevation::create(['work_order_id' => $wo->id, 'elevation_tag' => 'E2', 'quantity' => 1]);
        $s->elevations()->detach($off->id);
        $s->elevations()->updateExistingPivot($on->id, ['partial' => true, 'partial_note' => 'office only']);

        return $s;
    }

    public function test_work_orders_and_the_elevations_on_the_load_are_published_and_refreshed(): void
    {
        $s = $this->workOrderShipment();
        $published = fn () => json_decode(DB::connection('fieldsync')->table('fa_shipments')->where('shipment_number', $s->shipment_number)->value('work_orders'), true);

        $this->artisan('fleet:sync-out')->assertSuccessful();
        $this->assertSame([['tag' => 'WO 1B', 'job_number' => '2001', 'elevations' => [
            ['tag' => 'E1', 'type' => null, 'quantity' => 2, 'partial' => true],
        ]]], $published());

        $s->elevations()->detach();
        $this->artisan('fleet:sync-out')->assertSuccessful();
        $this->assertSame([], $published()[0]['elevations']);
    }

    public function test_the_latest_pre_trip_result_is_published_for_the_shipment_card(): void
    {
        $this->as('admin');
        $s = $this->shipment('draft', ['Glass']);
        $published = function () use ($s) {
            $this->artisan('fleet:sync-out')->assertSuccessful();

            return json_decode((string) DB::connection('fieldsync')->table('fa_shipments')->where('shipment_number', $s->shipment_number)->value('pre_trip'), true);
        };
        $this->assertNull($published());

        $answers = $this->passAll($s, 'pre');
        $answers[$this->criterion('No chips, cracks or edge damage', 'pre')->itemId()] = ['value' => 'fail', 'photos' => [0]];
        $this->post("/api/v1/shipments/{$s->id}/pre-inspection", [
            'answers' => json_encode($answers), 'photos' => [UploadedFile::fake()->createWithContent('a.png', base64_decode(self::PNG))],
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame('failed', $published()['result']);

        $this->post("/api/v1/shipments/{$s->id}/pre-inspection", ['answers' => json_encode($this->passAll($s, 'pre'))], ['Accept' => 'application/json'])->assertCreated();
        $row = $published();
        $this->assertSame('passed', $row['result']);
        $this->assertNotEmpty($row['by']);
        $this->assertNotEmpty($row['at']);
    }

    public function test_shipment_notes_are_published_and_a_field_db_without_the_column_still_syncs(): void
    {
        $s = $this->shipment('draft');
        $s->update(['notes' => 'Call the site before arriving.']);
        $published = fn () => DB::connection('fieldsync')->table('fa_shipments')->where('shipment_number', $s->shipment_number);

        $this->artisan('fleet:sync-out')->assertSuccessful();
        $this->assertSame('Call the site before arriving.', $published()->value('notes'));

        DB::connection('fieldsync')->getSchemaBuilder()->table('fa_shipments', fn ($t) => $t->dropColumn('notes'));
        $this->artisan('fleet:sync-out')->assertSuccessful();
        $this->assertSame(1, $published()->count());
    }

    public function test_a_field_db_without_the_pre_trip_column_still_syncs(): void
    {
        DB::connection('fieldsync')->getSchemaBuilder()->table('fa_shipments', fn ($t) => $t->dropColumn('pre_trip'));
        $s = $this->shipment('draft');

        $this->artisan('fleet:sync-out')->assertSuccessful();

        $this->assertSame(1, DB::connection('fieldsync')->table('fa_shipments')->where('shipment_number', $s->shipment_number)->count());
    }

    public function test_a_field_db_without_the_work_orders_column_still_syncs(): void
    {
        DB::connection('fieldsync')->getSchemaBuilder()->table('fa_shipments', fn ($t) => $t->dropColumn('work_orders'));
        $s = $this->workOrderShipment();

        $this->artisan('fleet:sync-out')->assertSuccessful();

        $this->assertSame(1, DB::connection('fieldsync')->table('fa_shipments')->where('shipment_number', $s->shipment_number)->count());
    }

    public function test_jobs_types_and_user_permissions_are_published(): void
    {
        BusinessJob::create(['job_number' => 'A-77', 'job_name' => 'Open job', 'status' => 'active']);
        BusinessJob::create(['job_number' => 'A-78', 'job_name' => 'Done job', 'status' => 'completed']);
        $u = $this->as('office_staff');
        $u->update(['mobile_app_access' => true, 'must_change_password' => false]);
        $this->artisan('fleet:sync-out')->assertSuccessful();

        $this->assertSame(['A-77'], DB::connection('fieldsync')->table('fa_jobs')->where('is_active', 1)->pluck('job_number')->all());
        $this->assertContains('Metal', DB::connection('fieldsync')->table('fa_shipment_types')->where('is_active', 1)->pluck('name')->all());
        $perms = json_decode(DB::connection('fieldsync')->table('fa_users')->where('forgedesk_user_id', $u->id)->value('permissions'), true);
        $this->assertEqualsCanonicalizing(['shipments.view', 'shipments.manage', 'shipments.inspect', 'box.labels'], $perms);
    }

    private function phoneSubmit(string $kind, string $number, array $payload, ?int $userId): string
    {
        $uuid = (string) \Illuminate\Support\Str::uuid();
        DB::connection('fieldsync')->table('fa_submissions')->insert([
            'submission_uuid' => $uuid, 'kind' => $kind, 'asset_number' => $number, 'submitted_by' => 'Phone User',
            'submitted_by_user_id' => $userId, 'submitted_at' => now()->toDateTimeString(), 'payload' => json_encode($payload),
        ]);

        return $uuid;
    }

    private function mobileUser(string $role): User
    {
        $u = $this->as($role);
        $u->update(['mobile_app_access' => true]);

        return $u->fresh();
    }

    public function test_a_shipment_added_on_the_phone_arrives_as_a_pending_request(): void
    {
        $u = $this->mobileUser('office_staff');
        $j1 = BusinessJob::create(['job_number' => 'B-1', 'job_name' => 'One', 'status' => 'active']);
        $j2 = BusinessJob::create(['job_number' => 'B-2', 'job_name' => 'Two', 'status' => 'active']);
        $glass = ShipmentType::where('name', 'Glass')->value('id');

        $uuid = $this->phoneSubmit('shipment_create', 'NEW-ABC123', [
            'job_numbers' => ['B-1', 'B-2', 'ZZ-9'], 'ship_date' => '2026-12-01', 'destination' => 'Dock 4', 'carrier' => 'Sam',
            'loads' => [['type_id' => $glass, 'piece_count' => 6]],
        ], $u->id);
        $this->artisan('fleet:sync-in')->assertSuccessful();

        $log = \App\Models\FieldSyncLog::where('submission_uuid', $uuid)->first();
        $this->assertSame('ingested', $log->status);
        $this->assertSame('shipment_request', $log->target_type);
        $this->assertSame(0, Shipment::count(), 'no shipment until it is approved');

        $r = \App\Models\ShipmentRequest::findOrFail($log->target_id);
        $this->assertSame('pending', $r->status);
        $this->assertSame('field', $r->source);
        $this->assertSame($u->id, $r->requested_by);
        $this->assertStringContainsString('ZZ-9', $r->notes);   // unmatched job is noted, not guessed

        // Listed with the other pending requests, with every job.
        $this->as('admin');
        $listed = collect($this->getJson('/api/v1/shipment-requests?status=pending')->assertOk()->json())->firstWhere('id', $r->id);
        $this->assertEqualsCanonicalizing(['B-1', 'B-2'], array_column($listed['jobs'], 'job_number'));
        $this->assertSame(['Glass × 6'], $listed['load_lines']);

        // Approving builds the shipment from everything the phone sent.
        $id = $this->postJson("/api/v1/shipment-requests/{$r->id}/approve")->assertOk()->json('shipment_id');
        $s = Shipment::findOrFail($id);
        $this->assertSame('draft', $s->status);
        $this->assertEqualsCanonicalizing([$j1->id, $j2->id], $s->jobs()->pluck('business_jobs.id')->all());
        $this->assertSame(6, $s->loads()->first()->piece_count);
        $this->assertSame('2026-12-01', $s->ship_date->toDateString());
        $this->assertSame('Sam', $s->carrier);
        $this->assertSame('Dock 4', $s->destination);
        $this->assertSame($u->id, $s->created_by);
    }

    public function test_a_phone_shipment_without_a_date_is_an_unscheduled_request(): void
    {
        $u = $this->mobileUser('office_staff');
        $glass = ShipmentType::where('name', 'Glass')->value('id');
        $uuid = $this->phoneSubmit('shipment_create', 'NEW-NODATE', ['loads' => [['type_id' => $glass]]], $u->id);
        $this->artisan('fleet:sync-in')->assertSuccessful();

        $r = \App\Models\ShipmentRequest::findOrFail(\App\Models\FieldSyncLog::where('submission_uuid', $uuid)->value('target_id'));
        $this->assertNull($r->requested_date);

        $this->as('admin');
        $s = Shipment::findOrFail($this->postJson("/api/v1/shipment-requests/{$r->id}/approve")->assertOk()->json('shipment_id'));
        $this->assertNull($s->ship_date);
        $this->assertNull($s->loads()->first()->piece_count);
    }

    public function test_phone_actions_need_the_matching_forgedesk_permission(): void
    {
        $viewer = $this->mobileUser('viewer');
        $glass = ShipmentType::where('name', 'Glass')->value('id');
        $create = $this->phoneSubmit('shipment_create', 'NEW-X', ['loads' => [['type_id' => $glass]]], $viewer->id);
        $noUser = $this->phoneSubmit('shipment_create', 'NEW-Y', ['loads' => [['type_id' => $glass]]], null);
        $s = $this->shipment('draft');
        $pre = $this->phoneSubmit('shipment_precheck', $s->shipment_number, ['items' => [['item_id' => 1, 'value' => 'pass']]], $viewer->id);
        $this->artisan('fleet:sync-in')->assertSuccessful();

        foreach ([$create, $noUser, $pre] as $uuid) {
            $this->assertSame('rejected', \App\Models\FieldSyncLog::where('submission_uuid', $uuid)->value('status'));
        }
        $this->assertSame(1, Shipment::count());   // only the helper's draft; nothing was created
        $this->assertSame(0, \App\Models\ShipmentRequest::count());
        $this->assertSame(0, $s->inspections()->count());
    }

    public function test_phone_pre_check_moves_the_shipment_and_reschedule_only_while_open(): void
    {
        $u = $this->mobileUser('office_staff');
        $s = $this->shipment('draft', ['Glass']);
        $items = collect(app(\App\Services\Shipping\ShipmentInspectionService::class)->items($s, 'pre'))
            ->map(fn ($i, $id) => ['item_id' => $id, 'value' => $i->input_type === 'number' ? '4' : ($i->input_type === 'pass_fail' ? 'pass' : 'x')])->values()->all();

        $move = $this->phoneSubmit('shipment_reschedule', $s->shipment_number, ['ship_date' => '2026-12-24'], $u->id);
        $this->artisan('fleet:sync-in')->assertSuccessful();
        $pre = $this->phoneSubmit('shipment_precheck', $s->shipment_number, ['items' => $items], $u->id);
        $this->artisan('fleet:sync-in')->assertSuccessful();
        $this->assertSame('ingested', \App\Models\FieldSyncLog::where('submission_uuid', $pre)->value('status'));
        $this->assertSame('ingested', \App\Models\FieldSyncLog::where('submission_uuid', $move)->value('status'));
        $s->refresh();
        $this->assertSame('shipped', $s->status);   // a completed pre-check ships the load
        // Office staff can't approve dates: the phone's move is a pending request, not a new date
        // (shipping stamped today's date on it).
        $this->assertNotSame('2026-12-24', $s->ship_date?->toDateString());
        $before = $s->ship_date?->toDateString();
        $this->assertSame('2026-12-24', \App\Models\ShipmentRequest::where('shipment_id', $s->id)->where('kind', 'reschedule')->first()->requested_date->toDateString());
        $this->assertSame('pre', $s->inspections()->first()->phase);

        $s->update(['status' => 'shipped']);
        $late = $this->phoneSubmit('shipment_reschedule', $s->shipment_number, ['ship_date' => '2027-01-01'], $u->id);
        $this->artisan('fleet:sync-in')->assertSuccessful();
        $this->assertSame('needs_review', \App\Models\FieldSyncLog::where('submission_uuid', $late)->value('status'));
        $this->assertSame($before, $s->fresh()->ship_date?->toDateString());
    }

    public function test_a_load_marked_partial_on_the_phone_adds_a_draft_trip_after_it_on_the_same_day(): void
    {
        $u = $this->mobileUser('office_staff');
        $s = $this->workOrderShipment();
        $s->update(['ship_date' => '2026-12-14', 'notes' => 'Call ahead', 'carrier' => 'Dave', 'destination' => 'Site 1', 'status' => 'pre_check_done']);
        $s->loads()->create(['shipment_type_id' => ShipmentType::where('name', 'Glass')->value('id'), 'description' => 'Crated', 'piece_count' => 6]);
        $other = Shipment::create(['shipment_number' => Shipment::nextNumber(), 'status' => 'draft', 'ship_date' => '2026-12-14']);
        $s->update(['queue_position' => 1]);
        $other->update(['queue_position' => 2]);
        $elevation = $s->elevations()->sole();
        $s->elevations()->updateExistingPivot($elevation->id, ['partial' => false, 'partial_note' => null]);

        $uuid = $this->phoneSubmit('shipment_partial', $s->shipment_number, ['note' => 'Glass left'], $u->id);
        $this->artisan('fleet:sync-in')->assertSuccessful();
        $this->assertSame('ingested', \App\Models\FieldSyncLog::where('submission_uuid', $uuid)->value('status'));

        $new = Shipment::where('work_order_id', $s->work_order_id)->where('id', '!=', $s->id)->sole();
        $this->assertSame('draft', $new->status);
        $this->assertSame('2026-12-14', $new->ship_date->toDateString());
        $this->assertSame(['Call ahead', 'Dave', 'Site 1'], [$new->notes, $new->carrier, $new->destination]);
        $this->assertEquals($s->jobs()->pluck('business_jobs.id'), $new->jobs()->pluck('business_jobs.id'));
        $glass = $new->loads()->where('shipment_type_id', ShipmentType::where('name', 'Glass')->value('id'))->sole();
        $this->assertSame('Crated', $glass->description);
        $this->assertNull($glass->piece_count);   // counts belong to the trip they were counted on
        // Every elevation rides on both: partial here, still to come on the new trip.
        $this->assertSame([$elevation->id], $new->elevations()->pluck('fd_wo_elevations.id')->all());
        $pivot = $s->elevations()->sole()->pivot;
        $this->assertTrue((bool) $pivot->partial);
        $this->assertStringContainsString('Glass left', $pivot->partial_note);
        $this->assertStringContainsString($new->shipment_number, $pivot->partial_note);
        $this->assertSame('pre_check_done', $s->fresh()->status);
        // Right after the trip it came from.
        $this->assertSame([$s->id, $new->id, $other->id], Shipment::whereDate('ship_date', '2026-12-14')->queueOrder()->pluck('id')->all());
        $this->assertSame(['Trip 1 of 2', 'Trip 2 of 2'], array_values(app(\App\Services\Shipping\WorkOrderShipmentService::class)->tripLabels(collect([$s, $new]))));

        // A second phone marking the same load doesn't add a third trip.
        $again = $this->phoneSubmit('shipment_partial', $s->shipment_number, [], $u->id);
        $this->artisan('fleet:sync-in')->assertSuccessful();
        $this->assertSame('needs_review', \App\Models\FieldSyncLog::where('submission_uuid', $again)->value('status'));
        $this->assertSame(2, Shipment::where('work_order_id', $s->work_order_id)->count());

        // When the first trip ships, nothing more is carried over: the rest is already on trip 2.
        $s->update(['status' => 'shipped']);
        $this->assertSame(2, Shipment::where('work_order_id', $s->work_order_id)->count());
    }

    public function test_partial_loads_without_a_work_order_are_numbered_as_trips(): void
    {
        $u = $this->mobileUser('office_staff');
        $s = $this->shipment('draft', ['Glass']);
        $s->update(['ship_date' => '2026-12-15']);
        $this->phoneSubmit('shipment_partial', $s->shipment_number, [], $u->id);
        $this->artisan('fleet:sync-in')->assertSuccessful();
        $second = Shipment::where('id', '!=', $s->id)->sole();
        // The second card can be split again: still one group, numbered from the first.
        $this->phoneSubmit('shipment_partial', $second->shipment_number, [], $u->id);
        $this->artisan('fleet:sync-in')->assertSuccessful();
        $third = Shipment::whereNotIn('id', [$s->id, $second->id])->sole();

        $this->assertSame([$s->id, $s->id, $s->id], [$s->fresh()->trip_group_id, $second->fresh()->trip_group_id, $third->trip_group_id]);
        $this->assertSame('Trip 2 of 3', $this->getJson("/api/v1/shipments/{$second->id}")->assertOk()->json('trip'));
        $queue = collect($this->getJson('/api/v1/shipments/queue?from=2026-12-14')->assertOk()->json('shipments'))->pluck('trip', 'id');
        $this->assertSame(['Trip 1 of 3', 'Trip 2 of 3', 'Trip 3 of 3'], [$queue[$s->id], $queue[$second->id], $queue[$third->id]]);

        // A cancelled trip drops out of the count; an unrelated shipment has no trip label.
        $third->update(['status' => 'cancelled']);
        $other = $this->shipment('draft', ['Glass']);
        $labels = app(\App\Services\Shipping\WorkOrderShipmentService::class)->tripLabels(collect([$s->fresh(), $other]));
        $this->assertSame('Trip 1 of 2', $labels[$s->id]);
        $this->assertArrayNotHasKey($other->id, $labels);
    }

    public function test_marking_a_load_partial_needs_access_and_an_open_shipment(): void
    {
        $viewer = $this->mobileUser('viewer');
        $s = $this->shipment('draft', ['Glass']);
        $denied = $this->phoneSubmit('shipment_partial', $s->shipment_number, [], $viewer->id);
        $done = $this->shipment('delivered', ['Glass']);
        $closed = $this->phoneSubmit('shipment_partial', $done->shipment_number, [], $this->mobileUser('office_staff')->id);
        $this->artisan('fleet:sync-in')->assertSuccessful();
        $this->assertSame('rejected', \App\Models\FieldSyncLog::where('submission_uuid', $denied)->value('status'));
        $this->assertSame('needs_review', \App\Models\FieldSyncLog::where('submission_uuid', $closed)->value('status'));
        $this->assertSame(2, Shipment::count());
    }

    public function test_elevations_not_complete_on_the_work_order_are_tagged_partial_when_the_load_leaves(): void
    {
        $this->as('admin');
        $job = BusinessJob::create(['job_number' => '2002', 'job_name' => 'Annex', 'status' => 'active']);
        $wo = \App\Models\FdWorkOrder::create(['business_job_id' => $job->id, 'release_number' => 1, 'release_code' => '1A']);
        $s = Shipment::where('work_order_id', $wo->id)->sole();
        $done = \App\Models\FdWoElevation::create(['work_order_id' => $wo->id, 'elevation_tag' => 'E1', 'quantity' => 1, 'date_completed' => '2026-12-01']);
        $open = \App\Models\FdWoElevation::create(['work_order_id' => $wo->id, 'elevation_tag' => 'E2', 'quantity' => 1]);
        $s->update(['status' => 'pre_check_done']);

        $this->postJson("/api/v1/shipments/{$s->id}/ship")->assertOk();

        $pivots = $s->elevations()->get()->keyBy('id');
        $this->assertFalse((bool) $pivots[$done->id]->pivot->partial);
        $this->assertTrue((bool) $pivots[$open->id]->pivot->partial);
        $this->assertSame(\App\Services\Shipping\WorkOrderShipmentService::INCOMPLETE_NOTE, $pivots[$open->id]->pivot->partial_note);
        $next = Shipment::where('work_order_id', $wo->id)->where('id', '!=', $s->id)->sole();
        $this->assertSame('draft', $next->status);
        $this->assertSame([$open->id], $next->elevations()->pluck('fd_wo_elevations.id')->all());

        $this->assertSame(['WO 1A'], $this->getJson("/api/v1/shipments/{$s->id}")->assertOk()->json('work_orders'));
        $detail = $this->getJson("/api/v1/shipments/{$s->id}")->assertOk()->json('elevations');
        $row = collect($detail)->firstWhere('id', $open->id);
        $this->assertFalse($row['complete']);
        $this->assertSame([['id' => $next->id, 'number' => $next->shipment_number]], $row['continues_on']);
    }

    public function test_verifying_tags_the_ticked_incomplete_elevations_and_carries_them_to_a_new_card(): void
    {
        $this->as('admin');
        $job = BusinessJob::create(['job_number' => '2003', 'job_name' => 'Annex', 'status' => 'active']);
        $wo = \App\Models\FdWorkOrder::create(['business_job_id' => $job->id, 'release_number' => 1, 'release_code' => '1A']);
        $s = Shipment::where('work_order_id', $wo->id)->sole();
        $a = \App\Models\FdWoElevation::create(['work_order_id' => $wo->id, 'elevation_tag' => 'E1', 'quantity' => 1]);
        $b = \App\Models\FdWoElevation::create(['work_order_id' => $wo->id, 'elevation_tag' => 'E2', 'quantity' => 1]);
        // Shipped before tagging existed (no status change through the model hook), now waiting on the office.
        DB::table('shipments')->where('id', $s->id)->update(['status' => 'awaiting_verification', 'shipped_at' => now()]);

        $this->postJson("/api/v1/shipments/{$s->id}/verify", ['partial_elevation_ids' => [$a->id]])->assertOk();

        $this->assertSame('delivered', $s->fresh()->status);
        $pivots = $s->elevations()->get()->keyBy('id');
        $this->assertTrue((bool) $pivots[$a->id]->pivot->partial);
        $this->assertFalse((bool) $pivots[$b->id]->pivot->partial);   // unticked: it was fully delivered
        $next = Shipment::where('work_order_id', $wo->id)->where('id', '!=', $s->id)->sole();
        $this->assertSame([$a->id], $next->elevations()->pluck('fd_wo_elevations.id')->all());
    }

    private function fieldSubmit(Shipment $s, array $items, array $extra = [], ?string $uuid = null): string
    {
        $uuid ??= (string) \Illuminate\Support\Str::uuid();
        DB::connection('fieldsync')->table('fa_submissions')->insert([
            'submission_uuid' => $uuid, 'kind' => 'shipment_inspection', 'asset_number' => $extra['number'] ?? $s->shipment_number,
            'submitted_by' => 'Crew Lead', 'submitted_at' => now()->toDateTimeString(),
            'payload' => json_encode(['notes' => 'on site', 'items' => $items] + array_intersect_key($extra, ['ticket_photos' => 1, 'signature_photo' => 1, 'signed_by' => 1])),
        ]);

        return $uuid;
    }

    private function postItems(Shipment $s, string $result = 'pass'): array
    {
        $items = [];
        foreach (app(\App\Services\Shipping\ShipmentInspectionService::class)->items($s, 'post') as $id => $i) {
            $items[] = ['item_id' => $id, 'value' => $i->input_type === 'number' ? '4' : $result];
        }

        return $items;
    }

    public function test_field_post_inspection_is_ingested_with_photos_and_marks_delivered(): void
    {
        $s = $this->shipment('shipped');
        $items = $this->postItems($s);
        $items[0]['photos'] = [0];
        $uuid = $this->fieldSubmit($s, $items);
        DB::connection('fieldsync')->table('fa_photos')->insert(['submission_uuid' => $uuid, 'filename' => 'p.png', 'data_b64' => self::PNG]);

        $this->artisan('fleet:sync-in')->assertSuccessful();

        $this->assertSame('ingested', FieldSyncLog::where('submission_uuid', $uuid)->value('status'));
        $this->assertSame('awaiting_verification', $s->fresh()->status);
        $insp = $s->inspections()->where('phase', 'post')->first();
        $this->assertSame('field_app', $insp->source);
        $this->assertSame('Crew Lead', $insp->submitted_by_external);
        $this->assertSame(1, $insp->photos()->whereNotNull('item_id')->count());
        $this->assertSame(0, DB::connection('fieldsync')->table('fa_photos')->count());
    }

    public function test_signed_ticket_photos_from_the_post_trip_are_filed_as_ticket_documents(): void
    {
        Storage::fake('local');
        $s = $this->shipment('shipped');
        $items = $this->postItems($s);
        $items[0]['photos'] = [0, 1];
        // Load photos 0 and 1, then the ticket at 2.
        $uuid = $this->fieldSubmit($s, $items, ['ticket_photos' => [2]]);
        foreach (['a.png', 'b.png', 'ticket.png'] as $name) {
            DB::connection('fieldsync')->table('fa_photos')->insert(['submission_uuid' => $uuid, 'filename' => $name, 'data_b64' => self::PNG]);
        }

        $this->artisan('fleet:sync-in')->assertSuccessful();

        $this->assertSame('ingested', FieldSyncLog::where('submission_uuid', $uuid)->value('status'));
        $insp = $s->inspections()->where('phase', 'post')->first();
        $this->assertSame(2, $insp->photos()->count(), 'the ticket is not an inspection photo');
        $this->assertSame(2, $insp->photos()->whereNotNull('item_id')->count(), 'the answer keeps both load photos');
        $doc = $s->documents()->sole();
        $this->assertSame('signed_ticket', $doc->kind);
        Storage::disk('local')->assertExists($doc->file_path);
    }

    public function test_the_receivers_signature_from_the_post_trip_is_kept_on_the_inspection(): void
    {
        Storage::fake('local');
        $s = $this->shipment('shipped');
        $items = $this->postItems($s);
        $items[0]['photos'] = [0];
        // Load photo 0, ticket at 1, signature at 2.
        $uuid = $this->fieldSubmit($s, $items, ['ticket_photos' => [1], 'signature_photo' => 2, 'signed_by' => 'Pat Doe']);
        foreach (['a.png', 'ticket.png', 'signature.png'] as $name) {
            DB::connection('fieldsync')->table('fa_photos')->insert(['submission_uuid' => $uuid, 'filename' => $name, 'data_b64' => self::PNG]);
        }

        $this->artisan('fleet:sync-in')->assertSuccessful();

        $this->assertSame('ingested', FieldSyncLog::where('submission_uuid', $uuid)->value('status'));
        $insp = $s->inspections()->where('phase', 'post')->first();
        $this->assertSame('Pat Doe', $insp->signed_by_name);
        Storage::disk('local')->assertExists($insp->signature_path);
        $this->assertSame(1, $insp->photos()->count(), 'the signature is not an inspection photo');
        $this->assertSame(1, $s->documents()->count(), 'nor a ticket document');

        $this->as('admin');
        $this->get("/api/v1/shipments/{$s->id}/inspections/{$insp->id}/signature")->assertOk();
        $this->getJson("/api/v1/shipments/{$s->id}")->assertJsonPath('inspections.0.has_signature', true)
            ->assertJsonPath('inspections.0.signed_by_name', 'Pat Doe')->assertJsonMissingPath('inspections.0.signature_path');
    }

    public function test_office_delivery_can_carry_the_receivers_signature_which_needs_a_name(): void
    {
        Storage::fake('local');
        $this->as('admin');
        $s = $this->shipment('shipped');
        $answers = json_encode($this->passAll($s, 'post'));
        $sig = fn () => UploadedFile::fake()->createWithContent('signature.png', base64_decode(self::PNG));

        $this->post("/api/v1/shipments/{$s->id}/post-inspection", ['answers' => $answers, 'signature' => $sig()],
            ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('signed_by');

        $this->post("/api/v1/shipments/{$s->id}/post-inspection", ['answers' => $answers, 'signature' => $sig(), 'signed_by' => ' Sam Lee '],
            ['Accept' => 'application/json'])->assertCreated();

        $insp = $s->inspections()->where('phase', 'post')->sole();
        $this->assertSame('Sam Lee', $insp->signed_by_name);
        Storage::disk('local')->assertExists($insp->signature_path);
        $this->assertSame(0, $insp->photos()->count());
    }

    public function test_office_can_record_a_delivery_with_photos_and_it_marks_delivered(): void
    {
        $this->as('admin');
        $s = $this->shipment('shipped');
        $answers = $this->passAll($s, 'post');
        $answers[array_key_first($answers)]['photos'] = [0];

        $this->post("/api/v1/shipments/{$s->id}/post-inspection", [
            'answers' => json_encode($answers), 'notes' => 'Received by foreman',
            'photos' => [UploadedFile::fake()->createWithContent('a.png', base64_decode(self::PNG))],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('status', 'awaiting_verification');

        $insp = $s->inspections()->where('phase', 'post')->first();
        $this->assertSame('office', $insp->source);
        $this->assertSame(1, $insp->photos()->count());

        // Already recorded: a second one is refused.
        $this->postJson("/api/v1/shipments/{$s->id}/post-inspection", ['answers' => json_encode($answers)])->assertStatus(422);
    }

    public function test_office_delivery_with_damage_flags_issues_and_needs_permission_and_shipped_status(): void
    {
        $s = $this->shipment('shipped', ['Glass']);
        $answers = $this->passAll($s, 'post');
        $damage = $this->criterion('No broken or chipped lites', 'post')->itemId();
        $answers[$damage] = ['value' => 'fail', 'comment' => 'Two lites cracked', 'photos' => [0]];

        $this->as('viewer');
        $this->postJson("/api/v1/shipments/{$s->id}/post-inspection", ['answers' => json_encode($answers)])->assertForbidden();

        $this->as('admin');
        $draft = $this->shipment('draft');
        $this->postJson("/api/v1/shipments/{$draft->id}/post-inspection", ['answers' => json_encode($this->passAll($draft, 'post'))])->assertStatus(422);

        $this->post("/api/v1/shipments/{$s->id}/post-inspection", [
            'answers' => json_encode($answers),
            'photos' => [UploadedFile::fake()->createWithContent('d.png', base64_decode(self::PNG))],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('status', 'awaiting_verification');
        $this->assertDatabaseHas('system_notifications', ['type' => 'shipment_post_issues']);
    }

    public function test_field_failure_flags_delivery_issues_and_alerts(): void
    {
        $s = $this->shipment('shipped', ['Glass']);
        $items = $this->postItems($s);
        $damage = $this->criterion('No broken or chipped lites', 'post')->itemId();
        foreach ($items as &$i) {
            if ($i['item_id'] === $damage) {
                $i['value'] = 'fail';
            }
        }
        $this->fieldSubmit($s, $items);
        $this->artisan('fleet:sync-in')->assertSuccessful();

        $this->assertSame('awaiting_verification', $s->fresh()->status);
        $this->assertSame('fail', $s->inspections()->first()->result);   // criticality came from ForgeDesk, not the client
        $this->assertDatabaseHas('system_notifications', ['type' => 'shipment_post_issues']);
    }

    public function test_field_submission_is_idempotent(): void
    {
        $s = $this->shipment('shipped');
        $uuid = $this->fieldSubmit($s, $this->postItems($s));
        $this->artisan('fleet:sync-in')->assertSuccessful();
        DB::connection('fieldsync')->table('fa_submissions')->update(['ingested_at' => null]);   // replay
        $this->artisan('fleet:sync-in')->assertSuccessful();

        $this->assertSame(1, $s->inspections()->where('phase', 'post')->count());
        $this->assertSame(1, FieldSyncLog::where('submission_uuid', $uuid)->count());
    }

    public function test_field_submission_for_unknown_or_unshipped_shipment_is_not_applied(): void
    {
        $draft = $this->shipment('draft');
        $u1 = $this->fieldSubmit($draft, $this->postItems($draft));
        $u2 = $this->fieldSubmit($draft, $this->postItems($draft), ['number' => 'SHP-99999']);
        $this->artisan('fleet:sync-in')->assertSuccessful();

        $this->assertSame('needs_review', FieldSyncLog::where('submission_uuid', $u1)->value('status'));
        $this->assertSame('rejected', FieldSyncLog::where('submission_uuid', $u2)->value('status'));
        $this->assertSame(0, $draft->inspections()->count());
        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_field_submission_with_bad_answers_is_rejected(): void
    {
        $s = $this->shipment('shipped');
        $u = $this->fieldSubmit($s, [['item_id' => 999999, 'value' => 'pass']]);
        $this->artisan('fleet:sync-in')->assertSuccessful();
        $this->assertSame('rejected', FieldSyncLog::where('submission_uuid', $u)->value('status'));
        $this->assertSame('shipped', $s->fresh()->status);
    }

    public function test_queue_lists_window_past_due_and_unscheduled_but_not_cancelled(): void
    {
        $this->as('admin');
        $in = $this->shipment('draft');
        $in->update(['ship_date' => now()->addDays(2)->toDateString()]);
        $late = $this->shipment('pre_check_done');
        $late->update(['ship_date' => now()->subDays(20)->toDateString()]);
        $none = $this->shipment('draft');
        $gone = $this->shipment('cancelled');
        $old = $this->shipment('delivered');
        $old->update(['ship_date' => now()->subDays(20)->toDateString()]);

        $res = $this->getJson('/api/v1/shipments/queue?from='.now()->startOfWeek()->toDateString())->assertOk();
        $numbers = collect($res->json('shipments'))->pluck('shipment_number');
        $this->assertEqualsCanonicalizing([$in->shipment_number, $late->shipment_number, $none->shipment_number], $numbers->all());
        $this->assertFalse(collect($res->json('shipments'))->firstWhere('shipment_number', $in->shipment_number)['jobs'] === []);
    }

    public function test_queue_and_shipment_carry_the_drop_off_name_for_cards_without_a_job(): void
    {
        $this->as('admin');
        $s = Shipment::create(['shipment_number' => Shipment::nextNumber(), 'status' => 'draft', 'dropoff_location_id' => $this->places()['dropoff_location_id']]);

        $row = collect($this->getJson('/api/v1/shipments/queue?from='.now()->startOfWeek()->toDateString())->assertOk()->json('shipments'))
            ->firstWhere('id', $s->id);
        $this->assertSame([], $row['jobs']);
        $this->assertSame('Vos - Lansing', $row['dropoff_name']);
        $this->assertSame('Vos - Lansing', $this->getJson("/api/v1/shipments/{$s->id}")->assertOk()->json('dropoff_location.name'));
    }

    public function test_dragging_reschedules_only_shipments_that_have_not_left(): void
    {
        $this->as('admin');
        $s = $this->shipment('pre_check_done');
        $date = now()->addDays(3)->toDateString();
        $this->patchJson("/api/v1/shipments/{$s->id}/schedule", ['ship_date' => $date])->assertOk();
        $this->assertSame($date, $s->fresh()->ship_date->toDateString());

        $this->patchJson("/api/v1/shipments/{$s->id}/schedule", ['ship_date' => null])->assertOk();
        $this->assertNull($s->fresh()->ship_date);

        $s->update(['status' => 'shipped']);
        $this->patchJson("/api/v1/shipments/{$s->id}/schedule", ['ship_date' => $date])->assertStatus(422);
        $this->patchJson("/api/v1/shipments/{$s->id}/schedule", [])->assertStatus(422);   // ship_date must be present (null clears)
    }

    public function test_scheduling_requires_manage_permission(): void
    {
        $s = $this->shipment('draft');
        $this->as('viewer');
        $this->patchJson("/api/v1/shipments/{$s->id}/schedule", ['ship_date' => now()->toDateString()])->assertForbidden();
    }

    public function test_jobs_list_carries_shipment_counts(): void
    {
        $this->as('admin');
        $a = $this->shipment('shipped');
        $b = $this->shipment('cancelled');
        $jobId = $a->jobs()->value('business_jobs.id');
        $b->jobs()->sync([$jobId]);
        $row = collect($this->getJson('/api/v1/business-jobs')->assertOk()->json('jobs'))->firstWhere('id', $jobId);
        $this->assertSame(1, $row['shipments_count']);          // cancelled excluded
        $this->assertSame(1, $row['shipments_transit_count']);
        $this->assertSame(0, $row['shipments_issues_count']);
    }

    public function test_a_shipment_can_carry_several_jobs(): void
    {
        $this->as('admin');
        $j1 = BusinessJob::create(['job_number' => 'A-1', 'job_name' => 'One', 'status' => 'active']);
        $j2 = BusinessJob::create(['job_number' => 'A-2', 'job_name' => 'Two', 'status' => 'active']);
        $type = ShipmentType::where('name', 'Metal')->value('id');

        $id = $this->postJson('/api/v1/shipments', [
            'job_ids' => [$j1->id, $j2->id], 'loads' => [['shipment_type_id' => $type]] ] + $this->places() + [
        ])->assertCreated()->assertJsonCount(2, 'jobs')->json('id');

        $this->getJson("/api/v1/shipments?job_id={$j2->id}")->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $id);
        $this->assertSame('One (A-1), Two (A-2)', Shipment::find($id)->load('jobs')->jobLabel());

        $this->putJson("/api/v1/shipments/{$id}", ['job_ids' => [$j2->id]])->assertOk()->assertJsonCount(1, 'jobs');
        $this->putJson("/api/v1/shipments/{$id}", ['notes' => 'x'])->assertOk()->assertJsonCount(1, 'jobs'); // omitted = untouched
        $this->postJson('/api/v1/shipments', ['job_ids' => [$j1->id, $j1->id], 'loads' => [['shipment_type_id' => $type]]])->assertStatus(422);
    }

    public function test_photo_answer_type_takes_several_photos_per_item(): void
    {
        $this->as('admin');
        $metal = ShipmentType::where('name', 'Metal')->value('id');
        $item = ShipmentCriterion::ITEM_ID_BASE + $this->postJson('/api/v1/shipment-criteria', ['load_type_ids' => [$metal], 'ask_post' => false, 'label' => 'Photo of loading dock', 'input_type' => 'photo', 'required' => true])
            ->assertCreated()->json('id');
        $s = $this->shipment('draft', ['Metal']);
        $answers = $this->passAll($s, 'pre');

        // required photo item with no photo -> rejected
        $this->post("/api/v1/shipments/{$s->id}/pre-inspection", ['answers' => json_encode($answers)], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors(["items.$item"]);

        $answers[$item] = ['value' => '', 'photos' => [0, 1, 2]];
        $png = fn () => UploadedFile::fake()->createWithContent('a.png', base64_decode(self::PNG));
        $this->post("/api/v1/shipments/{$s->id}/pre-inspection", ['answers' => json_encode($answers), 'photos' => [$png(), $png(), $png()]], ['Accept' => 'application/json'])
            ->assertCreated();

        $row = $s->inspections()->first()->items()->where('input_type', 'photo')->first();
        $this->assertSame('3', $row->value);
        $this->assertSame(3, $row->photos()->count());
    }

    public function test_criteria_can_be_reordered(): void
    {
        $this->as('admin');
        $rev = ShipmentCriterion::orderBy('sort_order')->orderBy('id')->pluck('id')->reverse()->values()->all();

        $this->postJson('/api/v1/shipment-criteria/reorder', ['ids' => $rev])->assertOk()->assertJsonPath('0.id', $rev[0]);
        $this->assertSame($rev, ShipmentCriterion::orderBy('sort_order')->pluck('id')->all());
        $this->postJson('/api/v1/shipment-criteria/reorder', ['ids' => array_slice($rev, 1)])->assertStatus(422); // stale list
    }

    public function test_shipment_report_pdf_renders_with_signed_photo_links(): void
    {
        $this->as('admin');
        $s = $this->shipment('draft', ['Glass']);
        $answers = $this->passAll($s, 'pre');
        $answers[array_key_first($answers)]['photos'] = [0];
        $this->post("/api/v1/shipments/{$s->id}/pre-inspection", [
            'answers' => json_encode($answers), 'photos' => [UploadedFile::fake()->createWithContent('a.png', base64_decode(self::PNG))],
        ], ['Accept' => 'application/json'])->assertCreated();

        $res = $this->get("/api/v1/shipments/{$s->id}/report")->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $res->getContent());

        $photo = $s->inspections()->first()->photos()->first();
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute('shipments.photo.signed', now()->addDay(), ['shipmentId' => $s->id, 'photoId' => $photo->id]);
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertOk();
        $this->get("/api/v1/shipments/{$s->id}/photos/{$photo->id}/signed")->assertForbidden();   // unsigned
    }

    public function test_shipping_summary_report_filters_and_exports(): void
    {
        $this->as('admin');
        $a = $this->shipment('shipped');
        $a->update(['ship_date' => now()->toDateString()]);
        $old = $this->shipment('delivered');
        $old->update(['ship_date' => now()->subDays(90)->toDateString()]);

        $res = $this->getJson('/api/v1/reports/shipping-summary')->assertOk();
        $this->assertSame([$a->shipment_number], collect($res->json('shipments'))->pluck('shipment_number')->all());
        $this->assertSame(1, $res->json('summary.in_transit'));

        $this->get('/api/v1/reports/export?type=shipping_summary')->assertOk();
        $this->get('/api/v1/reports/shipping-summary/pdf')->assertOk();
    }

    public function test_shipping_summary_lists_newest_first_and_counts_pickups_by_others_on_their_own(): void
    {
        $this->as('admin');
        $older = $this->shipment('delivered');
        $older->update(['ship_date' => now()->subDays(5)->toDateString()]);
        $newer = $this->shipment('shipped');
        $newer->update(['ship_date' => now()->toDateString()]);
        $pickup = $this->shipment('picked_up');
        $pickup->update(['ship_date' => now()->subDays(2)->toDateString(), 'pickup_by_others' => true, 'picked_up_by' => 'Acme Glazing']);

        $res = $this->getJson('/api/v1/reports/shipping-summary')->assertOk();
        $this->assertSame([$newer->shipment_number, $pickup->shipment_number, $older->shipment_number],
            collect($res->json('shipments'))->pluck('shipment_number')->all());
        $this->assertSame(1, $res->json('summary.picked_up'));
        $this->assertSame(1, $res->json('summary.delivered'), 'a pickup by others is not counted as delivered');
        $this->assertSame('Acme Glazing', $res->json('shipments.1.picked_up_by'));

        $only = $this->getJson('/api/v1/reports/shipping-summary?status=picked_up')->assertOk();
        $this->assertSame([$pickup->shipment_number], collect($only->json('shipments'))->pluck('shipment_number')->all());
        $this->get('/api/v1/reports/shipping-summary/pdf')->assertOk();
    }

    public function test_phone_can_mark_a_ready_shipment_shipped_but_only_with_manage_permission(): void
    {
        $mgr = $this->mobileUser('office_staff');
        $ready = $this->shipment('pre_check_done');
        $draft = $this->shipment('draft');
        $viewer = $this->mobileUser('viewer');

        $ok = $this->phoneSubmit('shipment_ship', $ready->shipment_number, [], $mgr->id);
        $early = $this->phoneSubmit('shipment_ship', $draft->shipment_number, [], $mgr->id);
        $denied = $this->phoneSubmit('shipment_ship', $ready->shipment_number, [], $viewer->id);
        $this->artisan('fleet:sync-in')->assertSuccessful();

        $this->assertSame('ingested', FieldSyncLog::where('submission_uuid', $ok)->value('status'));
        $this->assertSame('needs_review', FieldSyncLog::where('submission_uuid', $early)->value('status'));
        $this->assertSame('rejected', FieldSyncLog::where('submission_uuid', $denied)->value('status'));
        $this->assertSame('shipped', $ready->fresh()->status);
        $this->assertNotNull($ready->fresh()->shipped_at);
        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_a_received_delivery_waits_for_office_verification_and_verifying_closes_it(): void
    {
        $this->as('admin');
        $s = $this->shipment('shipped');
        $this->post("/api/v1/shipments/{$s->id}/post-inspection", ['answers' => json_encode($this->passAll($s, 'post'))], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('status', 'awaiting_verification');
        $this->assertDatabaseHas('system_notifications', ['type' => 'shipment_awaiting_verification', 'dismissed_at' => null]);

        // Not closed out: can't be cancelled/deleted, and the field app no longer gets it.
        $this->postJson("/api/v1/shipments/{$s->id}/cancel", ['reason' => 'nope'])->assertStatus(422);
        $this->artisan('fleet:sync-out')->assertSuccessful();
        $row = DB::connection('fieldsync')->table('fa_shipments')->where('shipment_number', $s->shipment_number)->first();
        $this->assertTrue(! $row || ! $row->is_active);

        $this->postJson("/api/v1/shipments/{$s->id}/verify", ['notes' => 'Ticket matches'])
            ->assertOk()->assertJsonPath('status', 'delivered')->assertJsonPath('verification_notes', 'Ticket matches');
        $this->assertNotNull($s->fresh()->verified_at);
        $this->assertDatabaseMissing('system_notifications', ['type' => 'shipment_awaiting_verification', 'dismissed_at' => null]);
        $this->postJson("/api/v1/shipments/{$s->id}/verify")->assertStatus(422);   // only once
    }

    public function test_verifying_a_delivery_with_issues_closes_it_as_delivered_with_issues_and_needs_permission(): void
    {
        $s = $this->shipment('shipped', ['Glass']);
        $answers = $this->passAll($s, 'post');
        $answers[$this->criterion('No broken or chipped lites', 'post')->itemId()] = ['value' => 'fail', 'comment' => 'Cracked', 'photos' => [0]];
        $this->as('admin');
        $this->post("/api/v1/shipments/{$s->id}/post-inspection", [
            'answers' => json_encode($answers), 'photos' => [UploadedFile::fake()->createWithContent('d.png', base64_decode(self::PNG))],
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->as('viewer');
        $this->postJson("/api/v1/shipments/{$s->id}/verify")->assertForbidden();

        $this->as('admin');
        $this->postJson("/api/v1/shipments/{$s->id}/verify")->assertOk()->assertJsonPath('status', 'delivered_issues');
    }

    public function test_signed_tickets_can_be_uploaded_as_pdf_or_image_but_nothing_else(): void
    {
        $this->as('admin');
        $draft = $this->shipment('draft');
        $this->post("/api/v1/shipments/{$draft->id}/documents", ['files' => [UploadedFile::fake()->createWithContent('t.pdf', "%PDF-1.4\n%%EOF")]], ['Accept' => 'application/json'])->assertStatus(422);

        $s = $this->shipment('awaiting_verification');
        $res = $this->post("/api/v1/shipments/{$s->id}/documents", ['files' => [
            UploadedFile::fake()->createWithContent('ticket.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF"),
            UploadedFile::fake()->createWithContent('photo.png', base64_decode(self::PNG)),
        ]], ['Accept' => 'application/json'])->assertCreated();
        $docs = $res->json('documents');
        $this->assertCount(2, $docs);
        $this->assertArrayNotHasKey('file_path', $docs[0]);
        Storage::disk('local')->assertExists($s->documents()->first()->file_path);

        // Served inline with a fixed type; a PDF that is really a script is refused, as is a bad extension.
        $this->get("/api/v1/shipments/{$s->id}/documents/{$docs[0]['id']}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->post("/api/v1/shipments/{$s->id}/documents", ['files' => [UploadedFile::fake()->createWithContent('evil.pdf', '<script>alert(1)</script>')]], ['Accept' => 'application/json'])->assertStatus(422);
        $this->post("/api/v1/shipments/{$s->id}/documents", ['files' => [UploadedFile::fake()->createWithContent('x.exe', 'MZ')]], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame(2, $s->documents()->count());

        $this->deleteJson("/api/v1/shipments/{$s->id}/documents/{$docs[1]['id']}")->assertOk();
        $this->assertSame(1, $s->documents()->count());

        // Verified: the paperwork is locked.
        $this->postJson("/api/v1/shipments/{$s->id}/verify")->assertOk();
        $this->deleteJson("/api/v1/shipments/{$s->id}/documents/{$docs[0]['id']}")->assertStatus(422);

        $this->as('viewer');
        $this->post("/api/v1/shipments/{$s->id}/documents", ['files' => [UploadedFile::fake()->createWithContent('t.pdf', "%PDF-1.4")]], ['Accept' => 'application/json'])->assertForbidden();
    }
}
