<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\MaintenanceRecord;
use App\Models\MaintenanceTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MaintenanceTaskTest extends TestCase
{
    use RefreshDatabase;

    private Machine $saw;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 10:00:00');
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $this->saw = Machine::create(['name' => 'Saw 1', 'equipment_type' => 'machine']);
    }

    private function task(array $attrs = []): MaintenanceTask
    {
        return MaintenanceTask::create($attrs + [
            'machine_id' => $this->saw->id, 'title' => 'Blade change', 'interval_count' => 2, 'interval_unit' => 'week',
            'start_date' => '2026-11-01', 'status' => 'active', 'priority' => 'medium',
        ]);
    }

    public function test_editing_a_task_saves_its_frequency(): void
    {
        $t = $this->task();
        $res = $this->putJson("/api/v1/maintenance-tasks/{$t->id}", [
            'machine_id' => $this->saw->id, 'title' => 'Blade change', 'interval_count' => 1, 'interval_unit' => 'month',
            'start_date' => '2026-11-01', 'status' => 'active', 'priority' => 'high',
        ])->assertOk();

        $t->refresh();
        $this->assertSame(1, $t->interval_count);
        $this->assertSame('month', $t->interval_unit);
        $this->assertSame('Monthly', $t->frequency);
        $this->assertSame('high', $t->priority);
        $res->assertJsonPath('id', $t->id)->assertJsonPath('start_date', '2026-11-01')->assertJsonPath('next_due_date', '2026-12-01');
    }

    public function test_a_task_can_be_deleted(): void
    {
        $t = $this->task();
        $this->deleteJson("/api/v1/maintenance-tasks/{$t->id}")->assertNoContent();
        $this->assertSoftDeleted($t);
    }

    public function test_an_interval_needs_both_parts_and_starts_today_by_default(): void
    {
        $base = ['machine_id' => $this->saw->id, 'title' => 'Oil'];
        $this->postJson('/api/v1/maintenance-tasks', $base + ['interval_count' => 3])->assertStatus(422);
        $this->postJson('/api/v1/maintenance-tasks', $base + ['interval_unit' => 'day'])->assertStatus(422);

        $this->postJson('/api/v1/maintenance-tasks', $base + ['interval_count' => 3, 'interval_unit' => 'day'])->assertCreated()
            ->assertJsonPath('start_date', '2026-12-09')->assertJsonPath('frequency_label', 'Every 3 days')->assertJsonPath('next_due_date', '2026-12-12');
        $this->postJson('/api/v1/maintenance-tasks', $base)->assertCreated()
            ->assertJsonPath('frequency', 'As required')->assertJsonPath('next_due_date', null);
    }

    public function test_next_due_follows_the_last_service_and_paused_tasks_are_never_overdue(): void
    {
        $t = $this->task(['interval_count' => 1, 'interval_unit' => 'month', 'start_date' => '2026-08-31']);
        $this->assertSame('2026-09-30', $t->next_due_date, 'no month overflow');
        $this->assertTrue($t->is_overdue);

        MaintenanceRecord::create(['machine_id' => $this->saw->id, 'task_id' => $t->id, 'performed_at' => '2026-12-01']);
        $t = $t->fresh();
        $this->assertSame('2026-12-01', $t->last_performed_at);
        $this->assertSame('2027-01-01', $t->next_due_date);
        $this->assertFalse($t->is_overdue);

        $t->update(['start_date' => '2026-01-01']);
        MaintenanceRecord::where('task_id', $t->id)->delete();
        $t = $t->fresh();
        $this->assertTrue($t->is_overdue);
        $t->update(['status' => 'paused']);
        $this->assertFalse($t->fresh()->is_overdue);
    }

    public function test_service_records_can_be_edited_and_deleted_and_keep_the_machine_in_step(): void
    {
        $other = Machine::create(['name' => 'Saw 2', 'equipment_type' => 'machine']);
        $r = MaintenanceRecord::create(['machine_id' => $this->saw->id, 'performed_at' => '2026-12-01', 'downtime_minutes' => 30]);
        $this->assertSame(30, (int) $this->saw->fresh()->total_downtime_minutes);

        $this->putJson("/api/v1/maintenance-records/{$r->id}", ['machine_id' => $other->id, 'performed_at' => '2026-12-02', 'downtime_minutes' => 45])
            ->assertOk()->assertJsonPath('performed_at', '2026-12-02');
        $this->assertSame(0, (int) $this->saw->fresh()->total_downtime_minutes, 'the machine it moved off');
        $this->assertNull($this->saw->fresh()->last_service_at);
        $this->assertSame(45, (int) $other->fresh()->total_downtime_minutes);

        $this->deleteJson("/api/v1/maintenance-records/{$r->id}")->assertNoContent();
        $this->assertSoftDeleted($r);
        $this->assertNull($other->fresh()->last_service_at);
    }
}
