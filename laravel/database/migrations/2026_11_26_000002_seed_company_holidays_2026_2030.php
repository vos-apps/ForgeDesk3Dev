<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Standard company holidays for 2026-2030. A fixed-date holiday landing on a Saturday is observed the
 * Friday before, on a Sunday the Monday after (so New Year's 2028 falls on 2027-12-31). Rows are
 * ordinary calendar entries afterwards, editable under Admin > Company Calendar.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->holidays() as [$name, $date]) {
            // Skip a date already covered by a holiday, whatever it was named when entered by hand
            if (DB::table('company_calendar_events')->where('type', 'holiday')
                ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->exists()) {
                continue;
            }
            DB::table('company_calendar_events')->insert([
                'name' => $name, 'type' => 'holiday', 'start_date' => $date, 'end_date' => $date,
                'start_quarter' => 0, 'end_quarter' => 3, 'affects_work' => true, 'affects_shipping' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach ($this->holidays() as [$name, $date]) {
            DB::table('company_calendar_events')->where('type', 'holiday')->where('name', $name)->whereDate('start_date', $date)->delete();
        }
    }

    /** @return array<int, array{0: string, 1: string}> [name, Y-m-d] */
    private function holidays(): array
    {
        $fixed = function (string $name, string $date): array {
            $day = CarbonImmutable::parse($date);
            $observed = match (true) {
                $day->isSaturday() => $day->subDay(),
                $day->isSunday() => $day->addDay(),
                default => $day,
            };

            return [$observed->equalTo($day) ? $name : "$name (observed)", $observed->format('Y-m-d')];
        };
        $nth = fn (string $which, int $year) => CarbonImmutable::parse("$which $year");

        $list = [];
        foreach (range(2026, 2030) as $year) {
            $thanksgiving = $nth('fourth thursday of november', $year);
            array_push($list,
                $fixed("New Year's Day", "$year-01-01"),
                ['Memorial Day', $nth('last monday of may', $year)->format('Y-m-d')],
                $fixed('Independence Day', "$year-07-04"),
                ['Labor Day', $nth('first monday of september', $year)->format('Y-m-d')],
                ['Thanksgiving Day', $thanksgiving->format('Y-m-d')],
                ['Day after Thanksgiving', $thanksgiving->addDay()->format('Y-m-d')],
                $fixed('Christmas Day', "$year-12-25"),
            );
        }

        return $list;
    }
};
