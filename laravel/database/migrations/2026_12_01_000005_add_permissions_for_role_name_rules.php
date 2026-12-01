<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

/**
 * Rules that used to check the role's name become permissions, granted to exactly the roles that passed before.
 * The one difference: they can now be given to other roles.
 */
return new class extends Migration
{
    private const PERMS = [
        'fabrication.work-orders.record-for-others' => ['Work Orders: Record For Others', 'fabrication', ['admin', 'manager']],
        'fabrication.work-orders.completion-email' => ['Work Orders: Send Completion Email', 'fabrication', ['admin', 'manager']],
        'inventory.transactions.manage' => ['Inventory: Change Past Transactions', 'inventory', ['admin']],
    ];

    public function up(): void
    {
        foreach (self::PERMS as $name => [$display, $category, $roles]) {
            Permission::firstOrCreate(['name' => $name], ['display_name' => $display, 'category' => $category]);
            foreach ($roles as $role) {
                Role::where('name', $role)->first()?->assignPermission($name);
            }
        }
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys(self::PERMS))->get()->each(function (Permission $p) {
            $p->roles()->withTrashed()->detach();
            $p->delete();
        });
    }
};
