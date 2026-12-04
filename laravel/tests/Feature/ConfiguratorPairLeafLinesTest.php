<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameConfigurationDoor;
use App\Models\FdElevationType;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Models\User;
use App\Services\Configurator\ElevationConfigurationMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A work order lists a pair as two door lines (103-LH, 103-RH); it is still one opening. */
class ConfiguratorPairLeafLinesTest extends TestCase
{
    use RefreshDatabase;

    private BusinessJob $job;

    private FdWorkOrder $workOrder;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $this->job = BusinessJob::create(['job_number' => 'PL-1', 'job_name' => 'Pairs', 'status' => 'active']);
        $this->workOrder = FdWorkOrder::create(['business_job_id' => $this->job->id, 'release_token' => 'PL-1-R1', 'status' => 'active']);
    }

    private function line(string $type, string $tag): void
    {
        FdWoElevation::create(['work_order_id' => $this->workOrder->id, 'elevation_tag' => $tag,
            'elevation_type_id' => FdElevationType::firstOrCreate(['name' => $type])->id]);
    }

    private function config(array $tags, string $status = 'draft'): DoorFrameConfiguration
    {
        $config = DoorFrameConfiguration::create(['business_job_id' => $this->job->id, 'job_scope' => 'door_and_frame', 'status' => $status, 'quantity' => count($tags)]);
        foreach ($tags as $tag) {
            DoorFrameConfigurationDoor::create(['configuration_id' => $config->id, 'door_tag' => $tag]);
        }

        return $config;
    }

    /** @return array<string, int> "tag, tag" => quantity */
    private function openings(): array
    {
        return DoorFrameConfiguration::with('doors')->orderBy('id')->get()
            ->mapWithKeys(fn ($c) => [$c->doors->pluck('door_tag')->sort()->implode(', ') => $c->quantity])->all();
    }

    public function test_leaf_lines_make_one_opening_that_starts_as_a_pair(): void
    {
        foreach ([['Door', '103-LH'], ['Door', '103-RH'], ['Frame', '103'], ['Door', '104'], ['Door', '105-LH'], ['Frame', '105']] as [$type, $tag]) {
            $this->line($type, $tag);
        }

        $this->assertSame(['103' => 1, '104' => 1, '105-LH' => 1], $this->openings());
        $looksLikePair = fn (string $tag) => app(ElevationConfigurationMatcher::class)->hasLeafLines(DoorFrameConfigurationDoor::firstWhere('door_tag', $tag)->configuration);
        $this->assertTrue($looksLikePair('103'));
        $this->assertFalse($looksLikePair('104'));
    }

    public function test_an_opening_configured_first_is_not_counted_again_for_its_leaves(): void
    {
        $this->config(['103']);
        foreach ([['Door', '103-LH'], ['Door', '103-RH'], ['Frame', '103']] as [$type, $tag]) {
            $this->line($type, $tag);
        }

        $this->assertSame(['103' => 1], $this->openings());
    }

    public function test_existing_leaf_tags_are_collapsed(): void
    {
        $this->config(['103', '103-LH', '103-RH'], 'released');
        $this->config(['104-LH', '104-RH']);
        $this->config(['105', '106']);
        $this->config(['107-LH', '107-RH'], 'released'); // parts may be for two: left alone

        (require database_path('migrations/2026_12_03_000005_count_pair_leaf_tags_as_one_opening.php'))->up();

        $this->assertSame(['103' => 1, '104' => 1, '105, 106' => 2, '107-LH, 107-RH' => 2], $this->openings());
    }
}
