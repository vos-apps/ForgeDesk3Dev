<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\CompanySetting;
use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibItem;
use App\Models\DoorFrameConfiguration;
use App\Models\FdElevationType;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Models\LabelPrinter;
use App\Services\Configurator\DoorLabelService;
use App\Services\LabelPrinterClient;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

/** Door and frame labels can be printed on the shop printer from the shop floor tablet, without signing in. */
class ShopFloorLabelTest extends TestCase
{
    use RefreshDatabase;

    private LabelPrinter $zebra;

    protected function setUp(): void
    {
        parent::setUp();
        // The tablets print to the company's door-label printer.
        $this->zebra = LabelPrinter::create(['name' => 'Shop printer', 'type' => 'zebra', 'host' => '192.168.4.60']);
        CompanySetting::current()->update(['default_door_printer_id' => $this->zebra->id]);
    }

    private function elevation(string $tag, string $type = 'Door'): FdWoElevation
    {
        $typeId = FdElevationType::firstOrCreate(['name' => $type], ['color' => '#000', 'sort_order' => 1, 'active' => true])->id;
        $job = BusinessJob::firstOrCreate(['job_number' => 'J1'], ['job_name' => 'Riverside', 'status' => 'active']);
        $wo = FdWorkOrder::firstOrCreate(['business_job_id' => $job->id, 'release_number' => 1]);

        return FdWoElevation::withoutEvents(fn () => FdWoElevation::create([
            'work_order_id' => $wo->id, 'elevation_tag' => $tag, 'elevation_type_id' => $typeId,
        ]));
    }

    public function test_prints_one_door_on_the_shop_printer(): void
    {
        $this->mock(LabelPrinterClient::class, fn (MockInterface $m) => $m->shouldReceive('printPdf')->once()
            ->withArgs(fn ($pdf, $name, $printer) => str_starts_with($pdf, '%PDF') && $printer->is($this->zebra))
            ->andReturn(['job_id' => null, 'fake' => false]));

        $this->postJson("/api/v1/shop/elevations/{$this->elevation('101')->id}/label")->assertOk()->assertJson(['printed' => 1]);
    }

    public function test_frame_labels_print_at_both_sizes_on_one_page(): void
    {
        $this->mock(LabelPrinterClient::class, fn (MockInterface $m) => $m->shouldReceive('printPdf')->once()
            ->withArgs(fn ($pdf, $name, $printer) => $name === 'Frame label' && $printer->is($this->zebra))
            ->andReturn(['job_id' => null, 'fake' => false]));
        $this->postJson("/api/v1/shop/elevations/{$this->elevation('13 / E13', 'SF')->id}/label")->assertOk()->assertJson(['printed' => 1]);

        $hardware = fn (int $n) => array_fill(0, $n, ['text' => 'Cylindrical Lockset ×3', 'detail' => 'Wood Door Hinge - 4 1/2 (Standard Weight)']);
        $label = ['job' => 'Riverside Medical Office Building Phase 2 · WO1043', 'tag' => 'X2218A', 'solid' => true];
        foreach ([216, 432] as $height) {
            foreach ([
                'generic' => ['tag' => 'East Entry Vestibule', 'badge' => 'SUNSHADES', 'solid' => false, 'note' => null, 'items' => []],
                'five' => ['badge' => 'LHR', 'note' => 'FRAME', 'items' => $hardware(5)],
                'many' => ['badge' => 'LH', 'note' => 'FRAME · INSWING', 'items' => $hardware(23)],
            ] as $case => $data) {
                $pdf = Pdf::loadView('pdfs.frame-label', ['label' => $data + $label, 'height' => $height])->setPaper([0, 0, 288, $height]);
                $out = $pdf->output();
                if ($dir = getenv('LABEL_SAMPLE_DIR')) {
                    file_put_contents("$dir/frame-$case-$height.pdf", $out);
                }
                $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count(), "$case $height");
            }
        }
    }

    public function test_frame_label_lists_its_hardware_and_other_types_stay_generic(): void
    {
        $service = app(DoorLabelService::class);
        $frame = $this->elevation('101', 'Frame');
        $config = DoorFrameConfiguration::create(['business_job_id' => $frame->workOrder->business_job_id, 'job_scope' => 'door_and_frame', 'quantity' => 1, 'status' => 'draft']);
        $category = ConfiguratorHwlibCategory::firstOrCreate(['name' => 'Strike']);
        $item = ConfiguratorHwlibItem::create(['category_id' => $category->id, 'name' => 'HES - 9400']);
        $config->hardwareLinks()->create(['item_id' => $item->id, 'quantity' => 1]);
        $fieldItem = ConfiguratorHwlibItem::create(['category_id' => $category->id, 'name' => 'Field Strike', 'field_install' => true]);
        $config->hardwareLinks()->create(['item_id' => $fieldItem->id, 'quantity' => 1]);
        $frame->forceFill(['door_frame_configuration_id' => $config->id])->saveQuietly();

        $this->assertSame([['text' => 'Strike', 'detail' => 'HES - 9400']], $service->frameLabel($frame->fresh())['items']);

        $generic = $service->frameLabel($this->elevation('3 / E3', 'SF'));
        $this->assertSame(['3 / E3', 'SF', []], [$generic['tag'], $generic['badge'], $generic['items']]);
    }

    public function test_a_configured_pairs_leaf_line_prints_only_its_own_leaf(): void
    {
        $door = $this->elevation('103-RH');
        $config = DoorFrameConfiguration::create(['business_job_id' => $door->workOrder->business_job_id, 'job_scope' => 'door_only', 'quantity' => 1, 'status' => 'draft']);
        $config->doors()->create(['door_tag' => '103']);
        $config->doorConfigs()->create(['door_series' => 'STANDARD', 'stile_width' => 'MEDIUM STILE', 'leaf_type' => 'active']);
        $config->openingSpecs()->create(['opening_type' => 'pair', 'hand_pair' => 'rhra', 'door_opening_width' => 72, 'door_opening_height' => 84, 'hinging' => 'continuous', 'finish' => 'c2']);
        $door->forceFill(['door_frame_configuration_id' => $config->id])->saveQuietly();

        $labels = app(DoorLabelService::class)->forElevation($door->fresh());

        $this->assertSame([['103', 'RH']], array_map(fn ($l) => [$l['door'], $l['hand']], $labels));
    }

    public function test_a_door_outside_the_configurator_gets_the_standard_checklist(): void
    {
        $service = app(DoorLabelService::class);

        $single = $service->forElevation($this->elevation('101'));
        $this->assertCount(1, $single);
        $this->assertSame(['101', null, DoorLabelService::CHECKLIST_ITEMS], [$single[0]['door'], $single[0]['hand'], $single[0]['items']]);
        $this->assertStringStartsWith('Riverside', $single[0]['job']);

        $leaf = $service->forElevation($this->elevation('102-RH'));
        $this->assertCount(1, $leaf);
        $this->assertSame(['102', 'RH', true], [$leaf[0]['door'], $leaf[0]['hand'], $leaf[0]['pair']]);
    }
}
