<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Making, editing and deleting box labels without full inventory edit rights: admin, manager, office staff and
 * fabricator (the same roles as User::BOX_LABEL_ROLES on the field app). Viewing and printing stay on inventory.view.
 */
return new class extends Migration
{
    private const ROLES = ['admin', 'manager', 'office_staff', 'fabricator'];

    public function up(): void
    {
        $perm = Permission::firstOrCreate(['name' => 'box_labels.manage'], [
            'display_name' => 'Box Labels: Create & Edit',
            'description' => 'Make, edit and delete box labels (viewing and printing need Inventory: View)',
            'category' => 'inventory',
        ]);

        // withTrashed: the retired Fabricator role keeps it too, in case it is restored.
        foreach (Role::withTrashed()->whereIn('name', self::ROLES)->pluck('id') as $roleId) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $roleId, 'permission_id' => $perm->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $id = Permission::where('name', 'box_labels.manage')->value('id');
        if ($id) {
            DB::table('role_permissions')->where('permission_id', $id)->delete();
            Permission::whereKey($id)->delete();
        }
    }
};
