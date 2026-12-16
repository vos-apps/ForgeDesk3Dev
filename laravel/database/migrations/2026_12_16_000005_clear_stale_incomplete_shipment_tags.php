<?php

use App\Models\FdWoElevation;
use App\Services\Shipping\WorkOrderShipmentService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Loads still waiting for verification whose elevations were marked complete after the truck left, with a completion
 * date before it: takes the automatic partial tag (and the follow-up delivery it made) off, as now happens by itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('shipment_elevations')->where('partial', true)->where('partial_note', WorkOrderShipmentService::INCOMPLETE_NOTE)->pluck('elevation_id')->unique();
        $service = app(WorkOrderShipmentService::class);
        FdWoElevation::whereIn('id', $ids)->whereNotNull('date_completed')->get()->each(fn ($e) => $service->clearIncompleteTags($e));
    }

    public function down(): void
    {
        // The tags were wrong; there is nothing to put back.
    }
};
