<?php

/*
 * Which pages a signed-in user can use. This one list decides both the menu (a link only appears if its page is
 * usable) and typed addresses (EnforcePageAccess answers "not found" otherwise), so people don't learn of what
 * they can't open. The API enforces its own permissions; this doesn't replace them.
 *
 * key: path without the leading slash, `*` wildcards allowed; a `#tab` key covers a menu link to one tab.
 * rule: ['all' => [...]] needs every permission, ['any' => [...]] at least one, 'admin' the admin role,
 *       'signed-in' any account. `menu_only` hides the link but leaves the address open (shared kiosk screens
 *       that work without a ForgeDesk login).
 *
 * Every web page needs an entry here or in `open` (PageAccessTest checks).
 */
$all = fn (string ...$permissions) => ['all' => $permissions];

return [
    'rules' => [
        '/' => 'signed-in',
        'status' => 'signed-in',

        'inventory/products' => $all('inventory.view'),
        'categories' => $all('inventory.view'),
        'suppliers' => $all('inventory.view'),
        'low-stock' => $all('inventory.view'),
        'critical-stock' => $all('inventory.view'),
        'storage-locations' => $all('inventory.view'),
        'box-labels' => $all('inventory.view'),
        'box-labels/*' => $all('inventory.view'),
        'transactions' => $all('inventory.view'),
        'cycle-counting' => $all('cycle-count.view'),
        'purchase-orders' => $all('orders.view'),
        // Builds purchase orders, with prices.
        'operations/replenishment' => $all('inventory.view', 'orders.create', 'pricing.view'),

        'jobs' => $all('jobs.view'),
        'fulfillment/material-check' => $all('jobs.view'),
        'fulfillment/job-reservations' => $all('reservations.dashboard.view'),

        'fabrication/work-orders' => $all('fabrication.work-orders.view'),
        'fabrication/work-queue' => $all('fabrication.work-orders.view'),
        'fabrication/programming-queue' => $all('fabrication.work-orders.view'),
        'fabrication/cut-lists' => $all('fabrication.work-orders.view'),
        'fabrication/documents' => $all('fabrication.view'),
        'fabrication/quality' => $all('quality.view'),
        'shop' => $all('fabrication.work-orders.view') + ['menu_only' => true],

        'config' => $all('configurator.view'),
        'config/classic' => $all('configurator.view'),
        'config/split' => $all('configurator.view'),
        'config/package' => $all('configurator.view'),
        'config/labels' => $all('configurator.view'),
        'config/admin' => $all('configurator.catalog.manage'),
        'config/admin-beta' => $all('configurator.catalog.manage'),
        'config/admin/series/*' => $all('configurator.catalog.manage'),

        'shipments#types' => $all('shipments.view', 'shipments.types.manage'),
        'shipments' => $all('shipments.view'),
        'shipments/*' => $all('shipments.view'),

        'fleet#inbox' => $all('fleet.view', 'fleet.manage'),
        'fleet' => $all('fleet.view'),
        'fleet/assets/*' => $all('fleet.view'),

        'maintenance' => $all('maintenance.view'),

        // A single report can need more than this: see config/reports.php.
        'reports' => $all('reports.view'),
        'reports/*' => $all('reports.view'),

        // Something to manage there, or users or roles to look at. View Settings alone isn't enough.
        'admin' => ['any' => ['users.view', 'roles.view', 'settings.edit', 'calendar.manage', 'pricing.import', 'fabrication.shop-setup.manage']],
        'development' => 'admin',
    ],

    // Reachable without these checks: sign-in screens and the kiosks, which have their own sign-in.
    'open' => ['login', 'password/reset', 'up', 'cut-station', 'cut-station/*', 'cut-record/*', 'storage/*', 'dev/*', 'livewire*', 'sanctum/*', 'field-direct/*'],
];
