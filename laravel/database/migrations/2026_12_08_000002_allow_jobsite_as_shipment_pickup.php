<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The Jobsite entry (address per shipment, not "Other") can now be picked for a pickup too, not only a drop-off. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('shipment_locations')->where('requires_address', true)->where('saves_visits', false)
            ->where('kind', 'dropoff')->update(['kind' => 'both', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('shipment_locations')->where('requires_address', true)->where('saves_visits', false)
            ->where('kind', 'both')->update(['kind' => 'dropoff', 'updated_at' => now()]);
    }
};
