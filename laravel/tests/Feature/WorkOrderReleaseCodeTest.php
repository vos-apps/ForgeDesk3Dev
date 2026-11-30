<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\FdWorkOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A work order is tagged "WO {number}", where the number is entered when it is created.
 */
class WorkOrderReleaseCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create([
            'role' => 'admin', 'is_active' => true, 'welcome_email_sent_at' => now(),
        ]), ['*']);
        $this->job = BusinessJob::create(['job_number' => 'J-77', 'job_name' => 'Test', 'status' => 'active']);
    }

    private BusinessJob $job;

    private function make(?string $number)
    {
        return $this->postJson('/api/v1/work-orders', ['business_job_id' => $this->job->id, 'release_code' => $number]);
    }

    public function test_a_number_is_required(): void
    {
        $this->make(null)->assertUnprocessable()->assertJsonValidationErrors('release_code');
        $this->make(' WO ')->assertUnprocessable();
    }

    public function test_the_tag_is_wo_plus_the_number_and_numbering_need_not_start_at_one(): void
    {
        $this->make('7')->assertCreated()->assertJsonPath('release_label', 'J-77-WO 7');
        $this->make('1r2')->assertCreated()->assertJsonPath('release_label', 'J-77-WO 1R2');
    }

    public function test_a_typed_wo_prefix_is_not_doubled(): void
    {
        $this->make('wo-1b')->assertCreated()
            ->assertJsonPath('release_code', '1B')
            ->assertJsonPath('release_label', 'J-77-WO 1B');
    }

    public function test_invalid_and_duplicate_numbers_are_rejected(): void
    {
        $this->make('1-B')->assertUnprocessable();
        $this->make('1B')->assertCreated();
        $this->make('wo1b')->assertUnprocessable()->assertJsonValidationErrors('release_code');
    }

    public function test_patching_the_number_updates_the_label(): void
    {
        $id = $this->make('1')->json('id');
        $this->make('2')->assertCreated();

        $this->patchJson("/api/v1/work-orders/{$id}", ['release_code' => '1'])->assertOk();
        $this->patchJson("/api/v1/work-orders/{$id}", ['release_code' => '2'])->assertUnprocessable();
        $this->patchJson("/api/v1/work-orders/{$id}", ['release_code' => '  '])->assertUnprocessable();
        $this->patchJson("/api/v1/work-orders/{$id}", ['release_code' => '5a'])->assertOk();

        $this->assertSame('J-77-WO 5A', $this->getJson("/api/v1/work-orders/{$id}")->json('release_label'));
        $this->assertSame('5A', FdWorkOrder::find($id)->release_code);
    }

    public function test_migration_converts_existing_tags_and_keeps_the_old_one(): void
    {
        $migration = require database_path('migrations/2026_11_30_000001_convert_work_order_tags_to_wo_numbers.php');
        $migration->down();

        $cases = [null => 'WO 1', 'R4' => 'WO 4', 'WO6' => 'WO 6', 'wo-12' => 'WO 12', '1b' => 'WO 1B', '1r2' => 'WO 1R2', 'Rev C' => 'WO REVC'];
        $ids = [];
        foreach (array_keys($cases) as $i => $old) {
            $ids[$i] = FdWorkOrder::create(['business_job_id' => $this->job->id, 'release_number' => 1, 'release_code' => $old ?: null])->id;
        }

        $migration->up();

        foreach (array_values($cases) as $i => $tag) {
            $this->assertSame($tag, FdWorkOrder::find($ids[$i])->release_token);
        }
        $this->assertSame('R1', FdWorkOrder::find($ids[0])->previous_release_token);

        $migration->down();
        $this->assertSame('Rev C', FdWorkOrder::find($ids[6])->release_code);
        $this->assertNull(FdWorkOrder::find($ids[0])->release_code);
        $migration->up();
    }
}
