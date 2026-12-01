<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;

/**
 *  - Managing roles is administrators only, so roles.create/edit/delete go.
 *  - reservations.request goes until reservation requests are built.
 *  - The Fabricator role is retired (shop floor sign-in is Fab Users). It stays if anyone is still assigned to it.
 */
return new class extends Migration
{
    private const REMOVED = ['roles.create', 'roles.edit', 'roles.delete', 'reservations.request'];

    public function up(): void
    {
        Permission::whereIn('name', self::REMOVED)->get()->each(function (Permission $p) {
            $p->roles()->withTrashed()->detach();
            $p->delete();
        });

        if (! User::query()->where('role', 'fabricator')->exists()) {
            // Soft delete: its permissions are kept, so restoring the row brings the role back.
            Role::where('name', 'fabricator')->first()?->delete();
        }
    }

    /** Only the role comes back; the removed permissions had no working effect to restore. */
    public function down(): void
    {
        Role::onlyTrashed()->where('name', 'fabricator')->restore();
    }
};
