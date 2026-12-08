<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The menu's structure. Who sees what is covered by PageAccessTest. */
class NavigationConfigTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<int, array{section: array, item: array}> */
    private function items(): array
    {
        $out = [];
        foreach (config('navigation') as $section) {
            foreach ($section['items'] ?? [] as $item) {
                if (empty($item['divider']) && empty($item['header'])) {
                    $out[] = ['section' => $section, 'item' => $item];
                }
            }
        }

        return $out;
    }

    public function test_pages_that_used_to_be_url_only_or_buried_are_in_the_menu(): void
    {
        $hrefs = collect(config('navigation'))
            ->flatMap(fn ($s) => array_merge([$s['href'] ?? null], array_column($s['items'] ?? [], 'href')))
            ->filter()->all();

        foreach (['/fabrication/documents', '/fabrication/quality', '/inventory/products', '/reports', '/admin'] as $page) {
            $this->assertContains($page, $hrefs, "{$page} should be reachable from the nav");
        }
    }

    public function test_the_operations_section_is_gone_and_groups_render_as_headings(): void
    {
        $labels = array_column(config('navigation'), 'label');
        $this->assertNotContains('Operations', $labels);
        $this->assertSame(['Dashboard', 'Inventory', 'Jobs', 'Fabrication', 'Quality', 'Configurator', 'Shipments', 'Field & Fleet', 'Maintenance', 'Reports', 'Admin', 'Development'], $labels);

        $html = $this->actingAs(User::factory()->make(['role' => 'admin']))->get('/')->assertOk()->getContent();
        foreach (['Catalog', 'Stock', 'Activity', 'Purchasing', 'Displays'] as $heading) {
            $this->assertStringContainsString('<h6 class="dropdown-header">'.$heading.'</h6>', $html);
        }
        $this->assertStringContainsString('href="/fabrication/documents"', $html);
    }

    public function test_every_active_pattern_in_the_menu_matches_a_real_page(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->all();
        foreach ($this->items() as ['item' => $item]) {
            $href = parse_url($item['href'], PHP_URL_PATH);
            if (str_starts_with((string) $item['href'], 'http')) {
                continue;
            }
            $this->assertContains(ltrim($href, '/'), array_map(fn ($u) => ltrim($u, '/'), $routes) + [''], "{$item['label']} links to {$href}, which is not a route");
        }
    }

    /** The "Original" menu option must keep the pre-reorganization structure exactly. */
    public function test_the_original_menu_is_preserved_as_an_option(): void
    {
        $classic = config('navigation_classic');

        $this->assertSame(
            ['Dashboard', 'Inventory', 'Operations', 'Fulfillment', 'Configurator', 'Reports', 'Shipments', 'Field & Fleet', 'Maintenance', 'Fabrication', 'Admin', 'Development'],
            array_column($classic, 'label')
        );
        $byLabel = collect($classic)->keyBy('label');
        $this->assertSame(['Replenishment', 'Purchase Orders', 'Cycle Counting', 'Storage Locations', 'Box Labels'],
            array_values(array_filter(array_column($byLabel['Operations']['items'], 'label'))));
        $this->assertSame('/inventory/products', $byLabel['Inventory']['items'][0]['href']);
        // Original really was original: no group headings.
        foreach ($classic as $section) {
            foreach ($section['items'] ?? [] as $item) {
                $this->assertArrayNotHasKey('header', $item);
            }
        }
    }

    public function test_the_customize_panel_offers_the_menu_organization_choice(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('name="nav-menu" value="classic"', $html);
        $this->assertStringContainsString('name="nav-menu" value="default"', $html);
        $this->assertStringContainsString('html[data-bs-nav-menu=classic] [data-nav-set=new]', $html);
        $this->assertStringContainsString("localStorage.getItem('tabler-nav-menu')", $html);
    }

    public function test_renamed_links_use_their_new_names_in_both_menus(): void
    {
        foreach (['navigation', 'navigation_classic'] as $configKey) {
            $labels = collect(config($configKey))->flatMap(fn ($s) => array_column($s['items'] ?? [], 'label'))->all();
            foreach (['Entry Builder', 'Cut Flow'] as $name) {
                $this->assertContains($name, $labels, "{$name} missing from {$configKey}");
            }
            foreach (['Frame Builder', 'Cut Station'] as $old) {
                $this->assertNotContains($old, $labels, "{$old} should have been renamed in {$configKey}");
            }
        }

        $this->get('/config')->assertOk()->assertSee('<h1 class="page-title">Entry Builder</h1>', false);
    }
}
