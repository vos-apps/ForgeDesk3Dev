<?php

namespace App\Console\Commands;

use App\Services\CompanyHolidays;
use Illuminate\Console\Command;

class AddCompanyHolidays extends Command
{
    protected $signature = 'calendar:add-holidays {year?* : Years to fill in (default: this year and next)}';

    protected $description = "Add the company's observed holidays to the company calendar (skips ones already there or deleted by hand)";

    public function handle(): int
    {
        $years = $this->argument('year') ?: [now()->year, now()->year + 1];
        foreach ($years as $year) {
            $added = CompanyHolidays::ensure((int) $year);
            $this->info("$year: added $added holiday".($added === 1 ? '' : 's').'.');
        }

        return self::SUCCESS;
    }
}
