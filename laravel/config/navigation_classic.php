<?php

/*
 * CLASSIC (original) navigation, kept verbatim for users who choose "Original" under
 * Customize -> Menu organization. config/navigation.php is the current structure.
 * Do not reorganize this file; it exists so the old muscle memory keeps working.
 *
 * Primary navigation, rendered twice by partials/nav-menu.blade.php: once in the
 * top navbar and once in the sidebar (Tabler shows one based on the user's
 * `navbar-position` preference).
 *
 * Section keys
 *   label       Visible title.
 *   icon        Tabler icon name (webfont class `ti ti-<icon>`).
 *   href        Leaf section (no dropdown).
 *   active      Request::is() patterns that mark the section active.
 *   items       Dropdown entries (below).
 *
 * Item keys
 *   divider     true => a separator, nothing else.
 *   label, href
 *   active      Request::is() patterns that mark just this item active.
 *   target      e.g. _blank (adds rel=noopener; with `external` an icon is shown).
 *   badge       [text, css classes].
 *   admin_only  Rendered only for admin users.
 */
return [
    [
        'label' => 'Dashboard', 'icon' => 'home',
        'href' => '/', 'active' => ['/'],
    ],
    [
        'label' => 'Inventory', 'icon' => 'package',
        'active' => ['inventory/*', 'low-stock', 'critical-stock', 'transactions', 'categories', 'suppliers'],
        'items' => [
            ['label' => 'All Products', 'href' => '/inventory/products', 'active' => ['inventory/products']],
            ['label' => 'Low Stock', 'href' => '/low-stock'],
            ['label' => 'Critical Stock', 'href' => '/critical-stock'],
            ['divider' => true],
            ['label' => 'Transaction History', 'href' => '/transactions'],
            ['label' => 'Categories', 'href' => '/categories'],
            ['label' => 'Suppliers', 'href' => '/suppliers'],
        ],
    ],
    [
        'label' => 'Operations', 'icon' => 'building-factory-2',
        'active' => ['purchase-orders', 'cycle-counting', 'operations/*'],
        'items' => [
            ['label' => 'Replenishment', 'href' => '/operations/replenishment', 'active' => ['operations/replenishment']],
            ['label' => 'Purchase Orders', 'href' => '/purchase-orders'],
            ['divider' => true],
            ['label' => 'Cycle Counting', 'href' => '/cycle-counting'],
            ['label' => 'Storage Locations', 'href' => '/storage-locations'],
            ['label' => 'Box Labels', 'href' => '/box-labels', 'active' => ['box-labels', 'box-labels/*']],
        ],
    ],
    [
        'label' => 'Fulfillment', 'icon' => 'truck-delivery',
        'active' => ['fulfillment*'],
        'items' => [
            ['label' => 'Jobs Dashboard', 'href' => '/jobs'],
            ['divider' => true],
            ['label' => 'Material Check', 'href' => '/fulfillment/material-check'],
            ['label' => 'Reservations Dashboard', 'href' => '/fulfillment/job-reservations'],
        ],
    ],
    [
        'label' => 'Configurator', 'icon' => 'adjustments-horizontal',
        'active' => ['config*'],
        'items' => [
            ['label' => 'Entry Builder', 'href' => '/config', 'active' => ['config']],
            ['label' => 'Fabrication Package', 'href' => '/config/package', 'active' => ['config/package']],
            ['label' => 'Door Labels', 'href' => '/config/labels', 'active' => ['config/labels']],
            ['divider' => true],
            ['label' => 'Configurator Admin', 'href' => '/config/admin', 'active' => ['config/admin']],
        ],
    ],
    [
        'label' => 'Reports', 'icon' => 'chart-bar',
        'href' => '/reports', 'active' => ['reports'],
    ],
    [
        'label' => 'Shipments', 'icon' => 'package',
        'active' => ['shipments*'],
        'items' => [
            ['label' => 'Shipping Queue', 'href' => '/shipments/queue', 'active' => ['shipments/queue']],
            ['label' => 'Shipments', 'href' => '/shipments', 'active' => ['shipments']],
            ['label' => 'Types & Checklists', 'href' => '/shipments#types'],
        ],
    ],
    [
        'label' => 'Field & Fleet', 'icon' => 'truck',
        'active' => ['fleet*'],
        'items' => [
            ['label' => 'Fleet Overview', 'href' => '/fleet', 'active' => ['fleet']],
            ['label' => 'Assets', 'href' => '/fleet#assets'],
            ['label' => 'Work Orders', 'href' => '/fleet#work-orders'],
            ['label' => 'Field Inbox', 'href' => '/fleet#inbox'],
        ],
    ],
    [
        'label' => 'Maintenance', 'icon' => 'tool',
        'active' => ['maintenance*'],
        'items' => [
            ['label' => 'Maintenance Hub', 'href' => '/maintenance'],
            ['label' => 'Machines', 'href' => '/maintenance#tab-machines'],
            ['label' => 'Tasks', 'href' => '/maintenance#tab-tasks'],
            ['label' => 'Service Log', 'href' => '/maintenance#tab-records'],
            ['divider' => true],
            ['label' => 'Assets', 'href' => '/maintenance#tab-assets'],
        ],
    ],
    [
        'label' => 'Fabrication', 'icon' => 'hammer',
        'active' => ['fabrication*'],
        'items' => [
            ['label' => 'Work Orders', 'href' => '/fabrication/work-orders', 'active' => ['fabrication/work-orders']],
            ['label' => 'Work Queue', 'href' => '/fabrication/work-queue', 'active' => ['fabrication/work-queue']],
            ['label' => 'Programming Queue', 'href' => '/fabrication/programming-queue', 'active' => ['fabrication/programming-queue']],
            ['label' => 'Cut Lists', 'href' => '/fabrication/cut-lists', 'active' => ['fabrication/cut-lists']],
            ['label' => 'Quality Reports', 'href' => '/fabrication/quality', 'active' => ['fabrication/quality']],
            ['label' => 'Shop Floor Display', 'href' => '/shop', 'target' => '_blank', 'external' => true],
            ['label' => 'Cut Flow', 'href' => '/cut-station', 'target' => '_blank', 'external' => true, 'admin_only' => true],
        ],
    ],
    [
        'label' => 'Admin', 'icon' => 'settings',
        'href' => '/admin', 'active' => ['admin*'], 'current' => ['admin'],
    ],    [
        'label' => 'Development', 'icon' => 'bug', 'admin_only' => true,
        'href' => '/development', 'active' => ['development'],
    ],
];
