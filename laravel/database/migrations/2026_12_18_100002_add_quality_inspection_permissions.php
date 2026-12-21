<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

/**
 * Fabrication inspections:
 *  - quality.inspections.view      — due lists, inspection log, compliance report (admin, manager, office_staff)
 *  - quality.inspections.perform   — record an inspection from the office (admin, manager)
 *  - quality.inspections.configure — edit check sheets and waive an FAI (admin, manager)
 *  - quality.inspections.override  — release a shipment held for a QC inspection (admin only)
 *
 * Shop-floor users record inspections from the kiosk with their PIN; no permission is involved there.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'quality.inspections.view' => ['Inspections: View', 'See inspections due, the inspection log and the compliance report'],
        'quality.inspections.perform' => ['Inspections: Record', 'Record a QC or first article inspection from the office'],
        'quality.inspections.configure' => ['Inspections: Configure', 'Edit inspection check sheets and waive a first article inspection'],
        'quality.inspections.override' => ['Inspections: Override shipping hold', 'Release a shipment held for a QC inspection'],
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $name => [$display, $description]) {
            Permission::firstOrCreate(['name' => $name], ['display_name' => $display, 'description' => $description, 'category' => 'quality']);
        }

        $grants = [
            'admin' => array_keys(self::PERMISSIONS),
            'manager' => ['quality.inspections.view', 'quality.inspections.perform', 'quality.inspections.configure'],
            'office_staff' => ['quality.inspections.view'],
        ];
        foreach ($grants as $role => $names) {
            $model = Role::where('name', $role)->first();
            foreach ($names as $name) {
                $model?->assignPermission($name);
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::PERMISSIONS) as $name) {
            $perm = Permission::where('name', $name)->first();
            if ($perm) {
                $perm->roles()->detach();
                $perm->delete();
            }
        }
    }
};
