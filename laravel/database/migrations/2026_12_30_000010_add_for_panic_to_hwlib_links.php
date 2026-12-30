<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marks a strike picked for a panic, so another manufacturer's can take the place of the panic's default (dev item #86). */
return new class extends Migration
{
    private const TABLES = ['configurator_hwlib_links', 'configurator_hwlib_set_items'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->boolean('for_panic')->default(false));
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('for_panic'));
        }
    }
};
