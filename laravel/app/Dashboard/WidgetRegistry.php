<?php

namespace App\Dashboard;

use App\Models\CompanySetting;
use App\Models\User;

/**
 * Catalog of dashboard widgets ("modules") a user can place on their
 * dashboard, plus layout resolution (user layout -> company default ->
 * built-in default) filtered to what the user is allowed to see.
 *
 * Every widget names the permission(s) required to see it AND to call its
 * data endpoint; the endpoint's route must carry the matching `permission:`
 * middleware, since hiding a widget in the UI is not access control.
 *
 * Widget `type`s understood by public/js/dashboard-widgets.js:
 *   stat  — one number: `field` read from the `endpoint` JSON, optional `link`.
 *   list  — `endpoint` returns {items:[{label, sub, meta, meta_class, link}]}.
 *   table — `endpoint` returns {columns:[{key,label,align?}], rows:[{link, cells}], total};
 *           a cell is a string or {text, class} (rendered as a badge).
 *   Every widget may declare `settings_schema` (fields: key, label, type select|multiselect|toggle,
 *   options, default, show_if); values are saved in the layout, sent to the data endpoint as query
 *   params, and validated server-side by sanitizeSettings()/resolveSettings().
 *   weekgrid — `endpoint` returns {days:[{key,label,today}], users:[{name, bars:[{text, kind, start, sq, end, eq}]}], link}:
 *           a user-by-day grid of schedule bars in quarter-days (kind: job|assist|note).
 *   chart — Chart.js chart named by `chart`; the renderer in the JS knows each
 *           chart's endpoint shape.
 */
class WidgetRegistry
{
    public const LAYOUT_VERSION = 1;

    public const GRID_COLUMNS = 12;

