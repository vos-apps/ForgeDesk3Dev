<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * inventory_locations.quantity_committed was a per-bin figure only ever typed in by hand on a product's
 * locations tab; reservations never set it. Commitments are the product's, from open job reservations, so the
 * leftover values (which still limited transfers out of those bins) are cleared. The column stays, at 0.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('inventory_locations')->where('quantity_committed', '!=', 0)->update(['quantity_committed' => 0]);
    }

    public function down(): void
    {
        // The hand-typed values are not kept.
    }
};
