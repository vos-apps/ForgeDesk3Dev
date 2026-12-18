<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\CutFlow\CutJob;
use App\Models\CutFlow\CutLogEntry;
use App\Models\CutFlow\Part;
use App\Models\CutFlow\StickItem;
use App\Models\CutFlow\StickSession;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameConfigurationDoor;
use App\Models\DoorFrameDoorConfig;
use App\Models\DoorFrameDoorPart;
use App\Models\DoorFrameFrameConfig;
use App\Models\DoorFrameFramePart;
use App\Models\FdWorkOrder;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** An opening can be un-released until one of its own parts is cut, even while the rest of the list is being cut. */
class ConfiguratorUnreleaseWhileCuttingTest extends TestCase
{
    use RefreshDatabase;

    private FdWorkOrder $wo;

    private CutJob $list;

    private DoorFrameConfiguration $a;

    private DoorFrameConfiguration $b;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::connection('cutflow')->hasTable('cut_log_entries')) {
            $this->artisan('migrate', ['--database' => 'cutflow', '--path' => 'database/migrations/cutflow', '--force' => true]);
        }
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $job = BusinessJob::create(['job_number' => '4250404', 'job_name' => 'Plaza', 'status' => 'active']);
        $this->wo = FdWorkOrder::create(['business_job_id' => $job->id, 'release_number' => 1, 'release_code' => '1']);
        $this->a = $this->opening('101A');
        $this->b = $this->opening('102B');
        app(\App\Services\Configurator\CutFlowExportService::class)->exportWorkOrder($this->wo);
        $this->list = CutJob::where('work_order_id', $this->wo->id)->firstOrFail();
        $this->assertSame(4, $this->list->parts()->count());
    }

    private function opening(string $tag): DoorFrameConfiguration
    {
        $product = Product::firstOrCreate(['sku' => 'EXT-1'], ['supplier_id' => Supplier::firstOrCreate(['name' => 'S'])->id, 'description' => 'Ext', 'part_number' => 'E100', 'finish' => '0R']);
        $config = DoorFrameConfiguration::create([
            'business_job_id' => $this->wo->business_job_id, 'work_order_id' => $this->wo->id, 'job_scope' => 'door_and_frame', 'status' => 'released', 'quantity' => 1,
        ]);
        DoorFrameConfigurationDoor::create(['configuration_id' => $config->id, 'door_tag' => $tag]);
        $dc = DoorFrameDoorConfig::create(['configuration_id' => $config->id, 'door_series' => 'STANDARD', 'leaf_type' => 'single']);
        DoorFrameDoorPart::create(['door_config_id' => $dc->id, 'part_label' => 'Stile', 'product_id' => $product->id,
            'calculated_length' => 83.5, 'quantity' => 2, 'unit_type' => 'length', 'source_type' => 'extrusion']);
        $fc = DoorFrameFrameConfig::create(['configuration_id' => $config->id]);
        DoorFrameFramePart::create(['frame_config_id' => $fc->id, 'part_label' => 'Jamb', 'product_id' => $product->id,
            'calculated_length' => 86, 'quantity' => 2, 'unit_type' => 'length', 'source_type' => 'profile']);

        return $config;
    }

    private function cut(string $phase): Part
    {
        $part = Part::where('cut_job_id', $this->list->id)->where('phase', $phase)->orderBy('id')->firstOrFail();
        $part->decrement('qty_remaining');
        CutLogEntry::create(['part_id' => $part->id, 'cut_job_id' => $part->cut_job_id, 'phase' => $phase, 'description' => $part->description, 'dimension_inches' => $part->dimension_inches]);

        return $part->fresh();
    }

    private function unrelease(DoorFrameConfiguration $c, array $body = [])
    {
        return $this->postJson("/api/v1/door-frame-configurations/{$c->id}/unrelease", $body);
    }

    public function test_an_opening_with_nothing_cut_can_be_unreleased_after_confirming(): void
    {
        $cut = $this->cut('101A');
        // Someone fixed another opening's line by hand: that has to survive too.
        Part::where('cut_job_id', $this->list->id)->where('phase', '101A')->where('id', '!=', $cut->id)->update(['dimension_inches' => 50]);

        $this->getJson("/api/v1/door-frame-configurations/{$this->b->id}")->assertOk()
            ->assertJsonPath('configuration.cut_list.cut_started', true)->assertJsonPath('configuration.cut_list.opening_cut_started', false);
        $this->unrelease($this->b)->assertStatus(422)->assertJsonPath('code', 'cut_in_progress');
        $this->assertSame('released', $this->b->fresh()->status);

        $this->unrelease($this->b, ['confirm_cut_in_progress' => true])->assertOk();

        $this->assertNotContains($this->b->fresh()->status, ['released', 'cut_released']);
        $left = Part::where('cut_job_id', $this->list->id)->orderBy('id')->get();
        $this->assertSame(['101A', '101A'], $left->pluck('phase')->all());
        $this->assertSame(1, $left->firstWhere('id', $cut->id)->qty_remaining, 'what was cut stays cut');
        $this->assertTrue($left->contains(fn ($p) => (float) $p->dimension_inches === 50.0), 'the hand edit stays');
    }

    public function test_an_opening_with_a_part_cut_stays_locked(): void
    {
        $this->cut('101A');

        $this->getJson("/api/v1/door-frame-configurations/{$this->a->id}")->assertJsonPath('configuration.cut_list.opening_cut_started', true);
        $this->unrelease($this->a, ['confirm_cut_in_progress' => true])->assertStatus(422)->assertJsonPath('error', 'Cutting has started');
        $this->assertSame('released', $this->a->fresh()->status);
        $this->assertSame(4, $this->list->parts()->count());
    }

    public function test_parts_waiting_on_the_loaded_stick_are_reported_and_come_off_it(): void
    {
        $this->cut('101A');
        $part = Part::where('cut_job_id', $this->list->id)->where('phase', '102B')->firstOrFail();
        $stick = StickSession::create(['length_label' => '24', 'part_name' => 'E100', 'finish' => '0R', 'length_inches' => 288, 'waste_inches' => 0, 'status' => 'active']);
        StickItem::create(['stick_session_id' => $stick->id, 'part_id' => $part->id, 'dimension_inches' => 83.5, 'sequence' => 1, 'status' => 'pending']);

        $this->getJson("/api/v1/door-frame-configurations/{$this->b->id}")->assertJsonPath('configuration.cut_list.opening_on_saw', true);
        $this->unrelease($this->b, ['confirm_cut_in_progress' => true])->assertOk();
        $this->assertSame(0, StickItem::count());
    }

    public function test_what_an_opening_sends_can_still_change_while_others_are_cut(): void
    {
        $this->cut('101A');
        $this->b->update(['status' => 'cut_released']);
        $body = ['cutflow_include_frame' => true, 'cutflow_include_door' => false];

        $this->putJson("/api/v1/door-frame-configurations/{$this->b->id}/cutflow-options", $body)->assertStatus(422)->assertJsonPath('code', 'cut_in_progress');
        $this->putJson("/api/v1/door-frame-configurations/{$this->b->id}/cutflow-options", $body + ['confirm_cut_in_progress' => true])->assertOk();

        $this->assertSame(['Jamb'], Part::where('cut_job_id', $this->list->id)->where('phase', '102B')->pluck('description')->all());
        $this->assertSame(2, Part::where('cut_job_id', $this->list->id)->where('phase', '101A')->count());
    }

    public function test_another_opening_under_the_same_tag_keeps_its_lines(): void
    {
        $twin = $this->opening('102B');
        app(\App\Services\Configurator\CutFlowExportService::class)->exportWorkOrder($this->wo);
        $this->cut('101A');

        $this->unrelease($this->b, ['confirm_cut_in_progress' => true])->assertOk();

        $this->assertSame('released', $twin->fresh()->status);
        $this->assertSame([2, 2], Part::where('cut_job_id', $this->list->id)->where('phase', '102B')->pluck('qty_original')->all());
    }
}
