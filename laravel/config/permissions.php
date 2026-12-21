<?php

/*
 * How permissions are presented on the Roles & Permissions screen and the printable chart: grouped and ordered
 * like the app's menu, each area listing view, create, edit, delete, then anything special. What menus and
 * pages a role sees follows from these: see config/pages.php.
 *
 * Which permissions exist and which roles hold them lives in the database. This file only names, describes and
 * orders them, so a new permission needs a line here as well as its migration (PermissionCatalogTest checks).
 * A description says what the permission actually unlocks: keep it in step with the route middleware.
 *
 * group => [section => [permission name => [label, description]]]
 */
return [
    'Pricing & Costs' => [
        '' => [
            'pricing.view' => ['View prices', 'See prices, costs and inventory value, including in exports and PDFs. Also needed to create or edit purchase orders, download them, and import products.'],
            'pricing.import' => ['Import EZ Estimate prices', 'Upload an EZ Estimate file to update product prices.'],
            'reservations.cost.view' => ['View job costs', 'Reservation cost summaries and the SOF Savings report. Also needs View prices.'],
            'fleet.costs.view' => ['View fleet costs', 'Fleet purchase and maintenance costs. Separate from View prices.'],
        ],
    ],

    'Inventory' => [
        'Products & stock' => [
            'inventory.view' => ['View inventory', 'Products, categories, suppliers, storage locations and transaction history. Includes printing location labels.'],
            'inventory.create' => ['Create inventory records', 'Add products, categories, suppliers and storage locations, enter manual transactions and import products.'],
            'inventory.edit' => ['Edit inventory records', 'Change products, their photos and bin locations, categories, suppliers and storage locations.'],
            'inventory.delete' => ['Delete inventory records', 'Delete products, categories, suppliers and storage locations.'],
            'inventory.adjust' => ['Adjust stock', 'Adjust quantities, move stock between locations and issue stock to jobs.'],
            'inventory.transactions.manage' => ['Change past transactions', 'Edit or delete transaction history, which changes stock to match.'],
            'box_labels.manage' => ['Make box labels', 'Make, edit and delete box labels without editing inventory. Viewing and printing them comes with View inventory.'],
        ],
        'Cycle counting' => [
            'cycle-count.view' => ['View cycle counts', 'See count sessions and variance reports.'],
            'cycle-count.create' => ['Manage count sessions', 'Create, start, edit and delete count sessions.'],
            'cycle-count.record' => ['Record counts', 'Enter physical counts during a session.'],
            'cycle-count.complete' => ['Complete counts', 'Mark a session as complete.'],
            'cycle-count.approve' => ['Approve variances', 'Approve variances, which adjusts stock.'],
            'cycle-count.cancel' => ['Cancel counts', 'Cancel a count session.'],
            'cycle-count.export' => ['Download count PDFs', 'Generate the PDF for a count session.'],
        ],
        'Purchasing' => [
            'orders.view' => ['View orders', 'See purchase orders and orders. Downloading a purchase order also needs View prices.'],
            'orders.create' => ['Create orders', 'Start new orders. Purchase orders also need View prices.'],
            'orders.edit' => ['Edit orders', 'Change and cancel orders, remove lines, and commit, release or ship orders. Editing a purchase order\'s details or prices also needs View prices.'],
            'orders.delete' => ['Delete orders', 'Delete orders.'],
            'orders.submit' => ['Submit for approval', 'Send a purchase order for approval.'],
            'orders.approve' => ['Approve orders', 'Approve submitted purchase orders.'],
            'orders.receive' => ['Receive materials', 'Receive purchase order materials into stock.'],
        ],
    ],

    'Jobs' => [
        'Jobs' => [
            'jobs.view' => ['View jobs', 'See jobs and their reservations, and run material checks.'],
            'jobs.create' => ['Create jobs', 'Add new jobs.'],
            'jobs.edit' => ['Edit jobs', 'Change a job\'s status, notes and other details. Its identity needs Edit core job details.'],
            'jobs.edit-core' => ['Edit core job details', 'Change a job\'s number, name, customer, project manager and dates after it is created.'],
            'jobs.delete' => ['Delete jobs', 'Delete jobs.'],
            'jobs.manage-transactions' => ['Record job transactions', 'Record transactions against a job and issue stock to it.'],
        ],
        'Job documents' => [
            'jobs.documents.view' => ['View job documents', 'List and download files attached to a job.'],
            'jobs.documents.manage' => ['Manage job documents', 'Upload and delete files attached to a job.'],
        ],
        'Reservations' => [
            'reservations.dashboard.view' => ['View reservations dashboard', 'Open the Reservations Dashboard.'],
            'jobs.manage-reservations' => ['Manage reservations', 'Create, change and complete material reservations.'],
        ],
    ],

    'Fabrication' => [
        'Work orders' => [
            'fabrication.work-orders.view' => ['View work orders', 'Work orders, work and programming queues, cut lists, fab users and cut station reports. Needed for any change in these areas.'],
            'fabrication.work-orders.create' => ['Create work orders', 'Add work orders, including from Excel.'],
            'fabrication.work-orders.edit' => ['Edit work orders', 'Change work orders, their stages, elevations, drawings and job steps, the work queue and schedules, including starting and completing programming lines.'],
            'fabrication.work-orders.delete' => ['Delete work orders', 'Archive or delete work orders.'],
            'fabrication.work-orders.record-for-others' => ['Record completions for others', 'When completing work in bulk, credit a fab user and backdate it. Also needs Edit work orders.'],
            'fabrication.work-orders.completion-email' => ['Send completion emails', 'Email the project manager and admins that a work order is complete. Also needs Edit work orders.'],
        ],
        'Cut lists & programming' => [
            'fabrication.cut-lists.edit' => ['Edit cut lists and programming', 'Create, change, upload and mark cut lists, and set the programming queue order.'],
        ],
        'Shop setup' => [
            'fabrication.shop-setup.manage' => ['Manage shop setup', 'Stage and job step templates, elevation types and fab users, including setting PINs.'],
        ],
        'Shop documents' => [
            'fabrication.view' => ['View shop documents', 'See fabrication documents.'],
            'fabrication.create' => ['Upload shop documents', 'Add new fabrication documents.'],
            'fabrication.edit' => ['Edit shop documents', 'Change documents and restore earlier revisions.'],
            'fabrication.delete' => ['Delete shop documents', 'Delete documents and revisions.'],
        ],
    ],

    'Quality' => [
        '' => [
            'quality.view' => ['View quality reports', 'See, chart and export quality reports.'],
            'quality.create' => ['Upload quality reports', 'Add quality report PDFs.'],
            'quality.edit' => ['Edit quality reports', 'Correct report details and change the matched elevation.'],
            'quality.delete' => ['Delete quality reports', 'Delete quality reports.'],
            'quality.verify' => ['Verify quality reports', 'Review, verify or reject reports.'],
        ],
        'Fabrication inspections' => [
            'quality.inspections.view' => ['View inspections', 'See QC and first article inspections due, the inspection log and the compliance report, with exports.'],
            'quality.inspections.perform' => ['Record inspections', 'Record a QC or first article inspection from the office. Shop-floor users record them on the kiosk with their PIN.'],
            'quality.inspections.configure' => ['Configure inspections', 'Edit the inspection check sheets and waive a first article inspection.'],
            'quality.inspections.override' => ['Override QC shipping hold', 'Let a shipment leave while an elevation on it still needs a passed QC inspection. A reason is required and logged.'],
        ],
    ],

    'Configurator' => [
        '' => [
            'configurator.view' => ['View configurations', 'See door and frame configurations, the fabrication package and exports, and print door labels. Costs need View prices.'],
            'configurator.edit' => ['Create and edit configurations', 'Build, import, duplicate and change configurations.'],
            'configurator.delete' => ['Delete configurations', 'Delete draft or reserved configurations.'],
            'configurator.release' => ['Release configurations', 'Reserve material and release configurations to production, or undo it.'],
            'configurator.catalog.manage' => ['Manage the catalog', 'Maintain frame systems, series, profiles, components, hardware, rules and PDF templates.'],
        ],
    ],

    'Shipping' => [
        '' => [
            'shipments.view' => ['View shipments', 'See shipments, the shipping queue and inspections.'],
            'shipments.manage' => ['Manage shipments', 'Create, edit, ship, cancel and delete shipments. Without Approve requests, someone who can request shipments has queue date moves sent for approval.'],
            'shipments.request' => ['Request shipments', 'Ask for a new shipment or a new date from the shipping queue.'],
            'shipments.approve' => ['Approve requests', 'Approve or reject shipping requests, and move shipment dates directly.'],
            'shipments.inspect' => ['Inspect shipments', 'Complete pre-shipment and delivery checklists.'],
            'shipments.types.manage' => ['Manage types and checklists', 'Maintain shipment types and inspection checklists.'],
        ],
    ],

    'Field & Fleet' => [
        '' => [
            'fleet.view' => ['View fleet', 'Field and fleet assets, their history and documents.'],
            'fleet.manage' => ['Manage fleet', 'Assets, maintenance plans, work orders, inspections, compliance, meter readings and the field inbox.'],
            'fleet.delete' => ['Delete assets', 'Delete or retire assets.'],
            'fleet.documents.manage' => ['Manage asset documents', 'Upload and delete asset documents.'],
        ],
    ],

    'Maintenance' => [
        '' => [
            'maintenance.view' => ['View maintenance', 'Machines, tooling, tasks, service records and assets.'],
            'maintenance.manage' => ['Manage maintenance', 'Add, change and delete machines, tooling, tasks, service records and assets.'],
        ],
    ],

    'Reports' => [
        '' => [
            'reports.view' => ['View reports', 'Open the reports. Some also need access to the area they cover.'],
            'reports.export' => ['Export reports', 'Download reports, transaction history and the product list. Prices need View prices.'],
        ],
    ],

    'Administration' => [
        'Users' => [
            'users.view' => ['View users', 'See user accounts.'],
            'users.create' => ['Create users', 'Add users and send invitations.'],
            'users.edit' => ['Edit users', 'Change accounts, reset passwords, resend invitations and see fab user PINs.'],
            'users.delete' => ['Delete users', 'Delete and restore users.'],
        ],
        'Roles' => [
            'roles.view' => ['View roles', 'See roles and the permissions chart. Only administrators can change them.'],
        ],
        'Company settings' => [
            'settings.view' => ['View settings', 'See company settings, locations and the CutFlow bridge setup.'],
            'settings.edit' => ['Edit settings', 'Change company settings and locations, label printer, shipping emails, CutFlow bridge and the default dashboard.'],
            'calendar.manage' => ['Manage company calendar', 'Add, change and remove holidays and meeting days.'],
        ],
    ],
];
