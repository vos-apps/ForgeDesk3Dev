<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\FdWorkOrder;
use App\Models\InventoryTransaction;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PermissionCatalogTest extends TestCase
{
    use RefreshDatabase;

    /** @return \Illuminate\Support\Collection<int, string> */
    private function catalogNames()
    {
        return collect(config('permissions'))->flatMap(fn ($sections) => collect($sections)->flatMap(fn ($entries) => array_keys($entries)))->values();
    }

    /** Fails when a migration adds or removes a permission without config/permissions.php following. */
    public function test_catalog_lists_every_permission_exactly_once(): void
    {
        $listed = $this->catalogNames();

        $this->assertSame([], $listed->duplicates()->values()->all(), 'listed twice');
        $this->assertSame([], Permission::pluck('name')->diff($listed)->values()->all(), 'missing from config/permissions.php');
        $this->assertSame([], $listed->diff(Permission::pluck('name'))->values()->all(), 'in config/permissions.php but not a permission');
    }

    /** Former role-name rules: same roles as before, but now grantable to others. */
    public function test_former_role_name_rules_follow_their_permissions(): void
    {
        $holders = fn (string $p) => Permission::where('name', $p)->firstOrFail()->roles()->pluck('name')->sort()->values()->all();
        $this->assertSame(['admin', 'manager'], $holders('fabrication.work-orders.record-for-others'));
        $this->assertSame(['admin', 'manager'], $holders('fabrication.work-orders.completion-email'));
        $this->assertSame(['admin'], $holders('inventory.transactions.manage'));

        $role = Role::create(['name' => 'lead', 'display_name' => 'Lead']);
        $lead = User::factory()->create(['role' => 'lead', 'is_active' => true]);
        $product = Product::create(['sku' => 'PERM-1', 'description' => 'Part', 'unit_cost' => 1, 'quantity_on_hand' => 0,
            'minimum_quantity' => 0, 'unit_of_measure' => 'EA', 'is_active' => true, 'supplier_id' => Supplier::create(['name' => 'Acme'])->id]);
        $transaction = InventoryTransaction::create(['product_id' => $product->id, 'type' => 'receipt', 'quantity' => 0,
            'quantity_before' => 0, 'quantity_after' => 0, 'reference_number' => 'R-1', 'transaction_date' => now()]);
        $job = BusinessJob::create(['job_number' => 'J-1', 'job_name' => 'Job', 'status' => 'active']);
        $wo = FdWorkOrder::create(['business_job_id' => $job->id, 'release_number' => 1, 'status' => 'active']);
        $try = function (array $permissions) use ($role, $lead, $transaction, $wo) {
            $role->syncPermissions($permissions);
            Sanctum::actingAs($lead->fresh(), ['*']);

            return [
                // 422: past the permission gate, then refused because the work order isn't complete.
                $this->postJson("/api/v1/work-orders/{$wo->id}/completion-email")->status(),
                $this->deleteJson("/api/v1/transactions/{$transaction->id}")->status(),
            ];
        };
        $base = ['fabrication.work-orders.view', 'fabrication.work-orders.edit', 'inventory.view', 'inventory.adjust'];

        $this->assertSame([403, 403], $try($base));
        $this->assertSame([422, 200], $try([...$base, 'fabrication.work-orders.completion-email', 'inventory.transactions.manage']));
    }

    public function test_screen_gets_the_catalog_order_and_wording_and_keeps_unlisted_permissions(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        Permission::create(['name' => 'new.thing', 'display_name' => 'New thing', 'category' => 'new']);

        $groups = $this->getJson('/api/v1/permissions')->assertOk()->json();

        $this->assertSame([...array_keys(config('permissions')), 'Other'], array_column($groups, 'category'));
        $names = collect($groups)->flatMap(fn ($g) => $g['sections'])->flatMap(fn ($s) => array_column($s['permissions'], 'name'));
        $this->assertSame([...$this->catalogNames()->all(), 'new.thing'], $names->all());
        $this->assertSame('View prices', $groups[0]['sections'][0]['permissions'][0]['display_name']);
    }
}
