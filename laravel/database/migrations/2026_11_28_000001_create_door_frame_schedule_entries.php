<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a door schedule said about a configuration created from it. An opening can't be saved without hinging and
 * finish, which schedules don't carry, so the size, hand and degrees wait here until the Opening tab is saved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('door_frame_schedule_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('configuration_id')->unique()->constrained('door_frame_configurations')->cascadeOnDelete();
            $table->string('heading_id');
            $table->string('hw_set')->nullable();
            $table->string('door_number', 50);
            // Door opening size in inches (for a pair, the whole opening).
            $table->decimal('opening_width', 10, 4)->nullable();
            $table->decimal('opening_height', 10, 4)->nullable();
            $table->string('hand', 20)->nullable();
            $table->unsignedSmallInteger('degree_active')->nullable();
            $table->unsignedSmallInteger('degree_inactive')->nullable();
            $table->string('source_file')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('door_frame_schedule_entries');
    }
};
