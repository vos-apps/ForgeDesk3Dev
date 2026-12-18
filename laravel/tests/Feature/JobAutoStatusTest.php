<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\FdWorkOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** When a job switches itself to completed (and back): see BusinessJob::syncAutoStatus(). */
class JobAutoStatusTest extends TestCase
{
    use RefreshDatabase;

    private BusinessJob $job;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $this->job = BusinessJob::create(['job_number' => '3260001', 'job_name' => 'Plaza', 'status' => 'active']);
    }

    private function wo(string $status, int $release = 1): FdWorkOrder
    {
        return FdWorkOrder::create(['business_job_id' => $this->job->id, 'release_number' => $release, 'status' => $status]);
    }

    public function test_a_job_completes_only_when_every_live_work_order_is_marked_complete(): void
    {
        $done = $this->wo('complete');
        $empty = $this->wo('active', 2);   // no elevations yet: still open, not "trivially complete"

        $this->job->syncAutoStatus();
        $this->assertSame('active', $this->job->fresh()->status);

        $empty->update(['status' => 'complete']);
        $this->job->fresh()->syncAutoStatus();
        $this->assertSame('completed', $this->job->fresh()->status);

        $done->update(['status' => 'active']);   // re-opened
        $this->job->fresh()->syncAutoStatus();
        $this->assertSame('active', $this->job->fresh()->status);
    }

    public function test_archiving_the_last_open_work_order_completes_the_job(): void
    {
        $this->wo('complete');
        $open = $this->wo('active', 2);

        $this->deleteJson("/api/v1/work-orders/{$open->id}")->assertOk();

        $this->assertSame('completed', $this->job->fresh()->status);
    }

    public function test_held_and_permanent_jobs_and_empty_jobs_are_left_alone(): void
    {
        $this->job->update(['status' => 'on_hold']);
        $this->wo('complete');
        $this->job->fresh()->syncAutoStatus();
        $this->assertSame('on_hold', $this->job->fresh()->status);

        $bare = BusinessJob::create(['job_number' => '3260002', 'job_name' => 'Bare', 'status' => 'active']);
        $bare->syncAutoStatus();
        $this->assertSame('active', $bare->fresh()->status);
    }

    public function test_the_sync_command_catches_up_jobs_and_dry_run_changes_nothing(): void
    {
        $this->wo('complete');

        $this->artisan('jobs:sync-status', ['--dry-run' => true])->expectsOutputToContain('Would change 1 job(s).')->assertSuccessful();
        $this->assertSame('active', $this->job->fresh()->status);

        $this->artisan('jobs:sync-status')->expectsOutputToContain('Changed 1 job(s).')->assertSuccessful();
        $this->assertSame('completed', $this->job->fresh()->status);
    }
}
