<?php

/*
 * Primary navigation, rendered twice by partials/nav-menu.blade.php: once in the
 * top navbar and once in the sidebar (Tabler shows one based on the user's
 * `navbar-position` preference).
 *
 * What each person sees is decided by config/pages.php: a link appears only if its page is usable, a section
 * only if it has such a link, and a heading only if something is left under it.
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
 *   header      a group heading ('Catalog', 'Stock', ...), nothing else.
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
        // Stock and purchasing. Purchasing + stock control used to live under "Operations".
        'label' => 'Inventory', 'icon' => 'package',
        'active' => ['inventory/*', 'low-stock', 'critical-stock', 'transactions', 'categories', 'suppliers',
            'purchase-orders', 'cycle-counting', 'storage-locations', 'box-labels*', 'operations/*'],
        'items' => [
            ['header' => 'Catalog'],
            ['label' => 'All Products', 'href' => '/inventory/products', 'active' => ['inventory/products']],
            ['label' => 'Categories', 'href' => '/categories'],
            ['label' => 'Suppliers', 'href' => '/suppliers'],
            ['header' => 'Stock'],
            ['label' => 'Low Stock', 'href' => '/low-stock'],
            ['label' => 'Critical Stock', 'href' => '/critical-stock'],
            ['label' => 'Cycle Counting', 'href' => '/cycle-counting'],
            ['label' => 'Storage Locations', 'href' => '/storage-locations'],
            ['label' => 'Box Labels', 'href' => '/box-labels', 'active' => ['box-labels', 'box-labels/*']],
            ['header' => 'Activity'],
            ['label' => 'Transaction History', 'href' => '/transactions'],
            ['header' => 'Purchasing'],
            ['label' => 'Replenishment', 'href' => '/operations/replenishment', 'active' => ['operations/replenishment']],
            ['label' => 'Purchase Orders', 'href' => '/purchase-orders'],
        ],
    ],
    [
        'label' => 'Jobs', 'icon' => 'truck-delivery',
        'active' => ['jobs', 'fulfillment*'],
        'items' => [
            ['label' => 'Jobs Dashboard', 'href' => '/jobs', 'active' => ['jobs']],
            ['divider' => true],
            ['label' => 'Material Check', 'href' => '/fulfillment/material-check'],
            ['label' => 'Reservations Dashboard', 'href' => '/fulfillment/job-reservations'],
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
            ['label' => 'Documents', 'href' => '/fabrication/documents', 'active' => ['fabrication/documents']],
            ['header' => 'Displays'],
            ['label' => 'Shop Floor Display', 'href' => '/shop', 'target' => '_blank', 'external' => true],
            ['label' => 'Cut Flow', 'href' => '/cut-station', 'target' => '_blank', 'external' => true, 'admin_only' => true],
        ],
    ],
    [
        'label' => 'Quality', 'icon' => 'certificate',
        'href' => '/fabrication/quality', 'active' => ['fabrication/quality'],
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
        'label' => 'Reports', 'icon' => 'chart-bar',
        'href' => '/reports', 'active' => ['reports'],
    ],
    [
        'label' => 'Admin', 'icon' => 'settings',
        'href' => '/admin', 'active' => ['admin'], 'current' => ['admin'],
    ],    [
        'label' => 'Development', 'icon' => 'bug', 'admin_only' => true,
        'href' => '/development', 'active' => ['development'],
    ],
];