    /** @return array<string, array<string, mixed>> keyed by widget key */
    public static function all(): array
    {
        $stat = fn (string $key, string $title, string $description, string $icon, string $field, string $link, string $suffix = '', array $schema = []) => [
            'key' => $key, 'title' => $title, 'description' => $description, 'icon' => $icon,
            'type' => 'stat', 'field' => $field, 'link' => $link, 'suffix' => $suffix, 'settings_schema' => $schema,
            'default_size' => ['w' => 2, 'h' => 2], 'min_size' => ['w' => 2, 'h' => 2],
            'refresh_seconds' => 120,
        ];
        $chart = fn (string $key, string $title, string $description, string $icon, string $chart, array $schema = []) => [
            'key' => $key, 'title' => $title, 'description' => $description, 'icon' => $icon,
            'type' => 'chart', 'chart' => $chart, 'settings_schema' => $schema,
            'default_size' => ['w' => 6, 'h' => 5], 'min_size' => ['w' => 3, 'h' => 3],
            'refresh_seconds' => 600,
        ];
        $table = fn (string $key, string $title, string $description, string $icon, array $schema = []) => [
            'key' => $key, 'title' => $title, 'description' => $description, 'icon' => $icon,
            'type' => 'table', 'settings_schema' => $schema,
            'default_size' => ['w' => 8, 'h' => 6], 'min_size' => ['w' => 4, 'h' => 3],
            'refresh_seconds' => 120,
        ];
        // Handled in the browser (fitHeight in dashboard-widgets.js).
        $autoHeight = ['key' => 'auto_height', 'label' => 'Auto-size height to fit all rows', 'type' => 'toggle', 'default' => false];
        $limit = fn (int $default, array $options = [5, 8, 10, 15]) => [
            'key' => 'limit', 'label' => 'Rows to show', 'type' => 'select',
            'options' => array_combine($options, array_map('strval', $options)), 'default' => $default,
        ];
        $list = fn (string $key, string $title, string $description, string $icon, int $rows = 8, array $more = []) => [
            'key' => $key, 'title' => $title, 'description' => $description, 'icon' => $icon,
            'type' => 'list', 'settings_schema' => array_merge([$limit($rows)], $more),
            'default_size' => ['w' => 4, 'h' => 5], 'min_size' => ['w' => 2, 'h' => 2],
            'refresh_seconds' => 120,
        ];

        $groups = [
            ['Inventory', ['inventory.view'], '/dashboard/stats', [
                $stat('inventory_skus', 'SKUs Tracked', 'Active products in inventory.', 'ti-box', 'skus_tracked', '/inventory/products'),
                $stat('inventory_on_hand', 'Units On Hand', 'Total units across all locations.', 'ti-packages', 'units_on_hand', '/inventory/products'),
                $stat('inventory_available', 'Units Available', 'On hand minus units committed to jobs.', 'ti-circle-check', 'units_available', '/inventory/products'),
                $stat('inventory_low_stock', 'Low Stock Alerts', 'Products at or below their low/critical thresholds.', 'ti-alert-triangle', 'low_stock_alerts', '/low-stock'),
                $stat('inventory_critical', 'Critical Stock', 'Products at critical stock level.', 'ti-alert-octagon', 'critical_count', '/critical-stock'),
            ]],
            ['Work Orders', ['fabrication.work-orders.view'], '/dashboard/widgets/work-orders', [
                $stat('wo_open', 'Open Work Orders', 'Active and on-hold work orders.', 'ti-clipboard-list', 'open', '/fabrication/work-orders'),
                $stat('wo_overdue', 'Overdue Work Orders', 'Open work orders past their due date.', 'ti-clock-exclamation', 'overdue_count', '/fabrication/work-orders'),
                $stat('wo_due_week', 'Due This Week', 'Open work orders due within 7 days.', 'ti-calendar-due', 'due_this_week', '/fabrication/work-orders'),
                $stat('wo_on_hold', 'On Hold', 'Work orders currently on hold.', 'ti-player-pause', 'on_hold_count', '/fabrication/work-orders'),
            ]],
            ['Work Orders', ['fabrication.work-orders.view'], '/dashboard/widgets/work-orders/backlog-hours', [
                $stat('wo_backlog_hours', 'Backlog Hours', 'Estimated shop hours left on open work orders. Pick which figures to show; several appear side by side on one card.', 'ti-hourglass', 'total', '/fabrication/work-orders', ' h', [
                    ['key' => 'metrics', 'label' => 'Hours to show', 'type' => 'multiselect', 'default' => ['total'],
                        'options' => [
                            'total' => 'All open work orders',
                            'active' => 'Active',
                            'pending' => 'Pending',
                            'on_hold' => 'On hold',
                            'overdue' => 'Overdue',
                            'due_week' => 'Due within 7 days',
                            'no_due_date' => 'No due date',
                        ]],
                ]),
            ]],
            ['Work Orders', ['fabrication.work-orders.view'], '/dashboard/widgets/work-orders/due', [
                $list('wo_due_list', 'Work Orders Due Soon', 'Open work orders with the earliest due dates, overdue first.', 'ti-list-details'),
            ]],
            ['Work Orders', ['fabrication.work-orders.view'], '/dashboard/widgets/work-orders/table', [
                $table('wo_table', 'Work Order Table', 'Open work orders in priority order. Columns follow your Work Orders page by default.', 'ti-table', [
                    ['key' => 'scope', 'label' => 'Show', 'type' => 'select', 'default' => 'open',
                        'options' => ['open' => 'Pending, active and on hold', 'pending' => 'Pending only', 'active' => 'Active only', 'on_hold' => 'On hold only']],
                    $limit(25, [10, 25, 50]),
                    ['key' => 'columns_mode', 'label' => 'Columns', 'type' => 'select', 'default' => 'mine',
                        'options' => ['mine' => 'Same as my Work Orders page', 'custom' => 'Choose columns for this widget']],
                    ['key' => 'columns', 'label' => 'Visible columns', 'type' => 'multiselect', 'default' => [],
                        'options' => WorkOrderColumns::options(), 'show_if' => ['columns_mode' => 'custom']],
                    $autoHeight,
                ]),
            ]],
            ['Work Orders', ['fabrication.work-orders.view'], '/dashboard/widgets/work-orders/schedule', [
                ['key' => 'wo_week_schedule', 'title' => 'Work Queue: This Week', 'description' => 'Fab users down the side, job names in each day of the current work week (Mon-Fri), from the work queue schedule.', 'icon' => 'ti-calendar-week',
                    'type' => 'weekgrid', 'settings_schema' => [$autoHeight],
                    'default_size' => ['w' => 8, 'h' => 6], 'min_size' => ['w' => 5, 'h' => 3], 'refresh_seconds' => 300],
            ]],
            ['Work Orders', ['fabrication.work-orders.view'], '/dashboard/widgets/work-orders/stages', [
                $chart('wo_stage_wip', 'Work in Progress by Stage', 'Open pending and in-progress stages, grouped by stage name.', 'ti-chart-bar', 'stage_wip'),
            ]],
            ['Work Orders', ['fabrication.work-orders.view'], '/dashboard/widgets/programming-queue', [
                $stat('programming_queue', 'Programming Queue', 'CNC programming steps. Pick which figures to show; several appear side by side on one card.', 'ti-code', 'total', '/fabrication/programming-queue', '', [
                    ['key' => 'metrics', 'label' => 'Figures to show', 'type' => 'multiselect', 'default' => ['waiting', 'in_progress'],
                        'options' => [
                            'waiting' => 'Waiting (not started)',
                            'in_progress' => 'In progress',
                            'ready' => 'Ready to program (not blocked)',
                            'blocked' => 'Blocked / gated',
                            'overdue' => 'Past requested date',
                            'done_week' => 'Finished this week',
                            'hours' => 'Estimated hours remaining',
                            'unreleased' => 'Unreleased (draft configurations not yet on a work order)',
                        ]],
                    ['key' => 'scope', 'label' => 'Count', 'type' => 'select', 'default' => 'all',
                        'options' => ['all' => 'All programming steps', 'unassigned' => 'Only unassigned steps']],
                ]),
            ]],
            ['Maintenance', ['maintenance.view'], '/maintenance/dashboard', [
                $stat('maintenance_overdue', 'Overdue Maintenance', 'Active maintenance tasks past their due date.', 'ti-alarm', 'overdue_task_count', '/maintenance#tab-tasks'),
                $stat('maintenance_due_soon', 'Maintenance Due Soon', 'Active maintenance tasks coming due.', 'ti-calendar-time', 'due_soon_task_count', '/maintenance#tab-tasks'),
                $stat('maintenance_active_tasks', 'Active Maintenance Tasks', 'Recurring tasks currently scheduled.', 'ti-checklist', 'active_task_count', '/maintenance#tab-tasks'),
                $stat('maintenance_downtime', 'Machine Downtime', 'Total recorded downtime across machines, in hours.', 'ti-clock-pause', 'total_downtime_hours', '/maintenance#tab-machines', ' h'),
            ]],
            ['Maintenance', ['maintenance.view'], '/dashboard/widgets/maintenance/upcoming', [
                $list('maintenance_upcoming', 'Upcoming Maintenance', 'Overdue and soon-due maintenance tasks, earliest first.', 'ti-tool'),
            ]],
            ['Maintenance', ['maintenance.view'], '/dashboard/widgets/maintenance/recent', [
                $list('maintenance_recent', 'Recent Service Log', 'The latest maintenance records.', 'ti-history'),
            ]],
            ['Purchasing', ['orders.view'], '/dashboard/widgets/purchase-orders', [
                $stat('po_open', 'Open Purchase Orders', 'Submitted, approved and partially received orders.', 'ti-shopping-cart', 'open', '/purchase-orders'),
                $stat('po_awaiting_approval', 'POs Awaiting Approval', 'Submitted purchase orders not yet approved.', 'ti-checkbox', 'awaiting_approval', '/purchase-orders'),
                $stat('po_overdue', 'Overdue Purchase Orders', 'Open orders past their expected date.', 'ti-truck-off', 'overdue', '/purchase-orders'),
            ]],
            ['Purchasing', ['orders.view'], '/dashboard/widgets/purchase-orders/due', [
                $list('po_due_list', 'Purchase Orders Due', 'Open purchase orders by expected date, overdue first.', 'ti-package-import'),
            ]],
            ['Jobs', ['jobs.view'], '/dashboard/widgets/jobs', [
                $stat('jobs_active', 'Active Jobs', 'Jobs currently active.', 'ti-briefcase', 'active', '/jobs'),
                $stat('jobs_past_target', 'Jobs Past Target', 'Active or on-hold jobs past their target completion date.', 'ti-calendar-x', 'past_target', '/jobs'),
            ]],
            ['Jobs', ['jobs.view'], '/dashboard/widgets/jobs/due', [
                $list('jobs_due_list', 'Jobs by Target Date', 'Live jobs ordered by target completion, overdue first.', 'ti-timeline-event'),
            ]],
            ['Jobs', ['reservations.dashboard.view'], '/dashboard/widgets/reservations', [
                $stat('reservations_open', 'Open Reservations', 'Reservations not yet fulfilled or cancelled.', 'ti-lock', 'open', '/fulfillment/job-reservations'),
                $stat('reservations_overdue', 'Overdue Reservations', 'Open reservations past their needed-by date.', 'ti-lock-exclamation', 'overdue', '/fulfillment/job-reservations'),
            ]],
            ['Shipping', ['shipments.view'], '/dashboard/widgets/shipments', [
                $stat('shipments_open', 'Open Shipments', 'Draft, pre-checked and shipped (not yet delivered) shipments.', 'ti-truck-delivery', 'open', '/shipments'),
                $stat('shipments_today', 'Shipping Today', 'Shipments scheduled for today that have not left yet.', 'ti-calendar-event', 'scheduled_today', '/shipments'),
                $stat('shipments_needs_precheck', 'Awaiting Pre-Check', 'Draft shipments without a completed pre-delivery inspection.', 'ti-clipboard-check', 'awaiting_pre_check', '/shipments'),
                $stat('shipments_in_transit', 'In Transit', 'Shipped shipments awaiting delivery / post-check.', 'ti-truck', 'in_transit', '/shipments'),
                $stat('shipments_awaiting_verification', 'Awaiting Verification', 'Received deliveries the office still has to verify.', 'ti-checklist', 'awaiting_verification', '/shipments'),
                $stat('shipments_overdue', 'Overdue Shipments', 'Not-yet-shipped shipments past their ship date.', 'ti-truck-off', 'overdue', '/shipments'),
                $stat('shipments_issues', 'Deliveries With Issues (30 d)', 'Shipments delivered with issues in the last 30 days.', 'ti-alert-triangle', 'delivered_issues_30d', '/shipments'),
            ]],
            ['Shipping', ['shipments.view'], '/dashboard/widgets/shipments/upcoming', [
                $list('shipments_upcoming', 'Upcoming Shipments', 'Open shipments by ship date, overdue first.', 'ti-truck-delivery'),
            ]],
            ['Shipping', ['shipments.view'], '/dashboard/widgets/shipments/issues', [
                $list('shipments_issues_list', 'Recent Delivery Issues', 'The latest shipments delivered with issues.', 'ti-alert-octagon', 5),
            ]],
            ['Shipping', ['shipments.view'], '/dashboard/widgets/shipments/weekly', [
                array_replace($chart('shipments_weekly', 'Shipments per Week', 'Shipments sent out each week (by ship date), with those delivered with issues highlighted.', 'ti-chart-bar', 'shipments_weekly', [
                    ['key' => 'weeks', 'label' => 'Weeks shown', 'type' => 'select', 'default' => 12,
                        'options' => [8 => '8 weeks', 12 => '12 weeks', 26 => '26 weeks', 52 => '52 weeks']],
                ]), ['min_size' => ['w' => 2, 'h' => 3]]),
            ]],
            ['Shipping', ['shipments.view'], '/dashboard/widgets/shipments/inspections', [
                $chart('shipments_inspections', 'Shipment Inspection Results', 'Pass, pass-with-issues and fail counts per month for shipment inspections.', 'ti-chart-histogram', 'shipments_inspections', [
                    ['key' => 'phase', 'label' => 'Inspections', 'type' => 'select', 'default' => 'all',
                        'options' => ['all' => 'Pre and post delivery', 'pre' => 'Pre-delivery only', 'post' => 'Post-delivery only']],
                    ['key' => 'months', 'label' => 'Months shown', 'type' => 'select', 'default' => 6,
                        'options' => [3 => '3 months', 6 => '6 months', 12 => '12 months']],
                ]),
            ]],
            ['Inventory', ['inventory.view'], '/dashboard/widgets/transactions', [
                $stat('transactions_today', 'Transactions Today', 'Inventory transactions recorded today.', 'ti-arrows-exchange', 'today', '/transactions'),
            ]],
            ['Inventory', ['inventory.view'], '/dashboard/widgets/transactions/recent', [
                $list('transactions_recent', 'Recent Transactions', 'The latest inventory movements with the change in on-hand quantity.', 'ti-history', 10),
            ]],
            ['Inventory', ['inventory.view'], '/dashboard/widgets/low-stock', [
                $list('low_stock_list', 'Lowest Stock Items', 'Critical and low products, most urgent first.', 'ti-alert-triangle', 8, [
                    ['key' => 'level', 'label' => 'Show', 'type' => 'select', 'default' => 'all',
                        'options' => ['all' => 'Critical, very low and low', 'critical' => 'Critical only']],
                ]),
            ]],
            ['Fabrication', ['fabrication.view'], '/dashboard/widgets/fabrication-documents', [
                $stat('fabdocs_total', 'Fabrication Documents', 'Fabrication, installation and maintenance documents on file.', 'ti-files', 'total', '/fabrication/documents'),
                $stat('fabdocs_week', 'Documents Added (7 days)', 'Documents uploaded in the last week.', 'ti-file-plus', 'added_this_week', '/fabrication/documents'),
            ]],
            ['Fabrication', ['fabrication.view'], '/dashboard/widgets/fabrication-documents/recent', [
                $list('fabdocs_recent', 'Recent Documents', 'The latest uploaded fabrication documents.', 'ti-file-text'),
            ]],
            ['Fabrication', ['fabrication.work-orders.view'], '/dashboard/widgets/cutflow', [
                $stat('cutflow_open_jobs', 'Open Cut Lists', 'Cut lists with parts still to cut.', 'ti-cut', 'open_jobs', '/fabrication/cut-lists'),
                $stat('cutflow_active_sticks', 'Sticks Being Cut', 'Stock lengths currently on the saw.', 'ti-ruler-measure', 'active_sticks', '/fabrication/cut-lists'),
                $stat('cutflow_cuts_week', 'Cuts This Week', 'Pieces logged by the cut station since Monday.', 'ti-scissors', 'cuts_this_week', '/fabrication/cut-lists'),
            ]],
            ['Fabrication', ['fabrication.work-orders.view'], '/dashboard/widgets/cutflow/cuts', [
                $stat('cutflow_cuts_total', 'Total Cuts', 'Pieces cut at the cut station. Pick any mix of day, week, month and year to show them side by side. Excludes drops, scrap and label reprints.', 'ti-scissors', 'total', '/fabrication/cut-lists', '', [
                    ['key' => 'periods', 'label' => 'Periods to show', 'type' => 'multiselect', 'default' => ['day'],
                        'options' => ['day' => 'Today', 'week' => 'This week (from Monday)', 'month' => 'This calendar month', 'year' => 'This calendar year']],
                ]),
            ]],
            ['Configurator', ['configurator.view'], '/dashboard/widgets/configurator', [
                $stat('configurator_open', 'Open Configurations', 'Door/frame configurations not yet archived.', 'ti-adjustments-horizontal', 'open', '/config'),
                $stat('configurator_draft', 'Draft Configurations', 'Configurations still in draft.', 'ti-pencil', 'draft', '/config'),
                $stat('configurator_on_hold', 'Configurations On Hold', 'Configurations currently on hold.', 'ti-player-pause', 'on_hold', '/config'),
            ]],
            ['Configurator', ['configurator.view'], '/dashboard/widgets/configurator/recent', [
                $list('configurator_recent', 'Recent Configurations', 'Recently updated door/frame configurations.', 'ti-door'),
            ]],
            ['Inventory', ['inventory.view'], '/dashboard/widgets/storage', [
                $stat('storage_locations', 'Storage Locations', 'Active storage locations.', 'ti-map-pin', 'locations', '/storage-locations'),
                $stat('storage_unassigned', 'Products Without a Location', 'Active products with no storage location assigned.', 'ti-map-pin-off', 'products_without_location', '/inventory/products?noloc=1'),
            ]],
            ['Inventory', ['inventory.view'], '/dashboard/widgets/product-images', [
                $stat('products_no_image', 'Parts Without an Image', 'Active products with no photo.', 'ti-photo-off', 'missing', '/reports/missingImages'),
            ]],
            ['Cycle Counting', ['cycle-count.view'], '/dashboard/widgets/cycle-counts', [
                $stat('cycle_active', 'Active Cycle Counts', 'Planned and in-progress counting sessions.', 'ti-clipboard-check', 'active_sessions', '/cycle-counting'),
                $stat('cycle_in_progress', 'Counts In Progress', 'Sessions currently being counted.', 'ti-player-play', 'in_progress', '/cycle-counting'),
                $stat('cycle_accuracy', 'Count Accuracy (Month)', 'Share of items counted with zero variance in sessions completed this month.', 'ti-target', 'accuracy_this_month', '/cycle-counting', '%'),
            ]],
            ['Cycle Counting', ['cycle-count.view'], '/dashboard/widgets/cycle-counts/sessions', [
                $list('cycle_sessions', 'Cycle Count Sessions', 'Planned and in-progress sessions, soonest first.', 'ti-list-check'),
            ]],
            ['Quality', ['quality.view'], '/dashboard/widgets/quality', [
                $stat('quality_pending', 'Reports Pending Verification', 'Quality reports waiting to be verified.', 'ti-file-search', 'pending_review', '/fabrication/quality'),
                $stat('quality_awaiting_review', 'Reports Awaiting Review', 'Verified quality reports waiting for review.', 'ti-file-check', 'verified', '/fabrication/quality'),
            ]],
            ['Quality', ['quality.view'], '/quality-reports/analytics/incident-rate', [
                $chart('quality_incident_rate', 'Incident Rate by Month', 'Joints completed and incident rate, with the 1.5% goal.', 'ti-chart-line', 'incident_rate', [
                    ['key' => 'months', 'label' => 'Months shown', 'type' => 'select', 'default' => 12,
                        'options' => [6 => '6 months', 12 => '12 months', 18 => '18 months', 24 => '24 months']],
                ]),
            ]],
            ['Quality', ['quality.view'], '/quality-reports/analytics/problem-types', [
                $chart('quality_problem_types', 'Problem Types', 'Quality cases by problem type over the last 13 weeks.', 'ti-chart-bar', 'problem_types'),
            ]],
            ['Quality', ['quality.view'], '/quality-reports/analytics/weekly-trend', [
                $chart('quality_weekly_trend', 'Weekly Case Trend', 'Quality cases per week with a trend line.', 'ti-trending-up', 'weekly_trend'),
            ]],
        ];

        $catalog = [];
        foreach ($groups as [$category, $permission, $endpoint, $widgets]) {
            foreach ($widgets as $w) {
                $catalog[$w['key']] = $w + ['category' => $category, 'permission' => $permission, 'endpoint' => $endpoint, 'settings_schema' => []];
            }
        }

        return $catalog;
    }

