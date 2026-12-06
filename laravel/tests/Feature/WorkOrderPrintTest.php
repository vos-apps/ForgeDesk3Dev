<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\CutFlow\CutJob;
use App\Models\CutFlow\Part;
use App\Models\FdElevationType;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Models\User;
use App\Services\WorkOrderPrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** A work order prints as a packet (header, elevations, its cut lists); a cut list prints on its own. */
class WorkOrderPrintTest extends TestCase
{
    use RefreshDatabase;

    private FdWorkOrder $wo;

    private CutJob $list;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::connection('cutflow')->hasTable('cut_log_entries')) {
            $this->artisan('migrate', ['--database' => 'cutflow', '--path' => 'database/migrations/cutflow', '--force' => true]);
        }

        $job = BusinessJob::create(['job_number' => '1001', 'job_name' => 'Tower']);
        $this->wo = FdWorkOrder::create(['business_job_id' => $job->id, 'release_number' => 3, 'notes' => 'Rush']);
        $type = FdElevationType::firstOrCreate(['name' => 'Door'], ['color' => '#000', 'sort_order' => 1, 'active' => true]);
        FdWoElevation::withoutEvents(fn () => FdWoElevation::create(['work_order_id' => $this->wo->id, 'elevation_tag' => '101', 'elevation_type_id' => $type->id, 'quantity' => 2]));

        $this->list = CutJob::create(['name' => 'Tower WO3', 'work_order_id' => $this->wo->id]);
        $part = fn (array $p) => Part::create($p + ['cut_job_id' => $this->list->id, 'qty_remaining' => 0]);
        $part(['name' => 'E1', 'finish' => 'C2', 'dimension_inches' => 40.5, 'qty_original' => 2, 'phase' => '101']);
        $part(['name' => 'E1', 'finish' => 'C2', 'dimension_inches' => 85.1875, 'qty_original' => 1, 'phase' => '101', 'left_cut_angle' => 45]);
        $part(['name' => 'E1', 'finish' => 'C2', 'dimension_inches' => 40.5, 'qty_original' => 1, 'phase' => '101']);
        $part(['name' => 'A2', 'finish' => null, 'dimension_inches' => 12, 'qty_original' => 4, 'phase' => '102']);
    }

    public function test_cut_items_are_grouped_by_profile_longest_first_with_identical_lines_merged(): void
    {
        $doc = app(WorkOrderPrintService::class)->workOrder($this->wo);

        $this->assertSame('1001-WO 3', $doc['title']);
        $this->assertSame([['101', 'Door', 2]], array_map(fn ($e) => [$e['tag'], $e['type'], $e['qty']], $doc['elevations']));
        $list = $doc['cut_lists'][0];
        $this->assertSame(8, $list['pieces']);
        $this->assertSame(['A2', 'E1'], array_column($list['groups'], 'name'));
        $this->assertSame(
            [['85 3/16"', '45° / 90°', 1], ['40 1/2"', '', 3]],
            array_map(fn ($r) => [$r['length'], $r['angles'], $r['qty']], $list['groups'][1]['rows'])
        );
    }

    public function test_work_order_and_cut_list_print_as_pdfs(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\CheckPermission::class);
        $user = User::factory()->create();

        foreach (["/api/v1/work-orders/{$this->wo->id}/pdf", "/api/v1/cut-lists/{$this->list->id}/pdf"] as $url) {
            $r = $this->actingAs($user)->get($url)->assertOk();
            $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF', $r->getContent());
        }
    }

    public function test_printing_needs_sign_in(): void
    {
        $this->getJson("/api/v1/work-orders/{$this->wo->id}/pdf")->assertUnauthorized();
        $this->getJson("/api/v1/cut-lists/{$this->list->id}/pdf")->assertUnauthorized();
    }
}
