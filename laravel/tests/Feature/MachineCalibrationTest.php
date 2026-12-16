<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\MachineCalibration;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MachineCalibrationTest extends TestCase
{
    use RefreshDatabase;

    private Machine $saw;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 15:00:00');
        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Sanctum::actingAs($this->admin, ['*']);
        $this->saw = Machine::create(['name' => 'Saw 1', 'equipment_type' => 'machine']);
    }

    private function body(array $over = []): array
    {
        return $over + [
            'machine_id' => $this->saw->id, 'name' => 'Stop accuracy', 'interval_count' => 1, 'interval_unit' => 'week', 'start_date' => '2026-12-14', 'unit' => 'in',
            'points' => [['label' => 'Short', 'expected' => '12', 'tolerance' => '1/64'], ['label' => 'Long', 'expected' => '96 3/8', 'tolerance' => null]],
        ];
    }

    private function scheduled(): int
    {
        return $this->postJson('/api/v1/calibrations', $this->body())->assertCreated()->json('calibration.id');
    }

    public function test_it_is_due_on_the_start_date_then_a_week_after_each_time(): void
    {
        $id = $this->scheduled();
        $row = $this->getJson('/api/v1/calibrations')->assertOk()->json('calibrations.0');
        $this->assertSame(['2026-12-14', true, 'Weekly', 'Saw 1'], [$row['next_due_date'], $row['is_overdue'], $row['frequency_label'], $row['machine']['name']]);
        $this->assertEquals([['label' => 'Short', 'expected' => 12, 'tolerance' => 0.0156], ['label' => 'Long', 'expected' => 96.375, 'tolerance' => null]], $row['points']);

        $run = fn (string $on) => $this->postJson("/api/v1/calibrations/{$id}/runs", ['performed_on' => $on, 'readings' => [['label' => 'Short', 'expected' => 12, 'actual' => 12]]])->assertCreated();
        $run('2026-12-16');
        $run('2026-12-01');   // entered late: the newest one still sets the schedule
        $row = $this->getJson('/api/v1/calibrations')->json('calibrations.0');
        $this->assertSame(['2026-12-23', false, false, 2], [$row['next_due_date'], $row['is_overdue'], $row['is_due_soon'], $row['runs_count']]);

        Carbon::setTestNow('2026-12-21 15:00:00');
        $this->assertTrue($this->getJson('/api/v1/calibrations')->json('calibrations.0.is_due_soon'));
        $this->putJson("/api/v1/calibrations/{$id}", $this->body(['active' => false]))->assertOk()->assertJsonPath('calibration.next_due_date', null);
    }

    public function test_readings_keep_their_variance_and_history_is_in_date_order(): void
    {
        $id = $this->scheduled();
        $this->postJson("/api/v1/calibrations/{$id}/runs", ['performed_on' => '2026-12-16', 'notes' => 'Adjusted stop', 'readings' => [
            ['label' => 'Short', 'expected' => '12', 'actual' => '12 1/32', 'tolerance' => '1/64'],
            ['label' => 'Long', 'expected' => '96 3/8', 'actual' => '96.37'],
        ]])->assertCreated()->assertJsonPath('run.performer.id', $this->admin->id);
        $runId = $this->postJson("/api/v1/calibrations/{$id}/runs", ['performed_on' => '2026-12-09', 'readings' => [['label' => 'Short', 'expected' => 12, 'actual' => 12.0156, 'tolerance' => 0.0156]]])->json('run.id');

        $runs = $this->getJson("/api/v1/calibrations/{$id}")->assertOk()->json('calibration.runs');
        $this->assertSame(['2026-12-09', '2026-12-16'], array_column($runs, 'performed_on'));
        $this->assertTrue($runs[0]['readings'][0]['in_tolerance'], 'exactly at the limit is in');
        $this->assertSame([0.0313, -0.005], array_column($runs[1]['readings'], 'variance'));
        $this->assertSame([false, null], array_column($runs[1]['readings'], 'in_tolerance'));

        // Changing what is expected from now on leaves past results as they were measured.
        $this->putJson("/api/v1/calibrations/{$id}", $this->body(['points' => [['label' => 'Short', 'expected' => 24]]]))->assertOk();
        $this->assertEquals(12, $this->getJson("/api/v1/calibrations/{$id}")->json('calibration.runs.1.readings.0.expected'));

        $this->putJson("/api/v1/calibrations/{$id}/runs/{$runId}", ['performed_on' => '2026-12-08', 'readings' => [['label' => 'Short', 'expected' => 12, 'actual' => 12]]])
            ->assertOk()->assertJsonCount(1, 'run.readings')->assertJsonPath('run.performed_on', '2026-12-08');
        $this->deleteJson("/api/v1/calibrations/{$id}")->assertStatus(422);
        $this->deleteJson("/api/v1/calibrations/{$id}/runs/{$runId}")->assertOk();
        $this->assertCount(1, $this->getJson("/api/v1/calibrations/{$id}")->json('calibration.runs'));
    }

    public function test_bad_input_is_refused(): void
    {
        $id = $this->scheduled();
        $run = fn (array $reading, string $on = '2026-12-16') => $this->postJson("/api/v1/calibrations/{$id}/runs", ['performed_on' => $on, 'readings' => [$reading + ['label' => 'A', 'expected' => 12, 'actual' => 12]]]);
        $run(['actual' => 'about 12'])->assertStatus(422)->assertJsonFragment(['Enter dimensions as a number or a fraction, like 48.375 or 48 3/8.']);
        $run(['actual' => '3/0'])->assertStatus(422);
        $run(['actual' => ''])->assertStatus(422);
        $run([], '2026-12-18')->assertStatus(422);
        $this->postJson('/api/v1/calibrations', $this->body(['points' => []]))->assertStatus(422);
        $this->postJson('/api/v1/calibrations', $this->body(['points' => [['label' => 'A', 'expected' => 1], ['label' => 'a', 'expected' => 2]]]))->assertStatus(422);
        $other = $this->scheduled();
        $runId = $run([])->json('run.id');
        $this->deleteJson("/api/v1/calibrations/{$other}/runs/{$runId}")->assertNotFound();
    }

    public function test_viewers_can_look_but_not_record(): void
    {
        $id = $this->scheduled();
        $role = Role::firstOrCreate(['name' => 'looker'], ['display_name' => 'Looker']);
        $role->permissions()->sync([Permission::firstOrCreate(['name' => 'maintenance.view'], ['display_name' => 'x'])->id]);
        Sanctum::actingAs(User::factory()->create(['role' => 'looker', 'is_active' => true]), ['*']);

        $this->getJson("/api/v1/calibrations/{$id}")->assertOk();
        $this->postJson('/api/v1/calibrations', $this->body())->assertForbidden();
        $this->postJson("/api/v1/calibrations/{$id}/runs", ['performed_on' => '2026-12-16', 'readings' => [['label' => 'A', 'expected' => 1, 'actual' => 1]]])->assertForbidden();
        $this->deleteJson("/api/v1/calibrations/{$id}")->assertForbidden();
        $this->assertSame(1, MachineCalibration::count());
    }

    public function test_a_removed_machine_takes_its_calibrations_off_the_list(): void
    {
        $this->scheduled();
        $this->saw->delete();
        $this->getJson('/api/v1/calibrations')->assertOk()->assertJsonCount(0, 'calibrations');
    }
}