    /** The settings fields a widget declares (empty for widgets with none). */
    public static function schema(string $key): array
    {
        return static::find($key)['settings_schema'] ?? [];
    }

    /**
     * Keep only valid values for the widget's declared fields (unknown keys and out-of-range values
     * are dropped, not errors, so a layout saved before a schema change still loads).
     */
    public static function sanitizeSettings(string $key, mixed $settings): array
    {
        $settings = is_array($settings) ? $settings : [];
        $clean = [];

        // Total Cuts used to take one `period`; saved layouts carry it forward as a one-item `periods`.
        if ($key === 'cutflow_cuts_total' && ! array_key_exists('periods', $settings) && isset($settings['period'])) {
            $settings['periods'] = [$settings['period']];
        }

        foreach (static::schema($key) as $field) {
            $name = $field['key'];
            if (! array_key_exists($name, $settings)) {
                continue;
            }
            $value = $settings[$name];
            $options = $field['options'] ?? [];

            if ($field['type'] === 'select') {
                $match = is_scalar($value) ? static::matchOption($options, $value) : null;
                if ($match !== null) {
                    $clean[$name] = $match;
                }
            } elseif ($field['type'] === 'multiselect') {
                $picked = [];
                foreach (is_array($value) ? $value : [] as $v) {
                    $match = is_scalar($v) ? static::matchOption($options, $v) : null;
                    if ($match !== null && ! in_array($match, $picked, true)) {
                        $picked[] = $match;
                    }
                }
                $clean[$name] = $picked;
            } elseif ($field['type'] === 'toggle') {
                $clean[$name] = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            }
        }

        return $clean;
    }

