<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Screenshots and pictures attached to development tracker items. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dev_item_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dev_item_id')->constrained('dev_items')->cascadeOnDelete();
            $table->string('original_name', 150);
            $table->string('file_path');
            $table->string('file_mime', 50);
            $table->unsignedInteger('file_size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dev_item_images');
    }
};
