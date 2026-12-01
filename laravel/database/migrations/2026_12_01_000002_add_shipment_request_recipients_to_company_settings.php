<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Who is emailed about shipping requests. Editable in Admin → Shipping Settings. */
return new class extends Migration
{
    /** Starting list: Jon, Jason and Graeme. */
    private const DEFAULT_EMAILS = ['jonk@vosglass.com', 'jmeredith@vosglass.com', 'gdoan@vosglass.com'];

    public function up(): void
    {
        Schema::table('company_settings', fn (Blueprint $t) => $t->json('shipment_request_notify_user_ids')->nullable());

        $ids = DB::table('users')->whereIn(DB::raw('LOWER(email)'), self::DEFAULT_EMAILS)->orderBy('id')->pluck('id')->all();
        if ($ids !== []) {
            // The settings row is created on first use, so it may not exist yet.
            $row = DB::table('company_settings')->orderBy('id')->value('id')
                ?? DB::table('company_settings')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
            DB::table('company_settings')->where('id', $row)->update(['shipment_request_notify_user_ids' => json_encode($ids)]);
        }
    }

    public function down(): void
    {
        Schema::table('company_settings', fn (Blueprint $t) => $t->dropColumn('shipment_request_notify_user_ids'));
    }
};
