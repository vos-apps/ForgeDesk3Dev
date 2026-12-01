<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 *  - fabrication.work-orders.edit is split three ways; every role holding it gets both new parts.
 *  - The nav.* permissions go: menus now follow access (config/pages.php).
 */
return new class extends Migration
{
    private const SPLIT_FROM = 'fabrication.work-orders.edit';

    private const SPLIT_INTO = [
        'fabrication.cut-lists.edit' => 'Fabrication: Edit Cut Lists And Programming',
        'fabrication.shop-setup.manage' => 'Fabrication: Manage Shop Setup',
    ];

    public function up(): void
    {
        // Straight from the pivot, so retired (soft-deleted) roles keep what they had too.
        $source = Permission::where('name', self::SPLIT_FROM)->first();
        $roleIds = $source ? DB::table('role_permissions')->where('permission_id', $source->id)->pluck('role_id') : collect();

        foreach (self::SPLIT_INTO as $name => $display) {
            $permission = Permission::firstOrCreate(['name' => $name], ['display_name' => $display, 'category' => 'fabrication']);
            $permission->roles()->withTrashed()->syncWithoutDetaching($roleIds->all());
        }

        $this->remove(Permission::where('name', 'like', 'nav.%')->get());
    }

    /** The menu permissions aren't restored: nothing would read them without the old menu code. */
    public function down(): void
    {
        $this->remove(Permission::whereIn('name', array_keys(self::SPLIT_INTO))->get());
    }

    private function remove($permissions): void
    {
        $permissions->each(function (Permission $p) {
            $p->roles()->withTrashed()->detach();
            $p->delete();
        });
    }
};
