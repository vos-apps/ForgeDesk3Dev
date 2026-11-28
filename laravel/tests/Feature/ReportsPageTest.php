<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\FdUser;
use App\Models\FdWorkOrder;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The Reports page: every control has something behind it, and usage counts all the ways stock goes out. */
class ReportsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
    }

    public function test_every_button_and_control_calls_a_function_the_page_defines(): void
    {
        $page = view('reports', ['initialReport' => null])->render();

        preg_match_all('/\bon(?:click|change|input|keydown)="([^"]*)"/', view('reports', ['initialReport' => null])->renderSections()['content'], $handlers);
        $called = [];
        foreach ($handlers[1] as $code) {
            preg_match_all('/(?<![.\w])([A-Za-z_]\w*)\(/', $code, $names);
            $called = array_merge($called, $names[1]);
        }
        $this->assertContains('exportReport', $called);

        foreach (array_diff(array_unique($called), ['if', 'confirm']) as $name) {
            $this->assertMatchesRegularExpression("/function\\s+{$name}\\b|\\b{$name}\\s*=/", $page, "{$name}() is called but never defined");
        }
    }

    public function test_every_sortable_table_has_sort_state_and_a_renderer(): void
    {
        $content = view('reports', ['initialReport' => null])->renderSections()['content'];
        preg_match_all('/data-report="([A-Za-z]+)"/', $content, $tables);

        foreach (array_unique($tables[1]) as $table) {
            $this->assertMatchesRegularExpression("/\\n\\s+{$table}: \\{ sortBy:/", $content, "{$table} has no sort state");
            if ($table !== 'inventory') {
                $this->assertStringContainsString("case '{$table}':", $content);
            }
        }
    }

    public function test_usage_and_obsolete_count_every_way_stock_goes_out(): void
    {
        $supplier = Supplier::create(['name' => 'S']);
        $make = fn (string $sku) => Product::create(['sku' => $sku, 'part_number' => $sku, 'description' => $sku, 'supplier_id' => $supplier->id,
            'unit_cost' => 1, 'quantity_on_hand' => 10, 'quantity_committed' => 0, 'is_active' => true]);
        [$used, $counted] = [$make('USED'), $make('COUNTED')];
        $log = fn (Product $p, string $type, float $qty) => InventoryTransaction::create(['product_id' => $p->id, 'type' => $type, 'quantity' => $qty,
            'quantity_before' => 10, 'quantity_after' => 10 + $qty, 'transaction_date' => now()->subDays(3)->subHours(5)]);
        foreach (['fulfillment' => -0.1, 'issue' => -0.2, 'job_issue' => -2, 'shipment' => -1] as $type => $qty) {
            $log($used, $type, $qty);
        }
        // A count correction lowers stock but isn't usage.
        $log($counted, 'cycle_count', -4);

        $usage = $this->getJson('/api/v1/reports/usage-analytics?days=30')->assertOk();
        $this->assertSame(3.3, $usage->json('summary.total_shipments'));
        $this->assertSame(3.3, $usage->json('by_date.0.shipments'));

        // Used three days ago: not obsolete over 180 days, but it is over 1 day.
        // (Migrations seed catalog products, so look only at the two made here.)
        $skus = fn ($res) => collect($res->json('obsolete_candidates'))->keyBy('sku')->only(['USED', 'COUNTED']);
        $this->assertSame(['COUNTED'], $skus($this->getJson('/api/v1/reports/obsolete?inactive_days=180'))->keys()->all());
        $recent = $skus($this->getJson('/api/v1/reports/obsolete?inactive_days=1')->assertOk());
        $this->assertSame(3, $recent['USED']['days_since_last_use']);
        $this->assertSame(999, $recent['COUNTED']['days_since_last_use']);
    }

    public function test_work_order_backlog_csv_downloads(): void
    {
        $job = BusinessJob::create(['job_number' => 'J1', 'job_name' => 'Job']);
        $wo = FdWorkOrder::create(['business_job_id' => $job->id, 'release_number' => 1, 'release_token' => 'WO1', 'status' => 'active']);
        $wo->assignedUsers()->attach(FdUser::create(['name' => 'Pat Fabricator'])->id);

        $csv = $this->get('/api/v1/reports/export?type=work_order_backlog')->assertOk()->streamedContent();

        $this->assertStringContainsString('Pat Fabricator', $csv);
    }

    public function test_monthly_statement_opens_on_the_current_month(): void
    {
        $this->travelTo('2026-11-15 12:00:00');

        $content = view('reports', ['initialReport' => null])->renderSections()['content'];

        $this->assertMatchesRegularExpression('/<option value="11"\s+selected[^>]*>November/', $content);
        $this->assertMatchesRegularExpression('/<option value="2026"\s+selected/', $content);
    }
}
