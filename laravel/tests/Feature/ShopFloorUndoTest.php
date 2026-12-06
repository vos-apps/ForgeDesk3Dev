<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Models\FdWoStage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Shop floor changes can be reversed once, shortly after they were made. */
class ShopFloorUndoTest extends TestCase
{
    use RefreshDatabase;

    private FdWorkOrder $wo;

    protected function setUp(): void
    {
        parent::setUp();
        $job = BusinessJob::create(['job_number' => 'J1', 'job_name' => 'J', 'status' => 'active']);
        $this->wo = FdWorkOrder::create(['business_job_id' => $job->id, 'release_number' => 1]);
    }

    private function stage(string $status = 'pending', array $attr = []): FdWoStage
    {
        $elevation = FdWoElevation::create(['work_order_id' => $this->wo->id, 'elevation_tag' => 'E'.uniqid()]);

        return FdWoStage::create(array_merge([
            'elevation_id' => $elevation->id, 'name' => 'Cut', 'sort_order' => 1, 'blocks_next' => true, 'status' => $status,
        ], $attr));
    }

    public function test_undo_restores_a_reset_stage_with_its_times_and_works_once(): void
    {
        $stage = $this->stage('complete', ['started_at' => '2026-01-02 08:00:00', 'completed_at' => '2026-01-02 09:00:00']);

        $token = $this->patchJson("/api/v1/shop/stages/{$stage->id}")->assertOk()->json('undo_token');
        $this->assertSame('pending', $stage->fresh()->status);

        $this->postJson('/api/v1/shop/undo', ['token' => $token])->assertOk();
        $stage->refresh();
        $this->assertSame('complete', $stage->status);
        $this->assertStringStartsWith('2026-01-02 08:00:00', (string) $stage->started_at);
        $this->assertStringStartsWith('2026-01-02 09:00:00', (string) $stage->completed_at);

        $this->postJson('/api/v1/shop/undo', ['token' => $token])->assertStatus(409);
    }

    public function test_undoing_a_bulk_step_reopens_the_elevations_it_closed(): void
    {
        $a = $this->stage();
        $b = $this->stage('in_progress');

        $res = $this->patchJson("/api/v1/shop/work-orders/{$this->wo->id}/stages/bulk-complete", [
            'stage_name' => 'Cut', 'today' => '2026-03-04',
        ])->assertOk()->assertJson(['updated' => 2, 'elevations_completed' => 2]);
        $this->assertSame('2026-03-04', $a->elevation->fresh()->date_completed->format('Y-m-d'));

        $this->postJson('/api/v1/shop/undo', ['token' => $res->json('undo_token')])->assertOk()->assertJson(['restored' => 2]);
        $this->assertSame('pending', $a->fresh()->status);
        $this->assertSame('in_progress', $b->fresh()->status);
        $this->assertNull($a->elevation->fresh()->date_completed);
    }

    public function test_undo_leaves_a_stage_someone_changed_since(): void
    {
        $stage = $this->stage();
        $token = $this->patchJson("/api/v1/shop/stages/{$stage->id}")->json('undo_token');
        $this->patchJson("/api/v1/shop/stages/{$stage->id}")->assertOk();

        $this->postJson('/api/v1/shop/undo', ['token' => $token])->assertStatus(409);
        $this->assertSame('complete', $stage->fresh()->status);
    }
}
