<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Company holidays filled in automatically (App\Services\CompanyHolidays). `holiday_key` (e.g. "thanksgiving:2027")
 * marks a generated holiday so it is added once; deleting an event now soft-deletes it, so a holiday someone removed
 * (the shop works that day) is not added back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_calendar_events', function (Blueprint $table) {
            $table->string('holiday_key', 60)->nullable()->unique();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('company_calendar_events', function (Blueprint $table) {
            $table->dropUnique(['holiday_key']);
            $table->dropColumn(['holiday_key', 'deleted_at']);
        });
    }
};
