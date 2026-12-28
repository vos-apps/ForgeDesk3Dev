<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An inspection point's expected value is copied from the hardware library, where it is free text of any length. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('door_inspection_items', fn (Blueprint $table) => $table->text('expected')->change());
        Schema::table('quality_inspection_items', fn (Blueprint $table) => $table->text('expected')->nullable()->change());
    }

    public function down(): void
    {
        // Left as text: narrowing would fail on, or cut, the longer values.
    }
};
