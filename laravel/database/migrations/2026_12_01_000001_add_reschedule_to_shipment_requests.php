<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A request is either for a new shipment, or to move an existing one (`shipment_id`) to `requested_date`.
 * `previous_date` is where it was when asked; null means it was not scheduled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipment_requests', function (Blueprint $t) {
            $t->string('kind', 20)->default('new'); // new | reschedule
            $t->date('previous_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shipment_requests', fn (Blueprint $t) => $t->dropColumn(['kind', 'previous_date']));
    }
};
