<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\CutFlow\CutJob;
use App\Models\CutFlow\CutLogEntry;
use App\Models\CutFlow\Part;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameConfigurationDoor;
use App\Models\DoorFrameDoorConfig;
use App\Models\DoorFrameDoorPart;
use App\Models\DoorFrameFrameConfig;
use App\Models\DoorFrameFramePart;
use App\Models\DoorFrameOpeningSpec;
use App\Models\FdElevationType;
use App\Models\FdStageTemplate;
use App\Models\FdStageTemplateSet;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConfiguratorPreReleaseTest extends TestCase
{
    use RefreshDatabase;

    private BusinessJob $job;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::connection('cutflow')->hasTable('cut_log_entries')) {
            $this->artisan('migrate', ['--database' => 'cutflow', '--path' => 'database/migrations/cutflow', '--force' => true]);
        }
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $this->job = BusinessJob::create(['job_number' => '4250404', 'job_name' => 'Plaza', 'status' => 'active']);

        foreach (['Door', 'Frame'] as $name) {
            $type = FdElevationType::create(['name' => $name, 'active' => true]);
            $set = FdStageTemplateSet::create(['elevation_type_id' => $type->id, 'name' => 'Standard', 'is_default' => true]);
            foreach (['Programmed', 'CNC', 'Assemble'] as $i => $stage) {
                FdStageTemplate::create(['elevation_type_id' => $type->id, 'template_set_id' => $set->id, 'name' => $stage, 'sort_order' => $i + 1]);
            }
        }
    }

    private function opening(string $tag = '1408A'): DoorFrameConfiguration
    {
        $product = Product::firstOrCreate(['sku' => 'EXT-1'], ['supplier_id' => \App\Models\Supplier::firstOrCreate(['name' => 'S'])->id, 'description' => 'Ext', 'part_number' => 'E100', 'finish' => '0R']);
        $config = DoorFrameConfiguration::create([
            'business_job_id' => $this->job->id, 'job_scope' => 'door_and_frame', 'status' => 'draft', 'quantity' => 1,
        ]);
        DoorFrameConfigurationDoor::create(['configuration_id' => $config->id, 'door_tag' => $tag]);
        DoorFrameOpeningSpec::create([
            'configuration_id' => $config->id, 'opening_type' => 'single', 'hand_single' => 'lh_inswing',
            'door_opening_width' => 36, 'door_opening_height' => 84, 'hinging' => 'continuous', 'finish' => 'c2',
        ]);
        $dc = DoorFrameDoorConfig::create(['configuration_id' => $config->id, 'door_series' => 'STANDARD', 'leaf_type' => 'single']);
        DoorFrameDoorPart::create([
            'door_config_id' => $dc->id, 'part_label' => 'Stile', 'product_id' => $product->id,
            'calculated_length' => 83.5, 'quantity' => 2, 'unit_type' => 'length', 'source_type' => 'extrusion',
        ]);
        $fc = DoorFrameFrameConfig::create(['configuration_id' => $config->id]);
        DoorFrameFramePart::create([
            'frame_config_id' => $fc->id, 'part_label' => 'Jamb', 'product_id' => $product->id,
            'calculated_length' => 86, 'quantity' => 2, 'unit_type' => 'length', 'source_type' => 'profile',
        ]);

        return $config;
    }

    private function preRelease(DoorFrameConfiguration $config, array $extra = [])
    {
        return $this->postJson("/api/v1/door-frame-configurations/{$config->id}/pre-release", $extra + ['confirm_dimensions' => true, 'confirm_hardware' => true]);
    }

    private function cutJobFor(int $workOrderId): ?CutJob
    {
        return CutJob::where('work_order_id', $workOrderId)->where('sequence', 1)->first();
    }

    public function test_pre_release_puts_the_doors_on_the_jobs_holding_work_order_and_cuts_only_doors(): void
    {
        $config = $this->opening();

        $this->preRelease($config)->assertOk()->assertJsonPath('configuration.status', 'pre_released');

        $config->refresh();
        $holding = FdWorkOrder::findOrFail($config->work_order_id);
        $this->assertTrue($holding->is_pre_release);
        $this->assertSame('WO PRE', $holding->release_token);
        $this->assertSame($holding->id, $config->pre_release_work_order_id);
        $this->assertNotNull($config->doors_pre_released_at);
        $this->assertSame(0, $holding->steps()->count(), 'a holding work order gets no job steps');

        $rows = FdWoElevation::where('work_order_id', $holding->id)->with('elevationType', 'stages')->get();
        $this->assertSame(['Door|1408A'], $rows->map(fn ($e) => $e->elevationType->name.'|'.$e->elevation_tag)->all());
        // The Door tier's steps, ending with the packet Inspection sign-off.
        $this->assertCount(4, $rows->first()->stages);
        $this->assertSame('Inspection', $rows->first()->stages->last()->name);

        $lines = Part::where('cut_job_id', $this->cutJobFor($holding->id)->id)->pluck('description')->all();
        $this->assertSame(['Stile'], $lines, 'only the door goes to CutFlow');

        // A second opening reuses the same holding work order.
        $this->preRelease($this->opening('1408B'))->assertOk();
        $this->assertSame(1, FdWorkOrder::where('is_pre_release', true)->count());
    }

    public function test_the_frame_stays_editable_while_door_and_hardware_are_locked(): void
    {
        $config = $this->opening();
        $this->preRelease($config)->assertOk();
        $config->refresh();

        $this->assertTrue($config->canEditFrame());
        $this->assertFalse($config->canEdit());
        $this->assertFalse($config->canEditHardware());

        $partId = $config->frameConfig->parts()->first()->id;
        $this->putJson("/api/v1/door-frame-configurations/{$config->id}/frame-parts/{$partId}", ['calculated_length' => 90])->assertOk();
        $this->assertEquals(90, DoorFrameFramePart::find($partId)->calculated_length);

        $doorPartId = $config->doorConfigs->first()->parts()->first()->id;
        $this->putJson("/api/v1/door-frame-configurations/{$config->id}/door-parts/{$doorPartId}", ['calculated_length' => 80])->assertStatus(422);
        $this->putJson("/api/v1/door-frame-configurations/{$config->id}/opening-specs", [
            'opening_type' => 'single', 'hand_single' => 'lh_inswing', 'door_opening_width' => 40, 'door_opening_height' => 84,
            'hinging' => 'continuous', 'finish' => 'c2',
        ])->assertStatus(422);
    }

    public function test_assigning_moves_the_door_rows_with_their_progress_and_release_sends_only_the_frame(): void
    {
        $config = $this->opening();
        $this->preRelease($config)->assertOk();
        $holding = FdWorkOrder::findOrFail($config->fresh()->work_order_id);
        $door = FdWoElevation::where('work_order_id', $holding->id)->firstOrFail();
        $door->stages()->orderBy('sort_order')->first()->update(['status' => 'complete']);
        // Cut one of the door pieces on the pre-release list.
        $doorLine = Part::where('cut_job_id', $this->cutJobFor($holding->id)->id)->firstOrFail();
        CutLogEntry::create(['part_id' => $doorLine->id, 'cut_job_id' => $doorLine->cut_job_id, 'phase' => '1408A', 'dimension_inches' => 83.5]);

        // Its real work order is issued; the door schedule there already lists the door and frame.
        $wo = FdWorkOrder::create(['business_job_id' => $this->job->id, 'release_number' => 2, 'release_code' => '7']);
        $matcher = app(\App\Services\Configurator\ElevationConfigurationMatcher::class);
        $typed = $matcher->createElevationRow($wo, ['elevation_tag' => '1408A', 'elevation_type_id' => FdElevationType::where('name', 'Door')->value('id')]);
        $matcher->createElevationRow($wo, ['elevation_tag' => '1408A', 'elevation_type_id' => FdElevationType::where('name', 'Frame')->value('id')]);
        $this->assertSame($holding->id, $config->fresh()->work_order_id, 'typing the rows does not move the doors by itself');

        // It is offered on the work order's Door Schedule, and attaching it there assigns it.
        $this->getJson("/api/v1/work-orders/{$wo->id}/available-configurations")
            ->assertJsonPath('configurations.0.id', $config->id)->assertJsonPath('configurations.0.pre_released', true);
        $this->postJson("/api/v1/work-orders/{$wo->id}/attach-configuration/{$config->id}")->assertCreated();

        $config->refresh();
        $this->assertSame($wo->id, $config->work_order_id);
        $this->assertSame('pre_released', $config->status);
        $this->assertSame($holding->id, $config->pre_release_work_order_id);
        $this->assertNull(FdWoElevation::find($typed->id), 'the untouched typed-in door row gives way');
        $rows = FdWoElevation::where('work_order_id', $wo->id)->with('elevationType')->get();
        $this->assertSame(['Door|1408A', 'Frame|1408A'], $rows->map(fn ($e) => $e->elevationType->name.'|'.$e->elevation_tag)->sort()->values()->all());
        $this->assertTrue($rows->every(fn ($e) => $e->door_frame_configuration_id === $config->id));
        $this->assertSame('complete', $door->fresh()->stages()->orderBy('sort_order')->first()->status, 'progress moved with the door');
        $this->assertSame($wo->id, $door->fresh()->work_order_id);

        // Release: only the frame goes on the work order's list; the doors stay on the pre-release list.
        $this->postJson("/api/v1/door-frame-configurations/{$config->id}/release", ['confirm_dimensions' => true, 'confirm_hardware' => true])
            ->assertOk()->assertJsonPath('configuration.status', 'released');
        $this->assertSame(['Jamb'], Part::where('cut_job_id', $this->cutJobFor($wo->id)->id)->pluck('description')->all());
        $this->assertSame(['Stile'], Part::where('cut_job_id', $this->cutJobFor($holding->id)->id)->pluck('description')->all());

        // Un-releasing goes back to pre-released, not to an editable door.
        $this->postJson("/api/v1/door-frame-configurations/{$config->id}/unrelease")->assertOk();
        $this->assertSame('pre_released', $config->fresh()->status);
    }

    public function test_release_is_refused_while_the_doors_wait_for_their_work_order(): void
    {
        $config = $this->opening();
        $this->preRelease($config)->assertOk();

        $this->postJson("/api/v1/door-frame-configurations/{$config->id}/release", ['confirm_dimensions' => true, 'confirm_hardware' => true])
            ->assertStatus(422);
        $this->assertSame('pre_released', $config->fresh()->status);
    }

    public function test_the_holding_work_order_cannot_be_completed_or_archived_while_doors_wait_on_it(): void
    {
        $config = $this->opening();
        $this->preRelease($config)->assertOk();
        $holding = FdWorkOrder::findOrFail($config->fresh()->work_order_id);
        // Every door on it is finished: it would otherwise look ready to complete.
        FdWoElevation::where('work_order_id', $holding->id)->get()->each(function ($e) {
            $e->stages()->update(['status' => 'complete']);
            $e->update(['date_completed' => now()->toDateString()]);
        });

        $this->getJson("/api/v1/work-orders/{$holding->id}")->assertJsonPath('is_ready_to_complete', false);
        $this->patchJson("/api/v1/work-orders/{$holding->id}/status", ['status' => 'complete'])
            ->assertStatus(422)->assertJsonPath('code', 'not_ready')
            ->assertJsonFragment(['1 pre-released opening(s) still waiting here for their work order — assign them first.']);
        $this->deleteJson("/api/v1/work-orders/{$holding->id}")->assertStatus(422);
        $this->assertNotSame('complete', $holding->fresh()->status);
        $this->assertFalse((bool) $holding->fresh()->archived);
        $this->assertFalse((bool) $config->fresh()->archived);

        // Once assigned, nothing waits there and it can be completed; an opening archived before this
        // guard existed comes back when it is assigned.
        $config->fresh()->update(['archived' => true, 'archived_at' => now()]);
        $wo = FdWorkOrder::create(['business_job_id' => $this->job->id, 'release_number' => 2, 'release_code' => '7']);
        $this->postJson("/api/v1/door-frame-configurations/{$config->id}/assign-work-order", ['work_order_id' => $wo->id])->assertOk();
        $this->assertFalse((bool) $config->fresh()->archived);
        $this->assertSame(0, $holding->fresh()->waitingPreReleaseOpenings());
    }

    public function test_undo_removes_the_rows_and_cut_lines_until_the_doors_are_cut(): void
    {
        $config = $this->opening();
        $other = $this->opening('1408B');
        $this->preRelease($config)->assertOk();
        $this->preRelease($other)->assertOk();
        $holding = FdWorkOrder::findOrFail($config->fresh()->work_order_id);
        $job = $this->cutJobFor($holding->id);

        $this->postJson("/api/v1/door-frame-configurations/{$config->id}/undo-pre-release")->assertOk();
        $config->refresh();
        $this->assertSame('draft', $config->status);
        $this->assertNull($config->work_order_id);
        $this->assertNull($config->doors_pre_released_at);
        $this->assertSame(0, FdWoElevation::where('door_frame_configuration_id', $config->id)->count());
        $this->assertSame(['1408B'], Part::where('cut_job_id', $job->id)->pluck('phase')->all(), 'only this opening\'s lines come off');

        // Once a door is cut the pre-release stands.
        $line = Part::where('cut_job_id', $job->id)->firstOrFail();
        CutLogEntry::create(['part_id' => $line->id, 'cut_job_id' => $job->id, 'phase' => '1408B', 'dimension_inches' => 83.5]);
        $this->postJson("/api/v1/door-frame-configurations/{$other->id}/undo-pre-release")->assertStatus(422);
        $this->assertSame('pre_released', $other->fresh()->status);
    }

    public function test_pre_released_door_stages_can_start_but_the_frame_waits_for_release(): void
    {
        $config = $this->opening();
        $this->preRelease($config)->assertOk();
        $wo = FdWorkOrder::create(['business_job_id' => $this->job->id, 'release_number' => 2, 'release_code' => '7']);
        $this->postJson("/api/v1/door-frame-configurations/{$config->id}/assign-work-order", ['work_order_id' => $wo->id])->assertOk();

        $gate = app(\App\Services\StageGateService::class);
        $rows = FdWoElevation::where('work_order_id', $wo->id)->with('elevationType', 'stages')->get()->keyBy(fn ($e) => $e->elevationType->name);
        $this->assertNull($gate->blockingConfigurationReasonFor($rows['Door']->stages->first()));
        $this->assertNotNull($gate->blockingConfigurationReasonFor($rows['Frame']->stages->first()));
    }

    public function test_doors_go_on_the_openings_own_work_order_when_it_already_has_one(): void
    {
        $wo = FdWorkOrder::create(['business_job_id' => $this->job->id, 'release_number' => 1, 'release_code' => '7']);
        $config = $this->opening();
        $config->update(['work_order_id' => $wo->id]);

        $this->preRelease($config)->assertOk();
        $config->refresh();
        $this->assertSame($wo->id, $config->work_order_id);
        $this->assertSame($wo->id, $config->pre_release_work_order_id);
        $this->assertFalse($config->awaitingWorkOrder());
        $this->assertSame(0, FdWorkOrder::where('is_pre_release', true)->count());
        $this->assertSame(['Stile'], Part::where('cut_job_id', $this->cutJobFor($wo->id)->id)->pluck('description')->all());

        $this->postJson("/api/v1/door-frame-configurations/{$config->id}/release", ['confirm_dimensions' => true, 'confirm_hardware' => true])->assertOk();
        $this->assertEqualsCanonicalizing(['Stile', 'Jamb'], Part::where('cut_job_id', $this->cutJobFor($wo->id)->id)->pluck('description')->all());
    }
}
