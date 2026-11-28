<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An unequal pair stores the active leaf's share of the opening width; the inactive leaf is the rest.
        // Null means the leaves are equal.
        Schema::table('door_frame_opening_specs', fn (Blueprint $t) => $t->decimal('active_leaf_width', 10, 4)->nullable());
        // Set on generated parts that belong to one leaf of an unequal pair built from a single door config.
        Schema::table('door_frame_door_parts', fn (Blueprint $t) => $t->string('leaf', 10)->nullable());
    }

    public function down(): void
    {
        Schema::table('door_frame_opening_specs', fn (Blueprint $t) => $t->dropColumn('active_leaf_width'));
        Schema::table('door_frame_door_parts', fn (Blueprint $t) => $t->dropColumn('leaf'));
    }
};
