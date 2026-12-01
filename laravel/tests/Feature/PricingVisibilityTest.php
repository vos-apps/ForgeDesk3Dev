<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PricingVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function actAs(array $permissions, string $role = 'tester'): void
    {
        $r = Role::firstOrCreate(['name' => $role], ['display_name' => $role]);
        $r->syncPermissions($permissions);
        Sanctum::actingAs(User::factory()->create(['role' => $role, 'is_active' => true]), ['*']);
    }

    private function product(): Product
    {
        $product = Product::create(['sku' => 'P-1', 'part_number' => 'P-1', 'description' => 'Part', 'unit_cost' => 12.34, 'net_cost' => 9.87,
            'quantity_on_hand' => 5, 'minimum_quantity' => 10, 'unit_of_measure' => 'EA', 'is_active' => true,
            'supplier_id' => Supplier::create(['name' => 'Acme'])->id]);
        $product->forceFill(['status' => 'low'])->saveQuietly();   // so the low stock report lists it

        return $product;
    }

    public function test_json_carries_prices_only_with_the_permission(): void
    {
        $p = $this->product();
        $this->actAs(['inventory.view', 'pricing.view']);
        $this->getJson("/api/v1/products/{$p->id}")->assertOk()->assertSee('12.34')->assertSee('unit_cost');

        $this->actAs(['inventory.view', 'reports.view'], 'no_prices');
        foreach (["/api/v1/products/{$p->id}", '/api/v1/products?search=P-1', '/api/v1/reports/inventory/data', '/api/v1/reports/low-stock'] as $url) {
            $body = $this->getJson($url)->assertOk()->getContent();
            foreach (['unit_cost', 'net_cost', 'pack_cost', 'total_value', 'price_per', '12.34', '9.87'] as $needle) {
                $this->assertStringNotContainsString($needle, $body, "$url leaks $needle");
            }
            $this->assertStringContainsString('P-1', $body, $url);
        }
    }

    public function test_exports_leave_price_columns_out(): void
    {
        $this->product();
        $urls = ['/api/v1/reports/inventory/csv', '/api/v1/export/products', '/api/v1/reports/export?type=low_stock'];

        $this->actAs(['reports.view', 'reports.export'], 'no_prices');
        foreach ($urls as $url) {
            $csv = $this->get($url)->assertOk()->streamedContent();
            $this->assertStringContainsString('Description', $csv);
            foreach (['Cost', 'Value', '12.34', '9.87'] as $needle) {
                $this->assertStringNotContainsString($needle, $csv, "$url leaks $needle");
            }
            $rows = array_map(fn ($l) => count(str_getcsv($l, escape: '\\')), array_filter(explode("\n", $csv)));
            $this->assertCount(1, array_unique($rows), "$url has ragged columns");
        }

        $this->actAs(['reports.view', 'reports.export', 'pricing.view']);
        $this->assertStringContainsString('12.34', $this->get($urls[0])->streamedContent());
    }

    public function test_pdf_views_hide_prices(): void
    {
        $this->product();
        $data = ['products' => [['sku' => 'P-1', 'description' => 'Part', 'category' => null, 'on_hand' => 5, 'available' => 5,
            'minimum' => 10, 'reorder_point' => 0, 'unit_cost' => 12.34, 'status' => 'low']],
            'summary' => ['critical_stock' => 0, 'low_stock' => 1, 'total_items' => 1, 'total_value' => 61.70]];

        $this->actAs(['reports.view'], 'no_prices');
        $html = view('pdfs.low-stock-report', $data)->render();
        $this->assertStringNotContainsString('12.34', $html);
        $this->assertStringNotContainsString('61.70', $html);

        $this->actAs(['pricing.view']);
        $this->assertStringContainsString('12.34', view('pdfs.low-stock-report', $data)->render());

        // Every report PDF still renders without prices.
        $this->actAs(['reports.view', 'reports.export'], 'no_prices');
        foreach (['low-stock', 'committed-parts', 'reorder-recommendations', 'obsolete', 'monthly-statement', 'inventory'] as $report) {
            $this->get("/api/v1/reports/{$report}/pdf")->assertOk();
        }
    }

    public function test_editing_a_product_without_the_permission_keeps_its_price(): void
    {
        $p = $this->product();
        $this->actAs(['inventory.view', 'inventory.edit'], 'no_prices');
        $this->putJson("/api/v1/products/{$p->id}", ['sku' => 'P-1', 'description' => 'Renamed', 'minimum_quantity' => 10,
            'unit_of_measure' => 'EA', 'supplier_id' => $p->supplier_id, 'unit_cost' => 0, 'net_cost' => 0])->assertOk();
        $p->refresh();
        $this->assertSame('Renamed', $p->description);
        $this->assertSame('12.34', $p->unit_cost);
        $this->assertSame('9.87', $p->net_cost);
    }

    public function test_editing_a_supplier_without_the_permission_keeps_its_minimum_order(): void
    {
        $s = Supplier::create(['name' => 'Acme', 'minimum_order_amount' => 250]);
        $this->actAs(['inventory.view', 'inventory.edit'], 'no_prices');
        $this->putJson("/api/v1/suppliers/{$s->id}", ['name' => 'Acme Co', 'minimum_order_amount' => null])->assertOk();
        $this->assertSame('Acme Co', $s->fresh()->name);
        $this->assertSame('250.00', $s->fresh()->minimum_order_amount);
    }

    public function test_fabricator_role_is_retired(): void
    {
        $this->assertNull(Role::where('name', 'fabricator')->first());
        $this->assertDatabaseMissing('permissions', ['name' => 'roles.edit']);
        $this->assertDatabaseMissing('permissions', ['name' => 'reservations.request']);
    }

    public function test_only_administrators_change_roles(): void
    {
        $role = Role::firstOrCreate(['name' => 'manager'], ['display_name' => 'Manager']);
        $this->actAs(['roles.view'], 'manager');
        $this->postJson('/api/v1/roles', ['name' => 'x', 'display_name' => 'X'])->assertForbidden();
        $this->postJson("/api/v1/roles/{$role->id}/permissions", ['permissions' => ['pricing.view']])->assertForbidden();
        $this->putJson("/api/v1/roles/{$role->id}", ['permissions' => ['pricing.view']])->assertForbidden();
        $this->deleteJson("/api/v1/roles/{$role->id}")->assertForbidden();

        $this->actAs([], 'admin');
        $this->postJson('/api/v1/roles', ['name' => 'x', 'display_name' => 'X'])->assertSuccessful();
    }
}
