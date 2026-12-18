<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\Navigation;
use App\Support\PageAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** If you can't use it, you don't see it: menus and typed addresses follow config/pages.php. */
class PageAccessTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $permissions, string $role = 'tester'): User
    {
        Role::firstOrCreate(['name' => $role], ['display_name' => $role])->syncPermissions($permissions);

        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    /** @return list<string> */
    private function links(?User $user, string $config = 'navigation'): array
    {
        return collect(Navigation::for($user, config($config)))
            ->flatMap(fn ($s) => isset($s['items']) ? array_column($s['items'], 'href') : [$s['href']])->values()->all();
    }

    public function test_every_web_page_has_a_rule_or_is_listed_as_open(): void
    {
        $unlisted = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods(), true) && in_array('web', $r->gatherMiddleware(), true))
            ->map(fn ($r) => preg_replace('/\{[^}]+\}/', 'x', $r->uri()))
            ->reject(fn ($uri) => PageAccess::rule($uri) !== null || Str::is(config('pages.open'), $uri))
            ->values()->all();

        $this->assertSame([], $unlisted, 'add these to config/pages.php');
    }

    public function test_every_menu_link_has_a_rule_unless_it_is_admin_only(): void
    {
        foreach (['navigation', 'navigation_classic'] as $config) {
            foreach (config($config) as $section) {
                foreach ($section['items'] ?? [$section] as $link) {
                    if (isset($link['href']) && empty($link['admin_only'])) {
                        $this->assertNotNull(PageAccess::rule($link['href']), "{$link['href']} would show to everyone");
                    }
                }
            }
        }
    }

    public function test_menu_shows_only_usable_pages_without_empty_sections_or_headings(): void
    {
        $user = $this->user(['inventory.view']);

        $this->assertSame(['/', '/inventory/products', '/categories', '/suppliers', '/low-stock', '/critical-stock',
            '/storage-locations', '/box-labels', '/transactions'], $this->links($user));

        $sections = Navigation::for($user, config('navigation'));
        $this->assertSame(['Dashboard', 'Inventory'], array_column($sections, 'label'));
        $headings = array_values(array_filter(array_column($sections[1]['items'], 'header')));
        $this->assertSame(['Catalog', 'Stock', 'Activity'], $headings, 'nothing under Purchasing, so no heading');

        $this->assertSame([], $this->links(null));
        $this->assertNotContains('/storage-locations', $this->links($this->user([], 'nothing'), 'navigation_classic'));

        $html = $this->actingAs($user)->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('href="/purchase-orders"', $html);
        $this->assertStringNotContainsString('href="/maintenance"', $html);
    }

    public function test_typed_address_of_an_unusable_page_is_not_found(): void
    {
        $this->actingAs($this->user(['inventory.view', 'reports.view', 'fleet.view']));

        foreach (['/inventory/products', '/reports', '/reports/lowStock', '/fleet', '/status'] as $page) {
            $this->get($page)->assertOk();
        }
        foreach (['/purchase-orders', '/admin', '/development', '/config/admin', '/config/admin/series/1', '/shipments/queue',
            '/shipments/5', '/reports/sofSavings', '/reports/shippingSummary', '/fabrication/work-orders'] as $page) {
            $this->get($page)->assertNotFound();
        }
    }

    public function test_kiosk_stays_reachable_but_its_link_follows_access(): void
    {
        $user = $this->user(['inventory.view']);
        $this->assertNotContains('/shop', $this->links($user));
        $this->actingAs($user)->get('/shop')->assertOk();

        $this->assertContains('/shop', $this->links($this->user(['fabrication.work-orders.view'], 'shop_viewer')));
    }

    public function test_signed_out_visitors_still_get_the_sign_in_shell(): void
    {
        $this->get('/purchase-orders')->assertOk()->assertDontSee('href="/purchase-orders"', false);
    }

    public function test_admin_opens_for_something_to_manage_and_offers_only_those_tabs(): void
    {
        // View Settings alone (Office Staff) doesn't open it.
        $this->actingAs($this->user(['settings.view', 'inventory.view'], 'office'))->get('/admin')->assertNotFound();

        $html = $this->actingAs($this->user(['calendar.manage'], 'planner'))->get('/admin')->assertOk()->getContent();
        preg_match_all('/<a href="#tab-([a-z-]+)" class="list-group-item/', $html, $offered);
        $this->assertSame(['calendar'], $offered[1]);

        $html = $this->actingAs($this->user([], 'admin'))->get('/admin')->assertOk()->getContent();
        $this->assertSame(8, preg_match_all('/<a href="#tab-[a-z-]+" class="list-group-item/', $html));
    }

    public function test_work_order_edit_is_split_and_menu_permissions_are_gone(): void
    {
        $holders = fn (string $p) => \App\Models\Permission::where('name', $p)->firstOrFail()->roles()->withTrashed()->pluck('name')->sort()->values()->all();
        $editors = $holders('fabrication.work-orders.edit');
        $this->assertNotSame([], $editors);
        $this->assertSame($editors, $holders('fabrication.cut-lists.edit'));
        $this->assertSame($editors, $holders('fabrication.shop-setup.manage'));
        $this->assertSame(0, \App\Models\Permission::where('name', 'like', 'nav.%')->count());
    }

    public function test_each_part_of_the_split_gates_only_its_own_area(): void
    {
        $this->actingAs($this->user(['fabrication.work-orders.view', 'fabrication.cut-lists.edit']));
        $this->assertNotSame(403, $this->postJson('/api/v1/cut-lists', [])->status());
        $this->postJson('/api/v1/elevation-types', [])->assertForbidden();
        $this->postJson('/api/v1/work-orders/reorder', [])->assertForbidden();
    }
}
