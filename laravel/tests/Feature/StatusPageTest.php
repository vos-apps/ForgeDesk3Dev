<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Fleet\FieldSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/** The status page shows directory sizes and whether the field app sync is up (dev item #82). */
class StatusPageTest extends TestCase
{
    use RefreshDatabase;

    private function page()
    {
        return $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]))->getJson('/api/v1/status')->assertOk();
    }

    public function test_the_field_sync_is_up_only_when_both_directions_ran_recently(): void
    {
        Process::fake(['*' => Process::result("4\t/x")]);
        config(['fleet.sync.enabled' => false]);
        $this->page()->assertJsonPath('services.field_sync.status', 'disabled');

        config(['fleet.sync.enabled' => true]);
        $this->page()->assertJsonPath('services.field_sync.status', 'down');

        Cache::forever(FieldSync::CACHE_LAST_OUT, now()->toIso8601String());
        Cache::forever(FieldSync::CACHE_LAST_IN, now()->subHour()->toIso8601String());
        $this->page()->assertJsonPath('services.field_sync.status', 'down');

        Cache::forever(FieldSync::CACHE_LAST_IN, now()->toIso8601String());
        $this->page()->assertJsonPath('services.field_sync.status', 'up');
    }

    public function test_volumes_report_the_directory_size_and_keep_it(): void
    {
        // du exits 1 when it can't read a subfolder, but the total is still good.
        Process::fake(['*' => Process::result("2048\t/x", 'Permission denied', 1)]);

        $first = $this->page()->json('volumes'); // worked out after this response
        $this->assertNotEmpty($first);
        $this->assertSame([true], array_values(array_unique(array_column($first, 'size_pending'))));

        $volumes = $this->page()->json('volumes');
        $this->assertSame([2048 * 1024], array_values(array_unique(array_column($volumes, 'size'))));
        $this->assertSame('2 MB', $volumes[0]['size_human']);

        Process::assertRanTimes(fn () => true, count($volumes));
    }

    public function test_a_directory_that_cannot_be_sized_is_unknown(): void
    {
        Process::fake(['*' => Process::result('', 'nope', 1)]);

        $this->page();
        $this->page()->assertJsonPath('volumes.0.size', null)->assertJsonPath('volumes.0.size_pending', false);
    }
}
