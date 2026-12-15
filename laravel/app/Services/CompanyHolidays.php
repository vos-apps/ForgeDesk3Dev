<?php

namespace App\Services;

use App\Models\CompanyCalendarEvent;
use Carbon\CarbonImmutable;

/**
 * The holidays the company observes, added to the company calendar automatically. A holiday on a Saturday is
 * observed the Friday before, one on a Sunday the Monday after (so New Year's Day can be observed on Dec 31).
 */
class CompanyHolidays
{
    /** key => name. Fixed dates move off weekends; the Monday and Thursday ones never land on one. */
    private const HOLIDAYS = [
        'new_years_day' => "New Year's Day",
        'memorial_day' => 'Memorial Day',
        'independence_day' => 'Independence Day',
        'labor_day' => 'Labor Day',
        'thanksgiving' => 'Thanksgiving',
        'christmas' => 'Christmas Day',
    ];

    /**
     * The observed holidays of one year, in date order: [key, name, Y-m-d date].
     *
     * @return list<array{key: string, name: string, date: string}>
     */
    public static function forYear(int $year): array
    {
        $list = [];
        foreach (self::HOLIDAYS as $key => $name) {
            $actual = self::date($key, $year);
            $observed = self::observed($actual);
            $list[] = [
                'key' => "$key:$year",
                'name' => $observed->equalTo($actual) ? $name : "$name (observed)",
                'date' => $observed->toDateString(),
            ];
        }
        usort($list, fn ($a, $b) => strcmp($a['date'], $b['date']));

        return $list;
    }

    /**
     * Add the year's holidays that aren't on the calendar yet. One deleted by hand stays deleted, and a holiday
     * someone already entered for that date is kept as it is (tagged, so it is not added a second time).
     *
     * @return int how many were added
     */
    public static function ensure(int $year): int
    {
        $added = 0;
        foreach (self::forYear($year) as $h) {
            if (CompanyCalendarEvent::withTrashed()->where('holiday_key', $h['key'])->exists()) {
                continue;
            }
            $existing = CompanyCalendarEvent::where('type', 'holiday')->whereNull('holiday_key')
                ->whereDate('start_date', '<=', $h['date'])->whereDate('end_date', '>=', $h['date'])->first();
            if ($existing) {
                $existing->forceFill(['holiday_key' => $h['key']])->save();

                continue;
            }
            CompanyCalendarEvent::create([
                'name' => $h['name'],
                'type' => 'holiday',
                'start_date' => $h['date'],
                'end_date' => $h['date'],
                'start_quarter' => 0,
                'end_quarter' => 3,
                'affects_work' => true,
                'affects_shipping' => true,
                'notes' => 'Added automatically',
                'holiday_key' => $h['key'],
            ]);
            $added++;
        }

        return $added;
    }

    private static function date(string $key, int $year): CarbonImmutable
    {
        return match ($key) {
            'new_years_day' => CarbonImmutable::create($year, 1, 1),
            'memorial_day' => CarbonImmutable::parse("last monday of may $year"),
            'independence_day' => CarbonImmutable::create($year, 7, 4),
            'labor_day' => CarbonImmutable::parse("first monday of september $year"),
            'thanksgiving' => CarbonImmutable::parse("fourth thursday of november $year"),
            'christmas' => CarbonImmutable::create($year, 12, 25),
        };
    }

    private static function observed(CarbonImmutable $date): CarbonImmutable
    {
        return match ($date->dayOfWeek) {
            CarbonImmutable::SATURDAY => $date->subDay(),
            CarbonImmutable::SUNDAY => $date->addDay(),
            default => $date,
        };
    }
}
