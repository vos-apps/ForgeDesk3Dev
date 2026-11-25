<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Company calendar: holidays and meeting days, full or partial (quarter-days of an 8h shift, matching
 * the Work Queue schedule). They are marked on the work and shipping queues; they never prevent
 * scheduling. Everyone can read them; calendar.manage edits them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_calendar_events', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('type', 20)->default('holiday'); // holiday | meeting | other
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedSmallInteger('start_quarter')->default(0);
            $table->unsignedSmallInteger('end_quarter')->default(3);
            $table->boolean('affects_work')->default(true);
            $table->boolean('affects_shipping')->default(true);
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['start_date', 'end_date']);
        });

        Permission::firstOrCreate(['name' => 'calendar.manage'], [
            'display_name' => 'Company Calendar: Manage',
            'description' => 'Add, edit and remove company holidays and meeting days',
            'category' => 'calendar',
        ]);
        foreach (['admin', 'manager'] as $role) {
            Role::where('name', $role)->first()?->assignPermission('calendar.manage');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('company_calendar_events');
        Permission::where('name', 'calendar.manage')->delete();
    }
};
