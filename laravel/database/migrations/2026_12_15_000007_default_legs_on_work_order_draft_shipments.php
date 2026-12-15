<?php

use App\Models\BusinessJob;
use App\Services\Shipping\WorkOrderShipmentService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Automatic work-order shipments still in draft with neither leg set get the same legs new ones start with
 * (WorkOrderShipmentService::defaultLegs): from Vos - GR to the Jobsite at the job's site address. Drafts someone
 * already gave a place to, and pickups by others, are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $drafts = DB::table('shipments')
            ->where('status', 'draft')->whereNotNull('work_order_id')
            ->whereNull('pickup_location_id')->whereNull('dropoff_location_id')
            ->where(fn ($q) => $q->where('pickup_by_others', false)->orWhereNull('pickup_by_others'))
            ->get(['id', 'work_order_id']);

        foreach ($drafts as $d) {
            $jobId = DB::table('fd_work_orders')->where('id', $d->work_order_id)->value('business_job_id');
            $legs = WorkOrderShipmentService::defaultLegs($jobId ? BusinessJob::find($jobId) : null);
            if ($legs) {
                DB::table('shipments')->where('id', $d->id)->update($legs + ['updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Not reversed: the legs are ordinary shipment details from now on.
    }
};
