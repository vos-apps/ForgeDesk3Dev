<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibItem;
use App\Models\ConfiguratorHwlibLink;
use App\Models\ConfiguratorHwlibLinkValue;
use App\Models\ConfiguratorHwlibVariable;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameConfigurationDoor;
use App\Models\DoorFrameOpeningSpec;
use App\Models\DoorInspection;
use App\Models\FdElevationType;
use App\Models\FdStageTemplate;
use App\Models\FdStageTemplateSet;
use App\Models\FdUser;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Models\FdWoStage;
use App\Models\User;
use App\Services\KioskToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Digital packet inspection: the shop floor display shows a line's packet sheet, fabricators mark each
 * inspection point and sign off (which completes the Inspection step), a supervisor may double-check, and
 * Quality → Door Inspections lists and reports it.
 */
class DoorInspectionTest extends TestCase
{
    use RefreshDatabase;

    private BusinessJob $job;

    private FdWorkOrder $wo;

    private DoorFrameConfiguration $config;

    private ConfiguratorHwlibLink $link;

    private ConfiguratorHwlibVariable $backset;

    private FdUser $worker;

    private FdUser $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->job = BusinessJob::create(['job_number' => 'DI-1', 'job_name' => 'Inspect Job', 'status' => 'active']);
        $this->wo = FdWorkOrder::create(['business_job_id' => $this->job->id, 'release_number' => 1]);

        $this->config = DoorFrameConfiguration::create(['business_job_id' => $this->job->id, 'work_order_id' => $this->wo->id,
            'job_scope' => 'door_and_frame', 'status' => 'released', 'quantity' => 1]);
        DoorFrameConfigurationDoor::create(['configuration_id' => $this->config->id, 'door_tag' => '101']);
        DoorFrameOpeningSpec::create(['configuration_id' => $this->config->id, 'opening_type' => 'single', 'hand_single' => 'lhr',
            'door_opening_width' => 36, 'door_opening_height' => 84, 'hinging' => 'continuous', 'finish' => 'c2']);

        $category = ConfiguratorHwlibCategory::create(['name' => 'Locks']);
        $this->backset = ConfiguratorHwlibVariable::create(['code' => 'BACKSET', 'label' => 'Backset', 'group_name' => 'Prep',
            'var_type' => 'number', 'unit' => 'in', 'side' => 'door', 'show_in_report' => true, 'is_inspection' => true]);
        $strike = ConfiguratorHwlibVariable::create(['code' => 'STRIKE_CL', 'label' => 'Strike centreline', 'group_name' => 'Prep',
            'var_type' => 'number', 'unit' => 'in', 'side' => 'frame', 'show_in_report' => true, 'is_inspection' => true]);
        foreach ([$this->backset, $strike] as $i => $var) {
            $category->categoryVariables()->create(['variable_id' => $var->id, 'sort_order' => $i]);
        }
        $item = ConfiguratorHwlibItem::create(['category_id' => $category->id, 'name' => 'Mortise Lock']);
        $this->link = ConfiguratorHwlibLink::create(['configuration_id' => $this->config->id, 'item_id' => $item->id, 'quantity' => 1, 'leaf' => 'both']);
        ConfiguratorHwlibLinkValue::create(['link_id' => $this->link->id, 'variable_id' => $this->backset->id, 'value_text' => '2.75']);
        ConfiguratorHwlibLinkValue::create(['link_id' => $this->link->id, 'variable_id' => $strike->id, 'value_text' => '40.8125']);

