<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Part numbers the configurator always takes in mill finish (0R), whatever the opening's finish. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configurator_mill_parts', function (Blueprint $table) {
            $table->id();
            $table->string('part_number')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('configurator_mill_parts');
    }
};
