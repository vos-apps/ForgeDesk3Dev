<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Digital inspection sign-off for the fabrication package. One inspection per door / frame work order line
 * (a door leaf or a frame — one printed sheet), holding a snapshot of that sheet's inspection points so the
 * record keeps what was actually checked even if the configuration is edited afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('door_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('elevation_id')->unique()->constrained('fd_wo_elevations')->cascadeOnDelete();
            // Denormalised for the reports: they filter by job / work order without walking the elevation.
            $table->foreignId('door_frame_configuration_id')->nullable()->constrained('door_frame_configurations')->nullOnDelete();
            $table->foreignId('work_order_id')->nullable()->constrained('fd_work_orders')->nullOnDelete();
            $table->foreignId('business_job_id')->nullable()->constrained('business_jobs')->nullOnDelete();
            $table->string('kind', 10); // door|frame
            $table->string('sheet_title')->nullable();
            $table->string('status', 20)->default('not_started'); // not_started|in_progress|signed_off
            $table->unsignedInteger('total_count')->default(0);
            $table->unsignedInteger('checked_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            // Points marked Fail at some point, then corrected before sign-off.
            $table->unsignedInteger('corrected_count')->default(0);
            $table->foreignId('signed_off_by_id')->nullable()->constrained('fd_users')->nullOnDelete();
            $table->timestamp('signed_off_at')->nullable();
            // Optional supervisor double-check after the fabricator's (final) sign-off.
            $table->string('verify_result', 10)->nullable(); // ok|issue
            $table->text('verify_note')->nullable();
            $table->foreignId('verified_by_fd_user_id')->nullable()->constrained('fd_users')->nullOnDelete();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['business_job_id', 'work_order_id']);
            $table->index('status');
        });

        Schema::create('door_inspection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('door_inspection_id')->constrained('door_inspections')->cascadeOnDelete();
            $table->string('point_key', 120); // "<hwlib item id>:<variable code>", stable across re-linking
            $table->string('code', 80)->nullable();
            $table->string('label');
            $table->string('expected', 60);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('result', 10)->nullable(); // pass|fail|na
            $table->text('note')->nullable();
            $table->boolean('ever_failed')->default(false);
            $table->foreignId('checked_by_id')->nullable()->constrained('fd_users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['door_inspection_id', 'point_key']);
        });

        Schema::create('door_inspection_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('door_inspection_id')->constrained('door_inspections')->cascadeOnDelete();
            $table->foreignId('door_inspection_item_id')->nullable()->constrained('door_inspection_items')->nullOnDelete();
            $table->foreignId('fd_user_id')->nullable()->constrained('fd_users')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 30); // marked|value_changed|point_removed|signed_off|verified
            $table->string('message');
            $table->timestamp('created_at')->nullable();

            $table->index(['door_inspection_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('door_inspection_logs');
        Schema::dropIfExists('door_inspection_items');
        Schema::dropIfExists('door_inspections');
    }
};