        $this->worker = FdUser::create(['name' => 'Wanda Worker', 'initials' => 'WW', 'role' => 'worker', 'active' => true]);
        $this->manager = FdUser::create(['name' => 'Manny Manager', 'initials' => 'MM', 'role' => 'manager', 'active' => true]);
    }

    private function line(string $type, string $tag = '101', array $stages = ['Assemble' => 'complete', 'Inspection' => 'pending']): FdWoElevation
    {
        $elevation = FdWoElevation::create(['work_order_id' => $this->wo->id, 'door_frame_configuration_id' => $this->config->id, 'quantity' => 1,
            'elevation_type_id' => FdElevationType::firstOrCreate(['name' => $type], ['color' => '#000', 'sort_order' => 1, 'active' => true])->id,
            'elevation_tag' => $tag]);
        $i = 0;
        foreach ($stages as $name => $status) {
            FdWoStage::create(['work_order_id' => $this->wo->id, 'elevation_id' => $elevation->id, 'name' => $name,
                'sort_order' => ++$i, 'blocks_next' => true, 'status' => $status]);
        }

        return $elevation;
    }

    private function inspectionStage(FdWoElevation $e): FdWoStage
    {
        return $e->stages()->where('name', 'Inspection')->firstOrFail();
    }

    private function kiosk(FdUser $user): array
    {
        return ['X-Kiosk-Token' => KioskToken::issue($user)];
    }

    private function markAll(FdWoElevation $e, string $result, FdUser $by): void
    {
        $headers = $this->kiosk($by);
        foreach (DoorInspection::where('elevation_id', $e->id)->firstOrFail()->items as $item) {
            $this->patchJson("/api/v1/shop/inspection-items/{$item->id}", ['result' => $result, 'fab_user_id' => $by->id], $headers)->assertOk();
        }
    }

    public function test_the_packet_is_the_lines_own_sheet_with_its_inspection_points(): void
    {
        $door = $this->line('Door');
        $frame = $this->line('Frame');

        $res = $this->getJson("/api/v1/shop/elevations/{$door->id}/packet")->assertOk();
        $res->assertJsonPath('sheet.kind', 'door')->assertJsonPath('sheet.tag', '101')
            ->assertJsonPath('stage.status', 'pending')
            ->assertJsonPath('inspection.status', 'not_started')
            ->assertJsonCount(1, 'inspection.items')
            ->assertJsonPath('inspection.items.0.expected', '2 3/4"');
        $this->assertStringContainsString('BACKSET', $res->json('inspection.items.0.label'));

        $this->getJson("/api/v1/shop/elevations/{$frame->id}/packet")->assertOk()
            ->assertJsonPath('sheet.kind', 'frame')
            ->assertJsonPath('inspection.items.0.expected', '40 13/16"');

        // The board shows which lines have a packet and how far their inspection is.
        $board = collect($this->getJson('/api/v1/shop/work-orders')->assertOk()->json('work_orders.0.elevations'))->keyBy('id');
        $this->assertTrue($board[$door->id]['has_packet']);
        $this->assertSame(1, $board[$door->id]['inspection']['total']);
    }

    public function test_the_inspection_step_cannot_be_completed_without_a_sign_off(): void
    {
        $door = $this->line('Door', stages: ['Assemble' => 'complete', 'Inspection' => 'in_progress']);
        $stage = $this->inspectionStage($door);

        $this->patchJson("/api/v1/shop/stages/{$stage->id}", ['fab_user_id' => $this->worker->id])
            ->assertStatus(422)->assertJsonPath('code', 'stage_gated')->assertJsonPath('blocking_stage.id', 0);
        $this->patchJson("/api/v1/shop/elevations/{$door->id}/complete-stages")->assertStatus(422);
        $this->assertSame('in_progress', $stage->fresh()->status);

        // A manager may still override, as with any gate.
        $this->patchJson("/api/v1/shop/stages/{$stage->id}", ['fab_user_id' => $this->manager->id, 'override' => true], $this->kiosk($this->manager))
            ->assertOk()->assertJsonPath('status', 'complete');
    }

    public function test_marking_needs_the_pin_sign_in(): void
    {
        $door = $this->line('Door');
        $this->getJson("/api/v1/shop/elevations/{$door->id}/packet")->assertOk();
        $item = DoorInspection::where('elevation_id', $door->id)->firstOrFail()->items()->first();

        $this->patchJson("/api/v1/shop/inspection-items/{$item->id}", ['result' => 'pass', 'fab_user_id' => $this->worker->id])
            ->assertStatus(401)->assertJsonPath('code', 'kiosk_sign_in');
        $this->patchJson("/api/v1/shop/inspection-items/{$item->id}", ['result' => 'pass', 'fab_user_id' => $this->worker->id], ['X-Kiosk-Token' => 'nope'])
            ->assertStatus(401);
        $this->assertNull($item->fresh()->result);
    }

    public function test_sign_off_needs_every_point_passed_and_completes_the_step(): void
    {
        $door = $this->line('Door');
        $this->getJson("/api/v1/shop/elevations/{$door->id}/packet")->assertOk();
        $headers = $this->kiosk($this->worker);
        $url = "/api/v1/shop/elevations/{$door->id}/inspection/sign-off";

        $this->postJson($url, ['fab_user_id' => $this->worker->id], $headers)->assertStatus(422);   // nothing checked

        $this->markAll($door, 'fail', $this->worker);
        $this->postJson($url, ['fab_user_id' => $this->worker->id], $headers)->assertStatus(422);   // a point fails

        $this->markAll($door, 'pass', $this->worker);
        $this->postJson($url, ['fab_user_id' => $this->worker->id], $headers)->assertOk()
            ->assertJsonPath('inspection.status', 'signed_off')
            ->assertJsonPath('inspection.signed_off_by', 'Wanda Worker')
            ->assertJsonPath('inspection.corrected', 1);

        $stage = $this->inspectionStage($door);
        $this->assertSame('complete', $stage->status);
        $this->assertSame($this->worker->id, $stage->completed_by_id);

        // Final: no more marks, no second sign-off.
        $item = DoorInspection::where('elevation_id', $door->id)->first()->items()->first();
        $this->patchJson("/api/v1/shop/inspection-items/{$item->id}", ['result' => 'fail', 'fab_user_id' => $this->worker->id], $headers)->assertStatus(422);
        $this->postJson($url, ['fab_user_id' => $this->worker->id], $headers)->assertStatus(422);
    }

    public function test_sign_off_waits_for_earlier_steps_and_rolls_back_when_gated(): void
    {
        $door = $this->line('Door', stages: ['Assemble' => 'pending', 'Inspection' => 'pending']);
        $this->getJson("/api/v1/shop/elevations/{$door->id}/packet")->assertOk();
        $this->markAll($door, 'pass', $this->worker);

        $this->postJson("/api/v1/shop/elevations/{$door->id}/inspection/sign-off", ['fab_user_id' => $this->worker->id], $this->kiosk($this->worker))
            ->assertStatus(422)->assertJsonPath('blocking_stage.name', 'Assemble');

        $this->assertSame('in_progress', DoorInspection::where('elevation_id', $door->id)->value('status'));
        $this->assertSame('pending', $this->inspectionStage($door)->status);
    }

    public function test_a_changed_value_resets_its_point_until_signed_off_then_the_record_is_frozen(): void
    {
        $door = $this->line('Door');
        $this->getJson("/api/v1/shop/elevations/{$door->id}/packet")->assertOk();
        $this->markAll($door, 'pass', $this->worker);

        ConfiguratorHwlibLinkValue::where('link_id', $this->link->id)->where('variable_id', $this->backset->id)->update(['value_text' => '2.375']);
        $this->getJson("/api/v1/shop/elevations/{$door->id}/packet")->assertOk()
            ->assertJsonPath('inspection.items.0.expected', '2 3/8"')
            ->assertJsonPath('inspection.items.0.result', null)
            ->assertJsonPath('inspection.status', 'not_started');

        $this->markAll($door, 'pass', $this->worker);
        $this->postJson("/api/v1/shop/elevations/{$door->id}/inspection/sign-off", ['fab_user_id' => $this->worker->id], $this->kiosk($this->worker))->assertOk();

        ConfiguratorHwlibLinkValue::where('link_id', $this->link->id)->where('variable_id', $this->backset->id)->update(['value_text' => '3']);
        $this->getJson("/api/v1/shop/elevations/{$door->id}/packet")->assertOk()
            ->assertJsonPath('inspection.items.0.expected', '2 3/8"')
            ->assertJsonPath('inspection.items.0.result', 'pass');
    }

    public function test_a_line_with_no_inspection_points_completes_its_step_normally(): void
    {
        ConfiguratorHwlibVariable::query()->update(['is_inspection' => false]);
        $door = $this->line('Door', stages: ['Assemble' => 'complete', 'Inspection' => 'in_progress']);
        $stage = $this->inspectionStage($door);

        $this->patchJson("/api/v1/shop/stages/{$stage->id}", ['fab_user_id' => $this->worker->id])->assertOk()->assertJsonPath('status', 'complete');
    }

    public function test_supervisor_check_on_the_kiosk_needs_a_manager(): void
    {
        $door = $this->line('Door');
        $this->getJson("/api/v1/shop/elevations/{$door->id}/packet")->assertOk();
        $url = "/api/v1/shop/elevations/{$door->id}/inspection/verify";

        $this->markAll($door, 'pass', $this->worker);
        $this->postJson($url, ['fab_user_id' => $this->manager->id, 'result' => 'ok'], $this->kiosk($this->manager))->assertStatus(422);   // not signed off yet

        $this->postJson("/api/v1/shop/elevations/{$door->id}/inspection/sign-off", ['fab_user_id' => $this->worker->id], $this->kiosk($this->worker))->assertOk();
        $this->postJson($url, ['fab_user_id' => $this->worker->id, 'result' => 'ok'], $this->kiosk($this->worker))->assertStatus(403);
        $this->postJson($url, ['fab_user_id' => $this->manager->id, 'result' => 'issue'], $this->kiosk($this->manager))->assertStatus(422);   // needs a note
        $this->postJson($url, ['fab_user_id' => $this->manager->id, 'result' => 'issue', 'note' => 'Backset measured 2 1/2'], $this->kiosk($this->manager))
            ->assertOk()->assertJsonPath('inspection.verify_result', 'issue')->assertJsonPath('inspection.verified_by', 'Manny Manager');

        // The fabricator's sign-off stands.
        $this->assertSame('signed_off', DoorInspection::where('elevation_id', $door->id)->value('status'));
    }

    public function test_quality_tab_lists_checks_and_reports_door_work_order_and_job(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $door = $this->line('Door');
        $frame = $this->line('Frame');
        $this->getJson("/api/v1/shop/elevations/{$door->id}/packet")->assertOk();
        $this->markAll($door, 'pass', $this->worker);
        $this->postJson("/api/v1/shop/elevations/{$door->id}/inspection/sign-off", ['fab_user_id' => $this->worker->id], $this->kiosk($this->worker))->assertOk();

        // Recent activity (no job chosen) shows only lines with work recorded; a job shows every line.
        $this->assertCount(1, $this->getJson('/api/v1/door-inspections')->assertOk()->json('rows'));
        $rows = $this->getJson("/api/v1/door-inspections?business_job_id={$this->job->id}")->assertOk()
            ->assertJsonPath('totals.lines', 2)->assertJsonPath('totals.signed_off', 1)->json('rows');
        $this->assertEqualsCanonicalizing([$door->id, $frame->id], array_column($rows, 'elevation_id'));
        $this->assertCount(1, $this->getJson("/api/v1/door-inspections?work_order_id={$this->wo->id}&status=outstanding")->json('rows'));

        $this->getJson("/api/v1/door-inspections/{$door->id}")->assertOk()
            ->assertJsonPath('inspection.items.0.result', 'pass')
            ->assertJsonPath('inspection.logs.0.action', 'marked');

        $this->postJson("/api/v1/door-inspections/{$door->id}/verify", ['result' => 'ok'])->assertOk()
            ->assertJsonPath('inspection.verify_result', 'ok');

        $this->assertJsonFilters($this->getJson('/api/v1/door-inspections/filters')->assertOk()->json('jobs'));

        foreach ([['door', $door->id], ['work_order', $this->wo->id], ['job', $this->job->id]] as [$scope, $id]) {
            $res = $this->get("/api/v1/door-inspections/report?scope={$scope}&id={$id}")->assertOk();
            $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
        }
        $csv = $this->get("/api/v1/door-inspections/export/csv?business_job_id={$this->job->id}")->assertOk()->streamedContent();
        $this->assertStringContainsString('Wanda Worker', $csv);
    }

    private function assertJsonFilters(array $jobs): void
    {
        $job = collect($jobs)->firstWhere('id', $this->job->id);
        $this->assertNotNull($job);
        $this->assertSame([$this->wo->id], array_column($job['work_orders'], 'id'));
    }

    public function test_quality_tab_needs_quality_permissions(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'user', 'is_active' => true]), ['*']);
        $this->getJson('/api/v1/door-inspections')->assertForbidden();
    }

    public function test_migration_adds_inspection_last_on_door_and_frame_tiers_and_open_lines(): void
    {
        $door = FdElevationType::firstOrCreate(['name' => 'Door'], ['color' => '#000', 'sort_order' => 1, 'active' => true]);
        // Creating the type may already have given it a default tier; start that tier from a known list.
        $set = FdStageTemplateSet::firstOrCreate(['elevation_type_id' => $door->id, 'name' => 'Standard'], ['is_default' => true]);
        FdStageTemplate::where('elevation_type_id', $door->id)->delete();
        foreach (['Program', 'CNC', 'Assemble'] as $i => $name) {
            FdStageTemplate::create(['elevation_type_id' => $door->id, 'template_set_id' => $set->id, 'job_type' => 'Door', 'name' => $name, 'sort_order' => $i + 1, 'blocks_next' => true]);
        }
        $open = $this->line('Door', '201', ['Program' => 'complete', 'CNC' => 'pending']);
        $open->update(['template_set_id' => $set->id]);
        $done = $this->line('Door', '202', ['Program' => 'complete', 'CNC' => 'complete']);

        $migration = require database_path('migrations/2026_12_07_100002_add_inspection_step_to_door_frame_templates.php');
        $migration->up();
        $migration->up();   // idempotent

        $templates = FdStageTemplate::where('template_set_id', $set->id)->orderBy('sort_order')->pluck('name')->all();
        $this->assertSame(['Program', 'CNC', 'Assemble', 'Inspection'], $templates);
        $this->assertSame(['Program', 'CNC', 'Inspection'], $open->stages()->pluck('name')->all());
        $this->assertSame(['Program', 'CNC'], $done->stages()->pluck('name')->all());
    }

    public function test_a_picked_configured_line_is_qc_checked_against_its_packet_points_after_sign_off(): void
    {
        \App\Models\InspectionCriterion::query()->delete();
        // Door is seeded at 25%; at 100% the line is always picked.
        FdElevationType::updateOrCreate(['name' => 'Door'], ['color' => '#000', 'sort_order' => 1, 'active' => true, 'inspection_rate' => 100]);
        $door = $this->line('Door');
        $this->assertTrue($door->inspectionSample->selected);
        $door->update(['date_completed' => now()->toDateString()]);

        // The fabricator signs off first; the QC check re-confirms those same points.
        $this->getJson("/api/v1/shop/elevations/{$door->id}/packet")->assertOk();
        $admin = FdUser::create(['name' => 'Al Admin', 'initials' => 'AL', 'role' => 'admin', 'active' => true]);
        $this->getJson("/api/v1/shop/elevations/{$door->id}/qc-checklist?fab_user_id={$admin->id}", $this->kiosk($admin))->assertStatus(422);   // not signed off yet
        $this->markAll($door, 'pass', $this->worker);
        $this->postJson("/api/v1/shop/elevations/{$door->id}/inspection/sign-off", ['fab_user_id' => $this->worker->id], $this->kiosk($this->worker))->assertOk();

        $sheet = $this->getJson("/api/v1/shop/elevations/{$door->id}/qc-checklist?fab_user_id={$admin->id}", $this->kiosk($admin))->assertOk()
            ->assertJsonPath('source', 'packet')->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.expected', '2 3/4"')->assertJsonPath('items.0.fabricator_result', 'pass');
        $key = $sheet->json('items.0.key');

        // QC on the shop floor is for admin fab users.
        $qc = FdUser::create(['name' => 'Ada Admin', 'initials' => 'AA', 'role' => 'admin', 'active' => true]);
        $res = $this->post("/api/v1/shop/elevations/{$door->id}/qc-inspection",
            ['answers' => json_encode([$key => ['result' => 'pass']]), 'fab_user_id' => $qc->id],
            $this->kiosk($qc) + ['Accept' => 'application/json'])->assertCreated();
        $res->assertJsonPath('result', 'pass')->assertJsonPath('self_inspected', false);
        $this->assertSame('passed', $door->inspectionSample->fresh()->status);
        $this->assertSame('packet', \App\Models\QualityInspection::first()->source);
    }

    /** What the shop floor display shows and allows for a line's packet, without ids and times. */
    private function packetView(FdWoElevation $e): array
    {
        $packet = $this->getJson("/api/v1/shop/elevations/{$e->id}/packet")->assertOk()->json();
        $row = collect($this->getJson('/api/v1/shop/work-orders')->assertOk()->json('work_orders.0.elevations'))->firstWhere('id', $e->id);

        return [
            'sheet' => $packet['sheet'], 'stage' => $packet['stage']['status'], 'inspection' => $packet['inspection']['status'],
            'points' => collect($packet['inspection']['items'])->map(fn ($i) => [$i['label'], $i['expected'], $i['result']])->all(),
            'has_packet' => $row['has_packet'], 'board' => [$row['inspection']['status'], $row['inspection']['total']],
        ];
    }

    public function test_no_random_qc_rate_changes_what_the_shop_floor_sees_of_a_packet(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        \App\Models\ConfiguratorSetting::current();   // created on first read; the sheet prints its gaps
        foreach (['Door', 'Frame'] as $name) {
            $type = FdElevationType::updateOrCreate(['name' => $name], ['color' => '#000', 'sort_order' => 1, 'active' => true, 'inspection_rate' => 0]);
            $existing = $this->line($name);
            $expected = $this->packetView($existing);
            $this->assertTrue($expected['has_packet']);
            $this->assertNotEmpty($expected['points']);

            foreach (range(0, 100) as $rate) {
                $type->update(['inspection_rate' => $rate]);
                $new = $this->line($name);   // drawn at this rate, picked or not
                $this->assertSame($expected, $this->packetView($new), "new {$name} at {$rate}%");
                if ($rate % 25 === 0) {
                    $this->assertSame($expected, $this->packetView($existing), "existing {$name} at {$rate}%");
                }
                $new->delete();
            }
        }
    }

    public function test_the_door_inspection_is_required_and_signed_off_the_same_at_any_random_qc_rate(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $type = FdElevationType::updateOrCreate(['name' => 'Door'], ['color' => '#000', 'sort_order' => 1, 'active' => true, 'inspection_rate' => 0]);
        foreach ([0, 1, 25, 60, 99, 100] as $rate) {
            $type->update(['inspection_rate' => $rate]);
            $door = $this->line('Door');
            $stage = $this->inspectionStage($door);

            // Without the sign-off the step stays blocked, whatever the rate.
            $stage->update(['status' => 'in_progress']);
            $this->patchJson("/api/v1/shop/stages/{$stage->id}", ['fab_user_id' => $this->worker->id])
                ->assertStatus(422)->assertJsonPath('code', 'stage_gated');

            $this->getJson("/api/v1/shop/elevations/{$door->id}/packet")->assertOk();
            $this->markAll($door, 'pass', $this->worker);
            // Turning random QC off and clearing its picks midway does not touch the door inspection either.
            $type->update(['inspection_rate' => 0]);
            app(\App\Services\Quality\InspectionSampler::class)->clearPending($type);
            $this->postJson("/api/v1/shop/elevations/{$door->id}/inspection/sign-off", ['fab_user_id' => $this->worker->id], $this->kiosk($this->worker))
                ->assertOk()->assertJsonPath('stages_completed', [$stage->id])->assertJsonPath('inspection.status', 'signed_off');
            $this->assertSame('complete', $stage->fresh()->status, "{$rate}%");
        }
    }

    public function test_qc_cannot_run_before_anyone_has_opened_the_packet(): void
    {
        FdElevationType::updateOrCreate(['name' => 'Door'], ['color' => '#000', 'sort_order' => 1, 'active' => true, 'inspection_rate' => 100]);
        $door = $this->line('Door');
        $admin = FdUser::create(['name' => 'Al Admin', 'initials' => 'AL', 'role' => 'admin', 'active' => true]);
        $this->getJson("/api/v1/shop/elevations/{$door->id}/qc-checklist?fab_user_id={$admin->id}", $this->kiosk($admin))
            ->assertStatus(422)->assertJsonPath('message', 'The fabricator signs off the packet inspection first; the QC check re-confirms those points.');
    }

    public function test_signing_off_does_not_lift_a_hold(): void
    {
        $door = $this->line('Door', stages: ['Assemble' => 'complete', 'Inspection' => 'on_hold']);
        $this->getJson("/api/v1/shop/elevations/{$door->id}/packet")->assertOk();
        $this->markAll($door, 'pass', $this->worker);
        $url = "/api/v1/shop/elevations/{$door->id}/inspection/sign-off";
        $this->postJson($url, ['fab_user_id' => $this->worker->id], $this->kiosk($this->worker))->assertStatus(422);
        $this->assertSame('on_hold', $this->inspectionStage($door)->status);
        $this->assertFalse(DoorInspection::where('elevation_id', $door->id)->first()->isSignedOff());

        $this->inspectionStage($door)->update(['status' => 'pending']);
        $this->postJson($url, ['fab_user_id' => $this->worker->id], $this->kiosk($this->worker))->assertOk();
    }
}
