<?php

use App\Services\Quality\InspectionSampler;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * QC sampling also covers the work orders that were already open when it started (not archived, not complete):
 * their lines are drawn once, now. Lines already shipped in full or previously delivered are left out. Re-runnable
 * by hand with `php artisan quality:inspections-backfill`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $r = app(InspectionSampler::class)->backfillOpenWorkOrders();
        Log::info('QC sampling backfilled for open work orders', $r);
    }

    public function down(): void
    {
        // Draws are audit records; they are not undone.
    }
};
