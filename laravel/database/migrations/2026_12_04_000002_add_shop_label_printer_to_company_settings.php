<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The shop's networked Zebra, alongside the office print server in label_printer_host / label_size. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->string('shop_printer_host')->nullable();
            $table->string('shop_label_size', 8)->default('4x3');
            $table->unsignedSmallInteger('shop_printer_dpi')->default(203);
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn(['shop_printer_host', 'shop_label_size', 'shop_printer_dpi']);
        });
    }
};
