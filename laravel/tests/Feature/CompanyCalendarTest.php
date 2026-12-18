<?php

namespace Tests\Feature;

use App\Models\CompanyCalendarEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Company holidays / meeting days and the data the queues read. */
class CompanyCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if ($this->name() !== 'test_standard_holidays_are_seeded_with_weekend_ones_observed_on_a_weekday') {
            CompanyCalendarEvent::query()->forceDelete(); // drop the seeded holidays (events soft-delete now)
        }
    }

    public function test_standard_holidays_are_seeded_with_weekend_ones_observed_on_a_weekday(): void
    {
        $this->seedHolidays(); // already run by the migration: running again must not duplicate
        $byDate = CompanyCalendarEvent::orderBy('start_date')->get()->mapWithKeys(fn ($e) => [$e->start_date->format('Y-m-d') => $e->name]);

        $this->assertCount(35, $byDate);
        $this->assertTrue($byDate->keys()->every(fn ($d) => ! \Carbon\Carbon::parse($d)->isWeekend()));
        $this->assertSame('Independence Day (observed)', $byDate['2026-07-03']); // Saturday -> Friday
        $this->assertSame('Independence Day (observed)', $byDate['2027-07-05']); // Sunday -> Monday
        $this->assertSame("New Year's Day (observed)", $byDate['2027-12-31']);   // 2028-01-01 is a Saturday
        $this->assertSame('Thanksgiving Day', $byDate['2026-11-26']);
        $this->assertSame('Day after Thanksgiving', $byDate['2026-11-27']);
    }

    public function test_seeding_skips_dates_that_already_have_a_holiday(): void
    {
        CompanyCalendarEvent::create(['name' => 'Thanksgiving', 'type' => 'holiday', 'start_date' => '2026-11-26', 'end_date' => '2026-11-27']);

        $this->seedHolidays();

        $this->assertCount(34, CompanyCalendarEvent::all()); // 35 less the two covered days, plus the hand-entered row
        $this->assertSame(0, CompanyCalendarEvent::whereIn('name', ['Thanksgiving Day', 'Day after Thanksgiving'])->whereYear('start_date', 2026)->count());
    }

    private function seedHolidays(): void
    {
        (require database_path('migrations/2026_11_26_000002_seed_company_holidays_2026_2030.php'))->up();
    }

    private function actAs(string $role): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => $role, 'is_active' => true]), ['*']);
    }

    private function payload(array $over = []): array
    {
        return $over + ['name' => 'Thanksgiving', 'type' => 'holiday', 'start_date' => today()->format('Y-m-d')];
    }

    public function test_full_day_ranges_and_partial_days_can_be_managed(): void
    {
        $this->actAs('admin');

        $id = $this->postJson('/api/v1/calendar-events', $this->payload(['start_date' => '2026-11-26', 'end_date' => '2026-11-27']))
            ->assertCreated()
            ->assertJson(['start_date' => '2026-11-26', 'end_date' => '2026-11-27', 'start_quarter' => 0, 'end_quarter' => 3, 'affects_work' => true, 'affects_shipping' => true])
            ->json('id');

        $this->patchJson("/api/v1/calendar-events/{$id}", $this->payload(['name' => 'Safety meeting', 'type' => 'meeting', 'start_date' => '2026-12-02', 'start_quarter' => 0, 'end_quarter' => 0, 'affects_shipping' => false]))
            ->assertOk()->assertJson(['end_date' => '2026-12-02', 'end_quarter' => 0, 'affects_shipping' => false]);

        $this->deleteJson("/api/v1/calendar-events/{$id}")->assertOk();
        $this->assertNull(CompanyCalendarEvent::find($id));
    }

    public function test_invalid_spans_are_rejected(): void
    {
        $this->actAs('admin');

        $this->postJson('/api/v1/calendar-events', $this->payload(['start_date' => '2026-11-27', 'end_date' => '2026-11-26']))->assertStatus(422);
        $this->postJson('/api/v1/calendar-events', $this->payload(['start_quarter' => 2, 'end_quarter' => 1]))->assertStatus(422);
        $this->postJson('/api/v1/calendar-events', $this->payload(['start_date' => '2026-11-26', 'end_date' => '2026-11-27', 'end_quarter' => 1]))->assertStatus(422);
        $this->postJson('/api/v1/calendar-events', $this->payload(['type' => 'party']))->assertStatus(422);
    }

    public function test_range_filter_returns_overlapping_events(): void
    {
        $this->actAs('admin');
        foreach ([['Before', '2026-11-01', '2026-11-01'], ['Straddles', '2026-11-07', '2026-11-09'], ['Last day', '2026-11-22', '2026-11-22'], ['After', '2026-11-23', '2026-11-23']] as [$name, $from, $to]) {
            CompanyCalendarEvent::create(['name' => $name, 'type' => 'other', 'start_date' => $from, 'end_date' => $to]);
        }

        $res = $this->getJson('/api/v1/calendar-events?from=2026-11-09&to=2026-11-22')->assertOk();

        $this->assertSame(['Straddles', 'Last day'], array_column($res->json(), 'name'));
    }

    public function test_anyone_can_read_but_only_managers_can_change(): void
    {
        $this->actAs('viewer');
        $this->getJson('/api/v1/calendar-events')->assertOk();
        $this->postJson('/api/v1/calendar-events', $this->payload())->assertForbidden();

        $this->actAs('manager');
        $this->postJson('/api/v1/calendar-events', $this->payload())->assertCreated();
    }

    public function test_work_queue_carries_only_events_that_mark_the_work_queue(): void
    {
        $this->actAs('admin');
        $this->postJson('/api/v1/calendar-events', $this->payload(['name' => 'Shop closed']))->assertCreated();
        $this->postJson('/api/v1/calendar-events', $this->payload(['name' => 'No trucks', 'affects_work' => false]))->assertCreated();

        $res = $this->getJson('/api/v1/work-queue')->assertOk();

        $this->assertSame(['Shop closed'], array_column($res->json('calendar_events'), 'name'));
    }

    public function test_the_admin_page_has_the_calendar_section(): void
    {
        $this->get('/admin')->assertOk()->assertSee('id="tab-calendar"', false);
    }
}
