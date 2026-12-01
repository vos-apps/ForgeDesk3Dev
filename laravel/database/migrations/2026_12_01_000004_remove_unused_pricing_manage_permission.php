<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;

/** pricing.manage never gated anything. */
return new class extends Migration
{
    public function up(): void
    {
        Permission::where('name', 'pricing.manage')->get()->each(function (Permission $p) {
            $p->roles()->withTrashed()->detach();
            $p->delete();
        });
    }

    /** Nothing to restore: it had no effect. */
    public function down(): void {}
};
