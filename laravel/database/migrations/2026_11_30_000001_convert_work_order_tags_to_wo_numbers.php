<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Work orders are tagged "WO{number}". `release_code` now holds just the number: each existing work order
 * keeps its own, taken from its custom code, else its release_number ("R2" -> "2", "WO6" -> "6", "1r2" -> "1R2").
 * The old tag is kept in `previous_release_token` so cut lists named with it still resolve.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fd_work_orders', function (Blueprint $table) {
            $table->string('previous_release_token', 50)->nullable()->after('release_code');
            $table->string('previous_release_code', 50)->nullable()->after('previous_release_token');
        });

        foreach (DB::table('fd_work_orders')->orderBy('id')->get(['id', 'release_number', 'release_code']) as $wo) {
            $code = trim((string) $wo->release_code);
            // Drop an old prefix: "WO", or R / Rel / Release / W when a digit follows.
            $number = preg_replace('/^(?:(?:work\s*order|w\/?o)[\s\-_#.:]*|(?:release|rel|r|w)[\s\-_#.:]*(?=\d))/i', '', $code);
            $number = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $number));

            DB::table('fd_work_orders')->where('id', $wo->id)->update([
                'previous_release_token' => $code !== '' ? $code : 'R'.$wo->release_number,
                'previous_release_code' => $wo->release_code,
                'release_code' => $number !== '' ? $number : (string) $wo->release_number,
            ]);
        }
    }

    public function down(): void
    {
        // Work orders created since have no previous tag and keep their number.
        DB::table('fd_work_orders')->whereNotNull('previous_release_token')
            ->update(['release_code' => DB::raw('previous_release_code')]);

        Schema::table('fd_work_orders', fn (Blueprint $table) => $table->dropColumn(['previous_release_token', 'previous_release_code']));
    }
};
