<?php

namespace Tests\Feature;

use App\Mcp\Servers\ForgeDeskServer;
use App\Mcp\Tools\ReadOnlyTool;
use App\Models\BusinessJob;
use App\Models\InventoryLocation;
use App\Models\JobReservation;
use App\Models\JobReservationItem;
use App\Models\McpToken;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The read-only Claude connector at /mcp: who gets in, what each role sees, and that its token opens nothing else. */
class McpConnectorTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(array $permissions, array $attributes = []): User
    {
        $role = Role::create(['name' => 'mcp_'.uniqid(), 'display_name' => 'MCP test']);
        $role->permissions()->sync(Permission::whereIn('name', $permissions)->pluck('id'));
        $this->assertCount(count($permissions), $role->permissions()->get());

        return User::factory()->create(['role' => $role->name, 'is_active' => true] + $attributes);
    }

    private function rpc(?string $token, string $method, array $params = [])
    {
        return $this->withHeaders($token ? ['Authorization' => "Bearer {$token}"] : [])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params]);
    }

    private function token(User $user): string
    {
        return McpToken::issue($user, 'Test', 30)[1];
    }

    /** @return array{0: bool, 1: mixed} whether the tool failed, and its decoded answer */
    private function ask(User $user, string $tool, array $args): array
    {
        $result = $this->rpc($this->token($user), 'tools/call', ['name' => $tool, 'arguments' => (object) $args])
            ->assertOk()->json('result');
        $text = $result['content'][0]['text'];

        return [$result['isError'], json_decode($text, true) ?? $text];
    }

    private function product(array $attributes = []): Product
    {
        return Product::create($attributes + ['sku' => 'P1135-BL', 'part_number' => 'P1135', 'finish' => 'BL', 'description' => 'Head member',
            'unit_cost' => 12.5, 'net_cost' => 9.75, 'is_active' => true, 'quantity_on_hand' => 0,
            'supplier_id' => Supplier::firstOrCreate(['name' => 'Test Supplier'])->id]);
    }

    public function test_only_a_valid_token_of_an_active_account_gets_in(): void
    {
        $this->rpc(null, 'tools/list')->assertUnauthorized();
        $this->rpc('fdmcp_wrong', 'tools/list')->assertUnauthorized();

        $user = $this->userWith(['inventory.view']);
        [$row, $token] = McpToken::issue($user, 'Test', 30);
        $this->rpc($token, 'tools/list')->assertOk();
        $this->assertNotNull($row->fresh()->last_used_at);
        $this->assertNotSame($token, $row->token_hash);

        foreach ([['is_active' => false], ['is_disabled' => true], ['must_change_password' => true]] as $change) {
            $user->update($change);
            $this->rpc($token, 'tools/list')->assertUnauthorized();
            $user->update(['is_active' => true, 'is_disabled' => false, 'must_change_password' => false]);
        }
        $this->rpc($token, 'tools/list')->assertOk();

        $row->update(['expires_at' => now()->subMinute()]);
        $this->rpc($token, 'tools/list')->assertUnauthorized();
    }

    public function test_changing_the_password_ends_the_token_but_other_edits_do_not(): void
    {
        $user = $this->userWith(['inventory.view']);
        $token = $this->token($user);

        $user->update(['first_name' => 'New']);
        $this->rpc($token, 'tools/list')->assertOk();
        $user->update(['password' => 'a-new-password']);
        $this->rpc($token, 'tools/list')->assertUnauthorized();
    }

    public function test_the_token_does_not_work_on_the_rest_api(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $headers = ['Authorization' => 'Bearer '.$this->token($admin)];

        $this->getJson('/api/v1/products', $headers)->assertUnauthorized();
        $this->postJson('/api/v1/products', ['sku' => 'X'], $headers)->assertUnauthorized();
    }

    public function test_tools_follow_permissions_and_are_marked_read_only(): void
    {
        $names = fn (User $u) => array_column($this->rpc($this->token($u), 'tools/list')->json('result.tools'), 'name');

        $this->assertSame(['search_products', 'get_product'], $names($this->userWith(['inventory.view'])));
        $this->assertSame(['get_job'], $names($this->userWith(['jobs.view'])));
        $this->assertSame([], $names($this->userWith([])));

        // Hidden means refused too, not only unlisted.
        $this->rpc($this->token($this->userWith(['jobs.view'])), 'tools/call', ['name' => 'search_products', 'arguments' => ['query' => 'P1135']])
            ->assertJsonPath('error.code', -32602);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        foreach ($this->rpc($this->token($admin), 'tools/list')->json('result.tools') as $tool) {
            $this->assertTrue($tool['annotations']['readOnlyHint'], $tool['name']);
        }
        foreach ((new \ReflectionClass(ForgeDeskServer::class))->getDefaultProperties()['tools'] as $class) {
            $this->assertTrue(is_subclass_of($class, ReadOnlyTool::class), $class);
        }
    }

    public function test_product_stock_bins_and_jobs(): void
    {
        $product = $this->product();
        $bin = StorageLocation::create(['name' => 'Rack A1', 'code' => 'A1', 'type' => 'bin']);
        InventoryLocation::create(['product_id' => $product->id, 'storage_location_id' => $bin->id, 'quantity' => 10, 'is_primary' => true]);
        $product->fresh()->recalculateQuantitiesFromLocations();
        $job = BusinessJob::create(['job_number' => '4001', 'job_name' => 'Library', 'status' => 'active']);
        $reservation = JobReservation::create(['business_job_id' => $job->id, 'job_number' => '4001', 'job_name' => 'Library', 'requested_by' => 'Sam', 'status' => 'active']);
        JobReservationItem::create(['reservation_id' => $reservation->id, 'product_id' => $product->id, 'requested_qty' => 6, 'committed_qty' => 4, 'consumed_qty' => 0]);

        $user = $this->userWith(['inventory.view', 'jobs.view', 'pricing.view']);
        [$failed, $found] = $this->ask($user, 'search_products', ['query' => 'p1135 head']);
        $this->assertFalse($failed);
        $this->assertSame(1, $found['total_matches']);
        $row = $found['products'][0];
        $this->assertEquals([10, 4, 6, 9.75], [$row['on_hand'], $row['committed'], $row['available'], $row['net_cost']]);
        $this->assertSame($product->fresh()->quantity_available, $row['available']);

        [, $detail] = $this->ask($user, 'get_product', ['sku' => 'p1135-bl']);
        $this->assertEquals(['location' => 'Rack A1', 'quantity' => 10, 'is_primary' => true, 'boxed' => false], $detail['bins'][0]);
        $this->assertSame('4001', $detail['open_reservations'][0]['job_number']);

        [, $found] = $this->ask($user, 'get_job', ['job' => '4001']);
        $this->assertSame('Library', $found['job_name']);
        $this->assertSame(1, $found['short_items_total']);
        $this->assertSame('P1135-BL', $found['short_items'][0]['sku']);
    }

    public function test_prices_and_sections_need_their_own_permission(): void
    {
        $this->product();
        BusinessJob::create(['job_number' => '4001', 'job_name' => 'Library', 'status' => 'active']);

        [, $found] = $this->ask($this->userWith(['inventory.view']), 'search_products', ['query' => 'P1135']);
        $this->assertSame('P1135-BL', $found['products'][0]['sku']);
        $this->assertArrayNotHasKey('unit_cost', $found['products'][0]);
        $this->assertArrayNotHasKey('net_cost', $found['products'][0]);

        [, $detail] = $this->ask($this->userWith(['inventory.view']), 'get_product', ['sku' => 'P1135-BL']);
        $this->assertArrayNotHasKey('net_cost', $detail);
        $this->assertArrayNotHasKey('open_reservations', $detail);

        [, $job] = $this->ask($this->userWith(['jobs.view']), 'get_job', ['job' => '4001']);
        $this->assertArrayNotHasKey('work_orders', $job);
        $this->assertArrayNotHasKey('shipments', $job);
        [, $job] = $this->ask($this->userWith(['jobs.view', 'fabrication.work-orders.view', 'shipments.view']), 'get_job', ['job' => '4001']);
        $this->assertSame([], $job['work_orders']);
        $this->assertSame([], $job['shipments']);
    }

    public function test_job_search_lists_several_and_explains_none(): void
    {
        BusinessJob::create(['job_number' => '4001', 'job_name' => 'Library east', 'status' => 'active']);
        BusinessJob::create(['job_number' => '4002', 'job_name' => 'Library west', 'status' => 'active']);
        $user = $this->userWith(['jobs.view']);

        [, $found] = $this->ask($user, 'get_job', ['job' => 'library']);
        $this->assertSame(2, $found['total_matches']);
        [, $found] = $this->ask($user, 'get_job', ['job' => 'library west']);
        $this->assertSame('4002', $found['job_number']);
        $this->assertStringContainsString('No job is numbered', $found['match_note']);
        [, $found] = $this->ask($user, 'get_job', ['job' => '4002']);
        $this->assertArrayNotHasKey('match_note', $found);
        [$failed, $message] = $this->ask($user, 'get_job', ['job' => 'hospital']);
        $this->assertTrue($failed);
        $this->assertStringContainsString('No job matches', $message);
    }

    public function test_sku_matches_come_before_other_matches(): void
    {
        $this->product(['sku' => 'A100', 'description' => 'Clip for P1135']);
        $this->product();

        [, $found] = $this->ask($this->userWith(['inventory.view']), 'search_products', ['query' => 'P1135']);
        $this->assertSame(['P1135-BL', 'A100'], array_column($found['products'], 'sku'));
    }

    public function test_limits_and_bad_arguments(): void
    {
        foreach (range(1, 3) as $n) {
            $this->product(['sku' => "P1135-{$n}"]);
        }
        $user = $this->userWith(['inventory.view']);

        [, $found] = $this->ask($user, 'search_products', ['query' => 'P1135', 'limit' => 2]);
        $this->assertSame([3, 2], [$found['total_matches'], $found['returned']]);
        $this->assertTrue($this->ask($user, 'search_products', ['query' => 'P1135', 'limit' => 500])[0]);
        $this->assertTrue($this->ask($user, 'search_products', [])[0]);
    }

    public function test_command_issues_lists_and_revokes(): void
    {
        $user = $this->userWith(['inventory.view'], ['email' => 'pat@example.com']);
        $this->artisan('mcp:tokens', ['email' => 'nobody@example.com'])->assertFailed();
        $this->artisan('mcp:tokens', ['email' => 'pat@example.com'])->expectsOutputToContain(McpToken::PREFIX)->assertSuccessful();
        $token = McpToken::sole();
        $this->assertSame($user->id, $token->user_id);
        $this->artisan('mcp:tokens')->expectsOutputToContain('pat@example.com')->assertSuccessful();
        $this->artisan('mcp:tokens', ['--revoke' => $token->id])->assertSuccessful();
        $this->assertSame(0, McpToken::count());
    }
}
