<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibItem;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameConfigurationDoor;
use App\Models\DoorFrameOpeningSpec;
use App\Models\FdElevationType;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Smalot\PdfParser\Parser;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

/** The fab package for one work order prints only the pieces of each opening that are on that work order. */
class PackageWorkOrderFilterTest extends TestCase
{
    use RefreshDatabase;

    private BusinessJob $job;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $this->job = BusinessJob::create(['job_number' => 'P'.uniqid(), 'job_name' => 'Pkg', 'status' => 'active']);
    }

    private function workOrder(int $number): FdWorkOrder
    {
        return FdWorkOrder::create(['business_job_id' => $this->job->id, 'release_number' => $number]);
    }

    private function opening(string $tag, ?FdWorkOrder $assigned): DoorFrameConfiguration
    {
        $config = DoorFrameConfiguration::create(['business_job_id' => $this->job->id, 'work_order_id' => $assigned?->id,
            'job_scope' => 'door_and_frame', 'status' => 'draft', 'quantity' => 1, 'created_by_id' => auth()->id()]);
        DoorFrameConfigurationDoor::create(['configuration_id' => $config->id, 'door_tag' => $tag]);
        DoorFrameOpeningSpec::create(['configuration_id' => $config->id, 'opening_type' => 'single', 'hand_single' => 'lhr',
            'door_opening_width' => 36, 'door_opening_height' => 84, 'hinging' => 'continuous', 'finish' => 'c2']);

        return $config;
    }

    private function line(DoorFrameConfiguration $config, FdWorkOrder $wo, string $type): void
    {
        FdWoElevation::create(['work_order_id' => $wo->id, 'door_frame_configuration_id' => $config->id, 'quantity' => 1,
            'elevation_type_id' => FdElevationType::firstOrCreate(['name' => $type], ['color' => '#000', 'sort_order' => 1, 'active' => true])->id,
            'elevation_tag' => $config->doors()->value('door_tag')]);
    }

    private function sheets(array $configIds, ?FdWorkOrder $wo): array
    {
        $qs = http_build_query(array_filter(['configuration_ids' => $configIds, 'work_order_id' => $wo?->id]));

        return collect($this->getJson("/api/v1/config/package?{$qs}")->assertOk()->json('records'))
            ->map(fn ($r) => collect($r['pills'])->firstWhere(0, 'TAG')[1].' '.$r['kind'])->all();
    }

    public function test_pieces_split_across_work_orders_print_only_with_their_own_work_order(): void
    {
        $doors = $this->workOrder(1);
        $release = $this->workOrder(2);
        // Doors pre-released on one work order, the frame released later on another; still assigned to the first.
        $split = $this->opening('101', $doors);
        $this->line($split, $doors, 'Door');
        $this->line($split, $release, 'Frame');
        $whole = $this->opening('102', $release);
        $this->line($whole, $release, 'Door');
        $this->line($whole, $release, 'Frame');
        $draft = $this->opening('103', $doors);

        $ids = [$split->id, $whole->id, $draft->id];
        $this->assertSame(['101 door', '103 door', '103 frame'], $this->sheets($ids, $doors));
        $this->assertSame(['101 frame', '102 door', '102 frame'], $this->sheets($ids, $release));
        $this->assertCount(6, $this->sheets($ids, null));

        $job = collect($this->getJson('/api/v1/config/package/sources')->assertOk()->json('jobs'))->firstWhere('id', $this->job->id);
        $byWo = collect($job['work_orders'])->mapWithKeys(fn ($w) => [$w['id'] => $w['configuration_ids']]);
        $this->assertEqualsCanonicalizing([$split->id, $draft->id], $byWo[$doors->id]);
        $this->assertEqualsCanonicalizing([$split->id, $whole->id], $byWo[$release->id]);
    }

    public function test_marked_hardware_templates_come_with_the_package_as_one_pdf(): void
    {
        Storage::fake('public');
        $wo = $this->workOrder(1);
        $config = $this->opening('101', $wo);
        $this->line($config, $wo, 'Door');
        $other = $this->opening('102', $wo);
        $this->line($other, $wo, 'Frame'); // its door isn't on this work order
        $category = ConfiguratorHwlibCategory::create(['name' => 'Closer']);
        $doc = function (string $name, bool $print, array $size, bool $stored = true) use ($category) {
            $item = ConfiguratorHwlibItem::create(['category_id' => $category->id, 'name' => $name]);
            if ($stored) {
                Storage::disk('public')->put("t/{$name}.pdf", Pdf::loadHTML('<p>x</p>')->setPaper($size)->output());
            }
            $item->documents()->create(['doc_type' => 'template', 'title' => "{$name} template", 'file_name' => 'a.pdf',
                'file_path' => "t/{$name}.pdf", 'print_with_package' => $print]);

            return $item;
        };
        $items = [$doc('A', true, [0, 0, 300, 500]), $doc('B', true, [0, 0, 792, 1224]), $doc('Off', false, [0, 0, 100, 100]), $doc('Gone', true, [], false)];
        foreach ($items as $item) {
            $config->hardwareLinks()->create(['item_id' => $item->id, 'quantity' => 1]);
        }
        $elsewhere = $doc('Elsewhere', true, [0, 0, 100, 100]);
        $other->hardwareLinks()->create(['item_id' => $elsewhere->id, 'quantity' => 1]);

        $qs = http_build_query(['configuration_ids' => [$config->id, $other->id], 'work_order_id' => $wo->id, 'sections' => ['templates' => 1]]);
        $list = collect($this->getJson("/api/v1/config/package?{$qs}")->assertOk()->json('templates'));
        $this->assertSame(['A', 'B', 'Gone'], $list->pluck('item')->all());
        $this->assertSame([false, false, true], $list->pluck('missing')->all());
        $this->assertSame('101', $list[0]['doors']);

        if (! (new ExecutableFinder)->find('gs')) {
            $this->markTestSkipped('Ghostscript is not installed.');
        }
        $pdf = $this->get("/api/v1/config/package/templates-pdf?{$qs}")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $pages = (new Parser)->parseContent($pdf)->getPages();
        $this->assertSame([[300, 500], [792, 1224]], array_map(fn ($p) => array_map(fn ($v) => (int) round((float) $v), array_slice($p->getDetails()['MediaBox'], 2)), $pages));

        $this->getJson('/api/v1/config/package/templates-pdf?'.http_build_query(['configuration_ids' => [$other->id], 'work_order_id' => $wo->id]))->assertStatus(422);
    }
}
