<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameConfigurationDoor;
use App\Models\DoorFrameOpeningSpec;
use App\Models\FdElevationType;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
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
}
