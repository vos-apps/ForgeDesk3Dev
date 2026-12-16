<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Scheduled machine calibrations: what to measure, each time it was measured, and every dimension read. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('machine_calibrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_id')->constrained('machines')->cascadeOnDelete();
            $table->string('name');
            $table->text('instructions')->nullable();
            $table->unsignedSmallInteger('interval_count')->default(1);
            $table->string('interval_unit', 10)->default('week');
            $table->date('start_date');
            $table->string('unit', 10)->default('in');
            $table->json('points'); // [{label, expected, tolerance}] the form starts with
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('machine_calibration_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('calibration_id')->constrained('machine_calibrations')->cascadeOnDelete();
            $table->date('performed_on');
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['calibration_id', 'performed_on']);
        });

        Schema::create('machine_calibration_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('machine_calibration_runs')->cascadeOnDelete();
            $table->string('label');
            $table->decimal('expected', 12, 4);
            $table->decimal('actual', 12, 4);
            $table->decimal('tolerance', 10, 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('machine_calibration_readings');
        Schema::dropIfExists('machine_calibration_runs');
        Schema::dropIfExists('machine_calibrations');
    }
};
