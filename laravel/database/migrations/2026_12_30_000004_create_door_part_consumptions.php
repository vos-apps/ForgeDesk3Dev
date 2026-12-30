<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finished doors take their parts out of stock (dev item #81, see DoorPartConsumption). Doors finished before this
 * keep parts_consumed_at empty on purpose: their stock is left to cycle counts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('door_frame_configurations', function (Blueprint $table) {
            $table->timestamp('parts_consumed_at')->nullable();
        });

        Schema::create('door_part_consumptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained('job_reservations')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('quantity', 12, 1)->default(0); // taken out of stock so far for the job's finished doors
            $table->timestamps();
            $table->unique(['reservation_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('door_part_consumptions');
        Schema::table('door_frame_configurations', function (Blueprint $table) {
            $table->dropColumn('parts_consumed_at');
        });
    }
};