    /** Sanitized values with the schema's defaults filled in. */
    public static function resolveSettings(string $key, mixed $settings): array
    {
        $values = static::sanitizeSettings($key, $settings);
        foreach (static::schema($key) as $field) {
            $values += [$field['key'] => $field['default'] ?? null];
        }

        return $values;
    }

    /** The canonical option key matching $value (so "12" matches the int key 12), else null. */
    private static function matchOption(array $options, mixed $value): int|string|null
    {
        foreach (array_keys($options) as $optionKey) {
            if ((string) $optionKey === (string) $value) {
                return $optionKey;
            }
        }

        return null;
    }

    public static function find(string $key): ?array
    {
        return static::all()[$key] ?? null;
    }

    public static function canSee(User $user, array $widget): bool
    {
        return $user->hasAnyPermission($widget['permission']);
    }

    /** Catalog entries the user may add/see, in registry order. */
    public static function forUser(User $user): array
    {
        return array_values(array_filter(
            static::all(),
            fn ($widget) => static::canSee($user, $widget)
        ));
    }

    /**
     * The layout shipped in code, for users with no saved layout and no company default.
     * [widget key, w, h] entries; 'break' starts a new block on a fresh row.
     */
    private const DEFAULT_LAYOUT = [
        // At-a-glance numbers: shop floor, quality, stock, purchasing, maintenance.
        ['wo_open', 2, 2], ['wo_overdue', 2, 2], ['wo_due_week', 2, 2], ['quality_pending', 2, 2], ['inventory_low_stock', 2, 2], ['inventory_critical', 2, 2],
        ['po_overdue', 2, 2], ['maintenance_overdue', 2, 2],
        'break',
        ['wo_table', 8, 6], ['low_stock_list', 4, 6],
        'break',
        ['po_due_list', 4, 5], ['maintenance_upcoming', 4, 5], ['jobs_due_list', 4, 5],
        'break',
        ['wo_stage_wip', 6, 5], ['quality_incident_rate', 6, 5],
    ];

