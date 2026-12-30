<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Which hardware documents print with the fabrication package (dev items #18 and #19). Templates start on. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configurator_hwlib_item_documents', function (Blueprint $table) {
            $table->boolean('print_with_package')->default(false);
        });
        DB::table('configurator_hwlib_item_documents')->where('doc_type', 'template')->update(['print_with_package' => true]);
    }

    public function down(): void
    {
        Schema::table('configurator_hwlib_item_documents', function (Blueprint $table) {
            $table->dropColumn('print_with_package');
        });
    }
};
