<?php

namespace Tests\Feature;

use App\Models\CompanyCalendarEvent;
use App\Services\CompanyHolidays;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyHolidaysTest extends TestCase
{
    use RefreshDatabase;

    private function dates(int $year): array
    {
        return array_column(CompanyHolidays::forYear($year), 'date', 'key');
    }

    public function test_weekend_holidays_move_to_friday_or_monday(): void
    {
        $this->assertSame([
            'new_years_day:2026' => '2026-01-01',
            'memorial_day:2026' => '2026-05-25',
            'independence_day:2026' => '2026-07-03',   // Saturday -> Friday
            'labor_day:2026' => '2026-09-07',
            'thanksgiving:2026' => '2026-11-26',
            'christmas:2026' => '2026-12-25',
        ], $this->dates(2026));

        $this->assertSame('2027-07-05', $this->dates(2027)['independence_day:2027']);   // Sunday -> Monday
        $this->assertSame('2027-12-24', $this->dates(2027)['christmas:2027']);          // Saturday -> Friday
        $this->assertSame('2027-12-31', $this->dates(2028)['new_years_day:2028']);      // into the year before
    }

    public function test_adds_once_keeps_hand_entered_ones_and_respects_deletes(): void
    {
        CompanyCalendarEvent::query()->forceDelete();   // a migration seeds holidays through 2030
        CompanyCalendarEvent::create(['name' => 'Thanksgiving Day', 'type' => 'holiday', 'start_date' => '2026-11-26', 'end_date' => '2026-11-26']);

        $this->assertSame(5, CompanyHolidays::ensure(2026));
        $this->assertSame(0, CompanyHolidays::ensure(2026));
        $this->assertSame(6, CompanyCalendarEvent::count());
        $this->assertSame('thanksgiving:2026', CompanyCalendarEvent::where('name', 'Thanksgiving Day')->value('holiday_key'));

        CompanyCalendarEvent::where('holiday_key', 'labor_day:2026')->first()->delete();
        $this->assertSame(0, CompanyHolidays::ensure(2026));
        $this->assertSame(5, CompanyCalendarEvent::count());
    }
}