    /**
     * The built-in layout. With a $user, widgets they cannot see are left out and the rest are
     * re-packed left to right, so a limited role gets a tidy dashboard instead of one with holes.
     */
    public static function builtInLayout(?User $user = null): array
    {
        $catalog = static::all();
        $blocks = [[]];
        foreach (static::DEFAULT_LAYOUT as $entry) {
            if ($entry === 'break') {
                $blocks[] = [];

                continue;
            }
            [$key, $w, $h] = $entry;
            if (isset($catalog[$key]) && (! $user || static::canSee($user, $catalog[$key]))) {
                $blocks[array_key_last($blocks)][] = [$key, $w, $h];
            }
        }

        $widgets = [];
        $y = 0;
        foreach ($blocks as $block) {
            $x = 0;
            $rowHeight = 0;
            foreach ($block as [$key, $w, $h]) {
                if ($x + $w > static::GRID_COLUMNS) {
                    $y += $rowHeight;
                    $x = 0;
                    $rowHeight = 0;
                }
                $widgets[] = ['id' => $key, 'key' => $key, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'settings' => (object) []];
                $x += $w;
                $rowHeight = max($rowHeight, $h);
            }
            $y += $rowHeight;
        }

        return ['version' => static::LAYOUT_VERSION, 'widgets' => $widgets];
    }

    /**
     * The layout to render for $user: their saved layout, else the company
     * default, else the built-in one — minus widgets that no longer exist or
     * that the user can't see. Returns [layout, source].
     */
    public static function resolveLayout(User $user): array
    {
        if (is_array($user->dashboard_prefs) && isset($user->dashboard_prefs['widgets'])) {
            $layout = $user->dashboard_prefs;
            $source = 'user';
        } elseif (is_array($default = CompanySetting::current()->dashboard_default_layout) && isset($default['widgets'])) {
            $layout = $default;
            $source = 'default';
        } else {
            $layout = static::builtInLayout($user);
            $source = 'built-in';
        }

        $layout['widgets'] = static::filterWidgets($user, $layout['widgets']);

        return [$layout, $source];
    }

    /** Drop entries whose key is unknown or not permitted for $user. */
    public static function filterWidgets(User $user, array $widgets): array
    {
        $catalog = static::all();

        return array_values(array_filter(
            $widgets,
            fn ($w) => isset($catalog[$w['key'] ?? '']) && static::canSee($user, $catalog[$w['key']])
        ));
    }
}
