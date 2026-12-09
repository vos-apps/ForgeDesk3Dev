<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales tax per supplier (e.g. 6% on MSC Direct). A purchase order keeps the supplier's rate while it is still
 * editable and freezes it after that; total_amount includes the tax.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->decimal('tax_rate', 6, 3)->default(0)->after('minimum_order_amount');
        });
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->decimal('tax_rate', 6, 3)->default(0)->after('total_amount');
            $table->decimal('tax_amount', 12, 2)->default(0)->after('tax_rate');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['tax_rate', 'tax_amount']);
        });
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('tax_rate');
        });
    }
};
