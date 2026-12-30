<?php

use App\Http\Controllers\Api\AssetController;
use App\Http\Controllers\Api\BusinessJobController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CompanyLocationController;
use App\Http\Controllers\Api\CompanySettingController;
use App\Http\Controllers\Api\CutFlowBridgeSettingController;
use App\Http\Controllers\Api\ConfiguratorCatalogController;
use App\Http\Controllers\Api\ConfiguratorDoorCatalogController;
use App\Http\Controllers\Api\ConfiguratorHwlibAdminController;
use App\Http\Controllers\Api\ConfiguratorHwlibCatalogController;
use App\Http\Controllers\Api\CycleCountController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DoorFrameConfigurationController;
use App\Http\Controllers\Api\FabricationDocumentController;
use App\Http\Controllers\Api\ImportExportController;
use App\Http\Controllers\Api\InventoryLocationController;
use App\Http\Controllers\Api\InventoryTransactionController;
use App\Http\Controllers\Api\JobReservationController;
use App\Http\Controllers\Api\MachineController;
use App\Http\Controllers\Api\MachineToolingController;
use App\Http\Controllers\Api\MaintenanceController;
use App\Http\Controllers\Api\MaintenanceRecordController;
use App\Http\Controllers\Api\MaintenanceTaskController;
use App\Http\Controllers\Api\MaterialCheckController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PurchaseOrderController;
use App\Http\Controllers\Api\RequiredPartsController;
use App\Http\Controllers\Api\StatusController;
use App\Http\Controllers\Api\SupplierController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Public authentication routes
Route::post('/login', function (Request $request) {
    $request->validate([
        'email' => 'required|email',
        'password' => 'required',
        'remember' => 'sometimes|boolean',
    ]);

    $user = \App\Models\User::where('email', $request->email)->first();

    if (! $user || ! \Illuminate\Support\Facades\Hash::check($request->password, $user->password)) {
        return response()->json(['message' => 'Invalid credentials'], 401);
    }

    if (! $user->is_active) {
        return response()->json(['message' => 'Your account has been deactivated. Please contact an administrator.'], 403);
    }

    // A temporary password that was never changed within the allowed window is dead.
    if ($user->temporaryPasswordExpired()) {
        return response()->json([
            'message' => 'Your temporary password has expired. Please ask an administrator to resend your invitation.',
        ], 403);
    }

    $user->updateLastLogin();

    $remember = $request->boolean('remember', false);
    \Illuminate\Support\Facades\Auth::login($user, $remember);
    $request->session()->regenerate();

    $permissions = [];
    if ($user->role) {
        $role = \App\Models\Role::where('name', $user->role)->first();
        if ($role) {
            $permissions = $role->permissions->pluck('name')->toArray();
        }
    }

    return response()->json([
        'user' => [
            'id' => $user->id,
            'name' => $user->full_name ?: $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'is_active' => $user->is_active,
            'permissions' => $permissions,
            'must_change_password' => $user->must_change_password,
            'password_expires_at' => optional($user->passwordExpiresAt())->toIso8601String(),
        ],
    ]);
})->middleware('throttle:10,1');

Route::post('/logout', function (Request $request) {
    \Illuminate\Support\Facades\Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return response()->json(['message' => 'Logged out']);
})->middleware('auth:sanctum');

// Password Reset routes (public, CSRF-exempt — see bootstrap/app.php).
// Rate-limited since they are unauthenticated and send mail / write tokens.
Route::post('/password/forgot', [PasswordResetController::class, 'forgotPassword'])->middleware('throttle:6,1');
Route::post('/password/reset', [PasswordResetController::class, 'resetPassword'])->middleware('throttle:6,1');
Route::post('/password/verify-token', [PasswordResetController::class, 'verifyToken'])->middleware('throttle:30,1');

// Fulfillment routes (public for internal use)
Route::prefix('v1')->group(function () {
    // ── Shop floor (no auth — tablet kiosk) ──────────────────────────────────
    Route::get('/shop/work-orders', [\App\Http\Controllers\Api\ShopFloorController::class, 'workOrders']);
    Route::get('/shop/my-queue', [\App\Http\Controllers\Api\ShopFloorController::class, 'myQueue'])->middleware('throttle:120,1');
    Route::get('/shop/fab-users', [\App\Http\Controllers\Api\ShopFloorController::class, 'fabUsers']);
    // PIN login is unauthenticated and checks every fab user's hash — throttle
    // hard to keep it from being brute-forced.
    Route::post('/shop/fab-pin-login', [\App\Http\Controllers\Api\ShopFloorController::class, 'pinLogin'])->middleware('throttle:10,1');
    // Kiosk stage mutations stay unauthenticated (shared tablets) but are
    // throttled so a stray script can't run away with production state.
    Route::patch('/shop/stages/{id}', [\App\Http\Controllers\Api\ShopFloorController::class, 'cycleStage'])->middleware('throttle:120,1');
    Route::patch('/shop/stages/{id}/status', [\App\Http\Controllers\Api\ShopFloorController::class, 'setStageStatus'])->middleware('throttle:120,1');
    Route::patch('/shop/stages/{id}/assign', [\App\Http\Controllers\Api\ShopFloorController::class, 'assignStage'])->middleware('throttle:120,1');
    Route::patch('/shop/elevations/{id}', [\App\Http\Controllers\Api\ShopFloorController::class, 'updateElevation'])->middleware('throttle:120,1');
    Route::get('/shop/printers', [\App\Http\Controllers\Api\DoorLabelController::class, 'shopPrinters']);
    Route::post('/shop/elevations/{elevation}/label', [\App\Http\Controllers\Api\DoorLabelController::class, 'printElevation'])->middleware('throttle:30,1');
    Route::patch('/shop/elevations/{id}/complete-stages', [\App\Http\Controllers\Api\ShopFloorController::class, 'bulkCompleteStages'])->middleware('throttle:120,1');
    Route::patch('/shop/work-orders/{id}/stages/bulk-complete', [\App\Http\Controllers\Api\ShopFloorController::class, 'bulkCompleteWoStage'])->middleware('throttle:120,1');
    Route::post('/shop/undo', [\App\Http\Controllers\Api\ShopFloorController::class, 'undo'])->middleware('throttle:120,1');
    // Packet sheet + digital inspection sign-off (writes need the PIN's kiosk token).
    Route::get('/shop/elevations/{id}/packet', [\App\Http\Controllers\Api\ShopFloorController::class, 'packet'])->middleware('throttle:60,1');
    Route::patch('/shop/inspection-items/{id}', [\App\Http\Controllers\Api\ShopFloorController::class, 'markInspectionItem'])->middleware('throttle:240,1');
    Route::post('/shop/elevations/{id}/inspection/sign-off', [\App\Http\Controllers\Api\ShopFloorController::class, 'signOffInspection'])->middleware('throttle:60,1');
    Route::post('/shop/elevations/{id}/inspection/verify', [\App\Http\Controllers\Api\ShopFloorController::class, 'verifyInspection'])->middleware('throttle:60,1');
    // QC (finished elevation) and first article inspections (writes need the PIN's kiosk token).
    Route::get('/shop/quality-inspections/due', [\App\Http\Controllers\Api\ShopInspectionController::class, 'due'])->middleware('throttle:120,1');
    Route::get('/shop/elevations/{id}/qc-checklist', [\App\Http\Controllers\Api\ShopInspectionController::class, 'elevationChecklist'])->middleware('throttle:60,1');
    Route::get('/shop/elevations/{id}/qc-self-check', [\App\Http\Controllers\Api\ShopInspectionController::class, 'selfCheck'])->middleware('throttle:60,1');
    Route::post('/shop/elevations/{id}/qc-inspection', [\App\Http\Controllers\Api\ShopInspectionController::class, 'recordElevation'])->middleware('throttle:30,1');
    Route::get('/shop/fai/{id}/checklist', [\App\Http\Controllers\Api\ShopInspectionController::class, 'faiChecklist'])->middleware('throttle:60,1');
    Route::post('/shop/fai/{id}/inspection', [\App\Http\Controllers\Api\ShopInspectionController::class, 'recordFai'])->middleware('throttle:30,1');
    // ─────────────────────────────────────────────────────────────────────────

    // Photo links inside shipment report PDFs: a click from a PDF viewer carries no session, so these are
    // signed, expiring URLs (see ShipmentController::report).
    Route::get('/shipments/{shipmentId}/photos/{photoId}/signed', [\App\Http\Controllers\Api\ShipmentController::class, 'photo'])
        ->middleware(['signed', 'throttle:120,1'])->name('shipments.photo.signed');

    // Material checks read live stock and stage uploaded files on disk, so they
    // need a signed-in user with jobs.view (same as the reservation reads).
    Route::post('/fulfillment/material-check', [MaterialCheckController::class, 'checkMaterials'])
        ->middleware(['auth:sanctum', 'password.current', 'permission:jobs.view', 'throttle:30,1']);
    Route::post('/fulfillment/material-check-csv', [MaterialCheckController::class, 'checkCsv'])
        ->middleware(['auth:sanctum', 'password.current', 'permission:jobs.view', 'throttle:30,1']);
    // Commit-to-job creates a live (active) reservation and moves inventory —
    // it must be authenticated and permission-gated.
    Route::post('/fulfillment/commit-materials', [MaterialCheckController::class, 'commitMaterials'])
        ->middleware(['auth:sanctum', 'password.current', 'permission:jobs.manage-reservations']);

    // Job Reservations — authenticated. Reads need jobs.view, writes need
    // jobs.manage-reservations (the same mapping as /business-jobs/{id}/reservations).
    // admin/manager/fabricator hold both, so their workflow is unchanged; this
    // only closes the endpoints to anonymous callers, viewers and office staff.
    // IMPORTANT: specific routes MUST come before parameterized routes like {id}.
    Route::middleware(['auth:sanctum', 'password.current'])->group(function () {
        Route::get('/job-reservations', [JobReservationController::class, 'index'])->middleware('permission:reservations.dashboard.view');
        Route::post('/job-reservations/create-manual', [JobReservationController::class, 'createManual'])->middleware('permission:jobs.manage-reservations');
        Route::get('/job-reservations/search-product', [JobReservationController::class, 'searchProduct'])->middleware('permission:jobs.view');
        Route::get('/job-reservations/search-products', [JobReservationController::class, 'searchProducts'])->middleware('permission:jobs.view');
        Route::get('/job-reservations/status-labels', [JobReservationController::class, 'statusLabels'])->middleware('permission:jobs.view');
        Route::get('/job-reservations/{id}/cost', [JobReservationController::class, 'cost'])->middleware(['permission:jobs.view', 'permission:reservations.cost.view', 'permission:pricing.view']);
        Route::get('/job-reservations/{id}/cost/export', [JobReservationController::class, 'exportCost'])->middleware(['permission:jobs.view', 'permission:reservations.cost.view', 'permission:pricing.view']);
        Route::get('/job-reservations/{id}', [JobReservationController::class, 'show'])->middleware('permission:jobs.view');
        Route::put('/job-reservations/{id}', [JobReservationController::class, 'updateReservation'])->middleware('permission:jobs.manage-reservations');
        Route::post('/job-reservations/{id}/status', [JobReservationController::class, 'updateStatus'])->middleware('permission:jobs.manage-reservations');
        Route::post('/job-reservations/{id}/complete', [JobReservationController::class, 'complete'])->middleware('permission:jobs.manage-reservations');
        Route::post('/job-reservations/{id}/items', [JobReservationController::class, 'addItem'])->middleware('permission:jobs.manage-reservations');
        Route::put('/job-reservations/{id}/items/{itemId}', [JobReservationController::class, 'updateItem'])->middleware('permission:jobs.manage-reservations');
        Route::post('/job-reservations/{id}/items/{itemId}/replace', [JobReservationController::class, 'replaceItem'])->middleware('permission:jobs.manage-reservations');
        Route::delete('/job-reservations/{id}/items/{itemId}', [JobReservationController::class, 'removeItem'])->middleware('permission:jobs.manage-reservations');
    });

    // EZ Estimate Management (admin web interface). Login required; upload is a
    // file write and the debug endpoints dump parsed data.
    Route::middleware(['auth:sanctum', 'password.current'])->group(function () {
        Route::post('/ez-estimate/upload', [\App\Http\Controllers\Api\EzEstimateController::class, 'upload'])->middleware(['permission:pricing.import', 'throttle:20,1']);
        Route::get('/ez-estimate/current-file', [\App\Http\Controllers\Api\EzEstimateController::class, 'getCurrentFile'])->middleware('permission:inventory.view');
        Route::get('/ez-estimate/stats', [\App\Http\Controllers\Api\EzEstimateController::class, 'getStats'])->middleware('permission:inventory.view');
        Route::get('/ez-estimate/part-lookup', [\App\Http\Controllers\Api\EzEstimateController::class, 'lookupPart'])->middleware('permission:inventory.view');
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::prefix('v1')->middleware('password.current')->group(function () {
        // Current user
        Route::get('/user', function (Request $request) {
            $user = $request->user();
            $permissions = [];
            if ($user->role) {
                $role = \App\Models\Role::where('name', $user->role)->first();
                if ($role) {
                    $permissions = $role->permissions->pluck('name')->toArray();
                }
            }

            return [
                'id' => $user->id,
                'name' => $user->full_name ?: $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'is_active' => $user->is_active,
                'permissions' => $permissions,
                'must_change_password' => $user->must_change_password,
                'password_expires_at' => optional($user->passwordExpiresAt())->toIso8601String(),
                'theme_preferences' => $user->theme_preferences,
                'wo_column_prefs' => $user->wo_column_prefs,
                'jobs_column_prefs' => $user->jobs_column_prefs,
                'quality_report_prefs' => $user->quality_report_prefs,
            ];
        });

        // People picker (Requested by / Project manager) — any signed-in user.
        Route::get('/people', [\App\Http\Controllers\Api\UserController::class, 'people']);

        // User Management
        Route::get('/users', [\App\Http\Controllers\Api\UserController::class, 'index'])->middleware('permission:users.view');
        Route::get('/users/statistics', [\App\Http\Controllers\Api\UserController::class, 'statistics'])->middleware('permission:users.view');
        // Static path before the /users/{user} wildcard.
        Route::post('/users/send-pending-invitations', [\App\Http\Controllers\Api\UserController::class, 'sendPendingInvitations'])->middleware('permission:users.create');
        Route::get('/users/{user}', [\App\Http\Controllers\Api\UserController::class, 'show'])->middleware('permission:users.view');
        Route::post('/users', [\App\Http\Controllers\Api\UserController::class, 'store'])->middleware('permission:users.create');
        Route::put('/users/{user}', [\App\Http\Controllers\Api\UserController::class, 'update'])->middleware('permission:users.edit');
        Route::delete('/users/{user}', [\App\Http\Controllers\Api\UserController::class, 'destroy'])->middleware('permission:users.delete');
        Route::post('/users/{user}/restore', [\App\Http\Controllers\Api\UserController::class, 'restore'])->middleware('permission:users.delete');
        Route::post('/users/{user}/reset-password', [\App\Http\Controllers\Api\UserController::class, 'resetPassword'])->middleware('permission:users.edit');
        Route::post('/users/{user}/send-reset-email', [\App\Http\Controllers\Api\UserController::class, 'sendResetEmail'])->middleware(['permission:users.edit', 'throttle:10,1']);
        Route::post('/users/{user}/resend-invitation', [\App\Http\Controllers\Api\UserController::class, 'resendInvitation'])->middleware('permission:users.edit');

        // Self-service user endpoints
        Route::post('/user/change-password', [\App\Http\Controllers\Api\UserController::class, 'changePassword']);
        Route::put('/user/profile', [\App\Http\Controllers\Api\UserController::class, 'updateProfile']);
        Route::put('/user/theme-preferences', [\App\Http\Controllers\Api\UserController::class, 'updateThemePreferences']);
        Route::put('/user/wo-column-prefs', [\App\Http\Controllers\Api\UserController::class, 'updateWoColumnPrefs']);
        Route::put('/user/jobs-column-prefs', [\App\Http\Controllers\Api\UserController::class, 'updateJobsColumnPrefs']);
        Route::put('/user/quality-report-prefs', [\App\Http\Controllers\Api\UserController::class, 'updateQualityReportPrefs']);

        // Role & Permission Management. Only administrators change roles: anyone who could would be able to grant
        // themselves anything.
        Route::get('/roles', [\App\Http\Controllers\Api\RoleController::class, 'index'])->middleware('permission:roles.view');
        Route::get('/roles/{role}', [\App\Http\Controllers\Api\RoleController::class, 'show'])->middleware('permission:roles.view');
        Route::post('/roles', [\App\Http\Controllers\Api\RoleController::class, 'store'])->middleware('admin');
        Route::put('/roles/{role}', [\App\Http\Controllers\Api\RoleController::class, 'update'])->middleware('admin');
        Route::delete('/roles/{role}', [\App\Http\Controllers\Api\RoleController::class, 'destroy'])->middleware('admin');
        Route::get('/permissions', [\App\Http\Controllers\Api\RoleController::class, 'permissions'])->middleware('permission:roles.view');
        Route::post('/roles/{role}/permissions', [\App\Http\Controllers\Api\RoleController::class, 'assignPermissions'])->middleware('admin');

        // System Status
        Route::get('/status', [StatusController::class, 'index']);

        // Cut-list integrity rules + sill quarter-point settings (Development page) — admin only.
        // Static paths before the {rule} wildcard.
        Route::middleware('admin')->prefix('cutlist-rules')->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\CutlistRuleController::class, 'index']);
            Route::post('/', [\App\Http\Controllers\Api\CutlistRuleController::class, 'store']);
            Route::post('/test', [\App\Http\Controllers\Api\CutlistRuleController::class, 'test']);
            Route::put('/settings', [\App\Http\Controllers\Api\CutlistRuleController::class, 'updateSettings']);
            Route::delete('/settings', [\App\Http\Controllers\Api\CutlistRuleController::class, 'resetSettings']);
            Route::put('/{rule}', [\App\Http\Controllers\Api\CutlistRuleController::class, 'update']);
            Route::delete('/{rule}', [\App\Http\Controllers\Api\CutlistRuleController::class, 'destroy']);
        });

        // Development tracker (bugs / feature requests / notes) — admin only.
        // Static paths before the {devItem} wildcard.
        Route::middleware('admin')->prefix('dev-items')->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\DevItemController::class, 'index']);
            Route::get('/export', [\App\Http\Controllers\Api\DevItemController::class, 'export']);
            Route::post('/', [\App\Http\Controllers\Api\DevItemController::class, 'store']);
            Route::get('/{devItem}', [\App\Http\Controllers\Api\DevItemController::class, 'show']);
            Route::put('/{devItem}', [\App\Http\Controllers\Api\DevItemController::class, 'update']);
            Route::delete('/{devItem}', [\App\Http\Controllers\Api\DevItemController::class, 'destroy']);
            Route::post('/{devItem}/images', [\App\Http\Controllers\Api\DevItemController::class, 'storeImages'])->middleware('throttle:60,1');
            Route::get('/{devItem}/images/{imageId}', [\App\Http\Controllers\Api\DevItemController::class, 'image'])->whereNumber('imageId');
            Route::delete('/{devItem}/images/{imageId}', [\App\Http\Controllers\Api\DevItemController::class, 'destroyImage'])->whereNumber('imageId');
        });

        // System Notifications (nav bar bell, admin-only — see NotificationController)
        Route::get('/notifications', [\App\Http\Controllers\Api\NotificationController::class, 'index']);
        Route::post('/notifications/{notification}/dismiss', [\App\Http\Controllers\Api\NotificationController::class, 'dismiss']);

        // Dashboard
        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::get('/dashboard/inventory/{status}', [DashboardController::class, 'inventoryByStatus'])->middleware('permission:inventory.view');
        Route::get('/dashboard/stats', [DashboardController::class, 'stats'])->middleware('permission:inventory.view');

        // Customizable dashboard layout + widget catalog (see App\Dashboard\WidgetRegistry).
        // Widget data routes must carry the same permission the registry lists for the widget.
        Route::get('/dashboard/widgets', [\App\Http\Controllers\Api\DashboardLayoutController::class, 'widgets']);
        Route::get('/dashboard/layout', [\App\Http\Controllers\Api\DashboardLayoutController::class, 'show']);
        Route::put('/dashboard/layout', [\App\Http\Controllers\Api\DashboardLayoutController::class, 'update']);
        Route::delete('/dashboard/layout', [\App\Http\Controllers\Api\DashboardLayoutController::class, 'reset']);

        // Widget data (each gated by the permission its WidgetRegistry entries declare).
        Route::middleware('permission:fabrication.work-orders.view')->group(function () {
            Route::get('/dashboard/widgets/work-orders', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'workOrders']);
            Route::get('/dashboard/widgets/work-orders/backlog-hours', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'backlogHours']);
            Route::get('/dashboard/widgets/work-orders/due', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'workOrdersDue']);
            Route::get('/dashboard/widgets/work-orders/table', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'workOrdersTable']);
            Route::get('/dashboard/widgets/work-orders/schedule', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'workQueueWeek']);
            Route::get('/dashboard/widgets/programming-queue', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'programmingQueue']);
            Route::get('/dashboard/widgets/work-orders/stages', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'workOrderStages']);
        });
        Route::get('/dashboard/widgets/quality', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'quality'])->middleware('permission:quality.view');
        Route::middleware('permission:maintenance.view')->group(function () {
            Route::get('/dashboard/widgets/maintenance/upcoming', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'maintenanceUpcoming']);
            Route::get('/dashboard/widgets/maintenance/recent', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'maintenanceRecent']);
        });
        Route::middleware('permission:fabrication.view')->group(function () {
            Route::get('/dashboard/widgets/fabrication-documents', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'fabricationDocuments']);
            Route::get('/dashboard/widgets/fabrication-documents/recent', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'fabricationDocumentsRecent']);
        });
        Route::middleware('permission:configurator.view')->group(function () {
            Route::get('/dashboard/widgets/configurator', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'configurator']);
            Route::get('/dashboard/widgets/configurator/recent', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'configuratorRecent']);
        });
        Route::get('/dashboard/widgets/product-images', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'productImages'])->middleware('permission:inventory.view');
        Route::get('/dashboard/widgets/storage', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'storage'])->middleware('permission:inventory.view');
        Route::get('/dashboard/widgets/cutflow', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'cutflow'])->middleware('permission:fabrication.work-orders.view');
        Route::get('/dashboard/widgets/cutflow/cuts', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'cutflowCuts'])->middleware('permission:fabrication.work-orders.view');
        Route::middleware('permission:orders.view')->group(function () {
            Route::get('/dashboard/widgets/purchase-orders', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'purchaseOrders']);
            Route::get('/dashboard/widgets/purchase-orders/due', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'purchaseOrdersDue']);
        });
        Route::middleware('permission:shipments.view')->group(function () {
            Route::get('/dashboard/widgets/shipments', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'shipments']);
            Route::get('/dashboard/widgets/shipments/upcoming', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'shipmentsUpcoming']);
            Route::get('/dashboard/widgets/shipments/weekly', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'shipmentsWeekly']);
            Route::get('/dashboard/widgets/shipments/inspections', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'shipmentsInspections']);
            Route::get('/dashboard/widgets/shipments/issues', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'shipmentsIssues']);
        });
        Route::middleware('permission:jobs.view')->group(function () {
            Route::get('/dashboard/widgets/jobs', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'jobs']);
            Route::get('/dashboard/widgets/jobs/due', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'jobsDue']);
        });
        Route::get('/dashboard/widgets/reservations', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'reservations'])->middleware('permission:reservations.dashboard.view');
        Route::middleware('permission:inventory.view')->group(function () {
            Route::get('/dashboard/widgets/transactions', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'transactions']);
            Route::get('/dashboard/widgets/transactions/recent', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'transactionsRecent']);
            Route::get('/dashboard/widgets/low-stock', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'lowStock']);
        });
        Route::middleware('permission:cycle-count.view')->group(function () {
            Route::get('/dashboard/widgets/cycle-counts', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'cycleCounts']);
            Route::get('/dashboard/widgets/cycle-counts/sessions', [\App\Http\Controllers\Api\DashboardWidgetController::class, 'cycleCountSessions']);
        });
        Route::put('/dashboard/default-layout', [\App\Http\Controllers\Api\DashboardLayoutController::class, 'updateDefault'])->middleware('permission:settings.edit');

        // Categories
        Route::apiResource('categories', CategoryController::class)
            ->middlewareFor(['index', 'show'], 'permission:inventory.view')
            ->middlewareFor('store', 'permission:inventory.create')
            ->middlewareFor('update', 'permission:inventory.edit')
            ->middlewareFor('destroy', 'permission:inventory.delete');
        Route::get('/categories-tree', [CategoryController::class, 'tree'])->middleware('permission:inventory.view');
        Route::get('/category-systems', [CategoryController::class, 'systems'])->middleware('permission:inventory.view');
        Route::post('/categories/sort-order', [CategoryController::class, 'updateSortOrder'])->middleware('permission:inventory.edit');
        Route::post('/categories/bulk-action', [CategoryController::class, 'bulkAction'])->middleware('permission:inventory.edit');

        // Suppliers
        Route::apiResource('suppliers', SupplierController::class)
            ->middlewareFor(['index', 'show'], 'permission:inventory.view')
            ->middlewareFor('store', 'permission:inventory.create')
            ->middlewareFor('update', 'permission:inventory.edit')
            ->middlewareFor('destroy', 'permission:inventory.delete');
        // Company locations (the buying entity's own addresses; primary = PO order-from)
        Route::get('/company-locations', [CompanyLocationController::class, 'index'])->middleware('permission:settings.view');
        Route::post('/company-locations', [CompanyLocationController::class, 'store'])->middleware('permission:settings.edit');
        Route::patch('/company-locations/{companyLocation}', [CompanyLocationController::class, 'update'])->middleware('permission:settings.edit');
        Route::delete('/company-locations/{companyLocation}', [CompanyLocationController::class, 'destroy'])->middleware('permission:settings.edit');

        // Company calendar, edited under Admin (holidays / meeting days shaded on the queues). Any signed-in user can read it.
        $cal = \App\Http\Controllers\Api\CompanyCalendarEventController::class;
        Route::get('/calendar-events', [$cal, 'index']);
        Route::post('/calendar-events/holidays', [$cal, 'addHolidays'])->middleware('permission:calendar.manage');
        Route::post('/calendar-events', [$cal, 'store'])->middleware('permission:calendar.manage');
        Route::patch('/calendar-events/{id}', [$cal, 'update'])->middleware('permission:calendar.manage');
        Route::delete('/calendar-events/{id}', [$cal, 'destroy'])->middleware('permission:calendar.manage');

        // Company-wide settings (branding)
        Route::get('/company-settings', [CompanySettingController::class, 'show'])->middleware('permission:settings.view');
        Route::post('/company-settings/logo', [CompanySettingController::class, 'uploadLogo'])->middleware('permission:settings.edit');
        Route::delete('/company-settings/logo', [CompanySettingController::class, 'deleteLogo'])->middleware('permission:settings.edit');

        // Label printers: print menus (anyone signed in), and setting them up (Admin > System Settings)
        $lp = \App\Http\Controllers\Api\LabelPrinterController::class;
        Route::get('/label-printers', [$lp, 'menu']);
        Route::get('/company-settings/label-printers', [$lp, 'index'])->middleware('permission:settings.view');
        Route::put('/company-settings/label-printers/defaults', [$lp, 'updateDefaults'])->middleware('permission:settings.edit');
        Route::post('/company-settings/label-printers', [$lp, 'store'])->middleware('permission:settings.edit');
        Route::put('/company-settings/label-printers/{labelPrinter}', [$lp, 'update'])->middleware('permission:settings.edit');
        Route::delete('/company-settings/label-printers/{labelPrinter}', [$lp, 'destroy'])->middleware('permission:settings.edit');
        Route::post('/company-settings/label-printers/{labelPrinter}/reset-count', [$lp, 'resetCount'])->middleware('permission:settings.edit');

        Route::put('/company-settings/shipment-notifications', [CompanySettingController::class, 'updateShipmentNotifications'])->middleware('permission:settings.edit');

        // CutFlow bridge connection (tiger-bridge URL/token/fake mode + tablet IP allowlist)
        Route::get('/cutflow-bridge-settings', [CutFlowBridgeSettingController::class, 'show'])->middleware('permission:settings.view');
        Route::put('/cutflow-bridge-settings', [CutFlowBridgeSettingController::class, 'update'])->middleware('permission:settings.edit');

        Route::get('/supplier-countries', [SupplierController::class, 'countries'])->middleware('permission:inventory.view');
        Route::get('/supplier-statistics', [SupplierController::class, 'statistics'])->middleware('permission:inventory.view');
        Route::get('/suppliers/{supplier}/products', [SupplierController::class, 'products'])->middleware('permission:inventory.view');
        Route::get('/suppliers/{supplier}/contacts', [SupplierController::class, 'contacts'])->middleware('permission:inventory.view');
        Route::get('/suppliers/{supplier}/low-stock-report', [SupplierController::class, 'lowStockReport'])->middleware('permission:inventory.view');
        Route::post('/suppliers/bulk-action', [SupplierController::class, 'bulkAction'])->middleware('permission:inventory.edit');

        // Products
        Route::apiResource('products', ProductController::class)
            ->middlewareFor(['index', 'show'], 'permission:inventory.view')
            ->middlewareFor('store', 'permission:inventory.create')
            ->middlewareFor('update', 'permission:inventory.edit')
            ->middlewareFor('destroy', 'permission:inventory.delete');
        Route::post('/products/refresh-statuses', [ProductController::class, 'refreshAllStatuses'])->middleware('permission:inventory.edit');
        Route::put('/products/{product}/configurator-specs', [ProductController::class, 'updateConfiguratorSpecs'])->middleware('permission:inventory.edit');
        Route::post('/products/{product}/adjust', [ProductController::class, 'adjustInventory'])->middleware('permission:inventory.adjust');
        Route::post('/products/{product}/issue-to-job', [ProductController::class, 'issueToJob'])->middleware('permission:inventory.adjust,jobs.manage-transactions');
        Route::get('/products/{product}/calculate-reorder', [ProductController::class, 'calculateReorderPoint'])->middleware('permission:inventory.view');
        Route::post('/products/{product}/photo', [ProductController::class, 'uploadPhoto'])->middleware('permission:inventory.edit');
        Route::delete('/products/{product}/photo', [ProductController::class, 'deletePhoto'])->middleware('permission:inventory.edit');
        Route::get('/finish-codes', [ProductController::class, 'getFinishCodes'])->middleware('permission:inventory.view');
        Route::get('/unit-of-measures', [ProductController::class, 'getUnitOfMeasures'])->middleware('permission:inventory.view');

        // Inventory Locations
        Route::get('/products/{product}/locations', [InventoryLocationController::class, 'index'])->middleware('permission:inventory.view');
        Route::post('/products/{product}/locations', [InventoryLocationController::class, 'store'])->middleware('permission:inventory.edit');
        Route::put('/products/{product}/locations/{location}', [InventoryLocationController::class, 'update'])->middleware('permission:inventory.edit');
        Route::delete('/products/{product}/locations/{location}', [InventoryLocationController::class, 'destroy'])->middleware('permission:inventory.edit');
        Route::post('/products/{product}/locations/transfer', [InventoryLocationController::class, 'transfer'])->middleware('permission:inventory.edit');
        Route::post('/products/{product}/locations/{location}/adjust', [InventoryLocationController::class, 'adjust'])->middleware('permission:inventory.adjust');
        Route::get('/products/{product}/locations/statistics', [InventoryLocationController::class, 'statistics'])->middleware('permission:inventory.view');
        Route::get('/locations', [InventoryLocationController::class, 'getAllLocations'])->middleware('permission:inventory.view');
        Route::get('/locations/products-without-storage', [InventoryLocationController::class, 'productsWithoutStorageLocation'])->middleware('permission:inventory.view');

        // Box labels: parts packed in a box, not tied to a storage location (shipment / location optional).
        $bl = \App\Http\Controllers\Api\BoxLabelController::class;
        Route::get('/box-labels', [$bl, 'index'])->middleware('permission:inventory.view');
        Route::post('/box-labels', [$bl, 'store'])->middleware('permission:inventory.edit,box_labels.manage');
        Route::get('/box-labels/{id}/pdf', [$bl, 'pdf'])->middleware('permission:inventory.view');
        Route::post('/box-labels/{id}/print', [$bl, 'print'])->middleware('permission:inventory.view');
        Route::get('/box-labels/{id}', [$bl, 'show'])->middleware('permission:inventory.view');
        Route::put('/box-labels/{id}', [$bl, 'update'])->middleware('permission:inventory.edit,box_labels.manage');
        Route::delete('/box-labels/{id}', [$bl, 'destroy'])->middleware('permission:inventory.edit,box_labels.manage');
        Route::post('/box-labels/{id}/found', [$bl, 'found'])->middleware('permission:inventory.edit,box_labels.manage');
        Route::post('/box-labels/{id}/write-off', [$bl, 'writeOff'])->middleware('permission:cycle-count.approve');

        // Storage Locations (Master Location Management)
        Route::get('/storage-locations-tree', [App\Http\Controllers\Api\StorageLocationController::class, 'tree'])->middleware('permission:inventory.view');
        Route::get('/storage-locations-stats', [App\Http\Controllers\Api\StorageLocationController::class, 'withStats'])->middleware('permission:inventory.view');
        Route::get('/storage-locations-names', [App\Http\Controllers\Api\StorageLocationController::class, 'locationNames'])->middleware('permission:inventory.view');
        Route::get('/storage-locations/bulk-shelf-labels-pdf', [App\Http\Controllers\Api\StorageLocationController::class, 'bulkShelfLabelsPdf'])->middleware('permission:inventory.view');
        Route::get('/storage-locations/{storageLocation}/shelf-label-pdf', [App\Http\Controllers\Api\StorageLocationController::class, 'shelfLabelPdf'])->middleware('permission:inventory.view');
        Route::post('/inventory-locations/transfer', [InventoryLocationController::class, 'transferToStorageLocation'])->middleware('permission:inventory.adjust');
        Route::post('/storage-locations/bulk-children', [App\Http\Controllers\Api\StorageLocationController::class, 'storeBulk'])->middleware('permission:inventory.create');
        Route::apiResource('storage-locations', App\Http\Controllers\Api\StorageLocationController::class)
            ->middlewareFor(['index', 'show'], 'permission:inventory.view')
            ->middlewareFor('store', 'permission:inventory.create')
            ->middlewareFor('update', 'permission:inventory.edit')
            ->middlewareFor('destroy', 'permission:inventory.delete');

        // Job Reservations
        Route::get('/products/{product}/reservations', [JobReservationController::class, 'index'])->middleware('permission:jobs.view');
        Route::get('/products/{product}/reservations/active', [JobReservationController::class, 'active'])->middleware('permission:jobs.view');
        Route::post('/products/{product}/reservations', [JobReservationController::class, 'store'])->middleware('permission:jobs.manage-reservations');
        Route::put('/products/{product}/reservations/{reservation}', [JobReservationController::class, 'update'])->middleware('permission:jobs.manage-reservations');
        Route::post('/products/{product}/reservations/{reservation}/fulfill', [JobReservationController::class, 'fulfill'])->middleware('permission:jobs.manage-reservations');
        Route::post('/products/{product}/reservations/{reservation}/release', [JobReservationController::class, 'release'])->middleware('permission:jobs.manage-reservations');
        Route::delete('/products/{product}/reservations/{reservation}', [JobReservationController::class, 'destroy'])->middleware('permission:jobs.manage-reservations');
        Route::get('/products/{product}/reservations/statistics', [JobReservationController::class, 'statistics'])->middleware('permission:jobs.view');
        Route::get('/jobs', [JobReservationController::class, 'getAllJobs'])->middleware('permission:jobs.view');

        // Inventory Transactions (Activity & Audit Trail)
        Route::get('/transactions', [InventoryTransactionController::class, 'index'])->middleware('permission:inventory.view');
        Route::post('/transactions/manual', [InventoryTransactionController::class, 'createManual'])->middleware('permission:inventory.create');
        Route::get('/transactions/{transaction}', [InventoryTransactionController::class, 'show'])->middleware('permission:inventory.view');
        Route::match(['put', 'patch'], '/transactions/{transaction}', [InventoryTransactionController::class, 'update'])->middleware('permission:inventory.transactions.manage');
        Route::delete('/transactions/{transaction}', [InventoryTransactionController::class, 'destroy'])->middleware('permission:inventory.transactions.manage');
        Route::get('/transactions-statistics', [InventoryTransactionController::class, 'statistics'])->middleware('permission:inventory.view');
        Route::get('/transactions-types', [InventoryTransactionController::class, 'types'])->middleware('permission:inventory.view');
        Route::get('/transactions-export', [InventoryTransactionController::class, 'export'])->middleware('permission:reports.export');
        Route::get('/transactions-recent', [InventoryTransactionController::class, 'recentActivity'])->middleware('permission:inventory.view');
        Route::get('/transactions-timeline', [InventoryTransactionController::class, 'timeline'])->middleware('permission:inventory.view');
        Route::get('/products/{product}/transactions', [InventoryTransactionController::class, 'productTransactions'])->middleware('permission:inventory.view');

        // Configurator & BOM (Required Parts)
        Route::get('/products/{product}/required-parts', [RequiredPartsController::class, 'index'])->middleware('permission:inventory.view');
        Route::post('/products/{product}/required-parts', [RequiredPartsController::class, 'store'])->middleware('permission:inventory.edit');
        Route::put('/products/{product}/required-parts/{requiredPart}', [RequiredPartsController::class, 'update'])->middleware('permission:inventory.edit');
        Route::delete('/products/{product}/required-parts/{requiredPart}', [RequiredPartsController::class, 'destroy'])->middleware('permission:inventory.edit');
        Route::get('/products/{product}/bom-explosion', [RequiredPartsController::class, 'explosion'])->middleware('permission:inventory.view');
        Route::get('/products/{product}/bom-availability', [RequiredPartsController::class, 'checkAvailability'])->middleware('permission:inventory.view');
        Route::post('/products/{product}/required-parts/sort-order', [RequiredPartsController::class, 'updateSortOrder'])->middleware('permission:inventory.edit');
        Route::get('/products/{product}/where-used', [RequiredPartsController::class, 'whereUsed'])->middleware('permission:inventory.view');

        // Reports & Analytics — all require reports.view; export/PDF/CSV routes
        // additionally require reports.export.
        Route::middleware('permission:reports.view')->group(function () {
            // Report endpoints are registered from config/reports.php (data => reports.view, export => reports.export)
            foreach (config('reports.reports') as $report) {
                foreach ($report['data'] as $uri => $action) {
                    Route::get("/reports/{$uri}", [$report['controller'], $action]);
                }
            }

            Route::middleware('permission:reports.export')->group(function () {
                Route::get('/reports/export', \App\Http\Controllers\Api\Reports\ReportExportController::class);
                foreach (config('reports.reports') as $report) {
                    foreach ($report['export'] as $uri => $action) {
                        Route::get("/reports/{$uri}", [$report['controller'], $action]);
                    }
                }
            });
        });

        // Purchase Orders
        Route::apiResource('purchase-orders', PurchaseOrderController::class)
            ->middlewareFor(['index', 'show'], 'permission:orders.view')
            ->middlewareFor('store', ['permission:orders.create', 'permission:pricing.view'])
            ->middlewareFor('update', ['permission:orders.edit', 'permission:pricing.view'])
            ->middlewareFor('destroy', 'permission:orders.delete');
        Route::post('/purchase-orders/{purchaseOrder}/submit', [PurchaseOrderController::class, 'submit'])->middleware('permission:orders.submit');
        Route::post('/purchase-orders/{purchaseOrder}/approve', [PurchaseOrderController::class, 'approve'])->middleware('permission:orders.approve');
        Route::post('/purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])->middleware('permission:orders.receive');
        Route::post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->middleware('permission:orders.edit');
        Route::patch('/purchase-orders/{purchaseOrder}/job', [PurchaseOrderController::class, 'updateJob'])->middleware('permission:orders.edit');
        Route::post('/purchase-orders/{purchaseOrder}/items', [PurchaseOrderController::class, 'addItem'])->middleware(['permission:orders.edit', 'permission:pricing.view']);
        Route::patch('/purchase-orders/{purchaseOrder}/items/{item}', [PurchaseOrderController::class, 'updateItem'])->middleware(['permission:orders.edit', 'permission:pricing.view']);
        Route::delete('/purchase-orders/{purchaseOrder}/items/{item}', [PurchaseOrderController::class, 'removeItem'])->middleware('permission:orders.edit');
        Route::get('/purchase-orders/{purchaseOrder}/ez-estimate-export', [PurchaseOrderController::class, 'exportEzEstimate'])->middleware(['permission:orders.view', 'permission:pricing.view']);
        Route::get('/purchase-orders/{purchaseOrder}/pdf', [PurchaseOrderController::class, 'exportPdf'])->middleware(['permission:orders.view', 'permission:pricing.view']);
        Route::get('/purchase-orders-open', [PurchaseOrderController::class, 'open'])->middleware('permission:orders.view');
        Route::get('/purchase-orders-statistics', [PurchaseOrderController::class, 'statistics'])->middleware('permission:orders.view');
        Route::get('/purchase-orders-eligible-approvers', [PurchaseOrderController::class, 'eligibleApprovers'])->middleware('permission:orders.edit');

        // Cycle Counting
        Route::apiResource('cycle-counts', CycleCountController::class)
            ->middlewareFor(['index', 'show'], 'permission:cycle-count.view')
            ->middlewareFor(['store', 'update', 'destroy'], 'permission:cycle-count.create');
        Route::post('/cycle-counts/{cycleCountSession}/start', [CycleCountController::class, 'start'])->middleware('permission:cycle-count.create');
        Route::post('/cycle-counts/{cycleCountSession}/record-count', [CycleCountController::class, 'recordCount'])->middleware('permission:cycle-count.record');
        Route::get('/cycle-counts/{cycleCountSession}/scan-box', [CycleCountController::class, 'scanBox'])->middleware('permission:cycle-count.record');
        Route::post('/cycle-counts/{cycleCountSession}/boxes/{box}/result', [CycleCountController::class, 'recordBox'])->middleware('permission:cycle-count.record');
        Route::post('/cycle-counts/{cycleCountSession}/boxes/{box}/place', [CycleCountController::class, 'placeBox'])->middleware('permission:cycle-count.record');
        Route::post('/cycle-counts/{cycleCountSession}/approve-variances', [CycleCountController::class, 'approveVariances'])->middleware('permission:cycle-count.approve');
        Route::post('/cycle-counts/{cycleCountSession}/complete', [CycleCountController::class, 'complete'])->middleware('permission:cycle-count.complete');
        Route::post('/cycle-counts/{cycleCountSession}/cancel', [CycleCountController::class, 'cancel'])->middleware('permission:cycle-count.cancel');
        Route::get('/cycle-counts/{cycleCountSession}/variance-report', [CycleCountController::class, 'varianceReport'])->middleware('permission:cycle-count.view');
        Route::get('/cycle-counts/{cycleCountSession}/pdf', [CycleCountController::class, 'generatePdf'])->middleware('permission:cycle-count.export');
        Route::get('/cycle-counts-active', [CycleCountController::class, 'active'])->middleware('permission:cycle-count.view');
        Route::get('/cycle-counts-coverage', [CycleCountController::class, 'coverage'])->middleware('permission:cycle-count.view');
        Route::get('/cycle-counts-statistics', [CycleCountController::class, 'statistics'])->middleware('permission:cycle-count.view');

        // Orders
        Route::apiResource('orders', OrderController::class)
            ->middlewareFor(['index', 'show'], 'permission:orders.view')
            ->middlewareFor('store', 'permission:orders.create')
            ->middlewareFor('update', 'permission:orders.edit')
            ->middlewareFor('destroy', 'permission:orders.delete');
        Route::post('/orders/{order}/commit', [OrderController::class, 'commitInventory'])->middleware('permission:orders.edit');
        Route::post('/orders/{order}/release', [OrderController::class, 'releaseInventory'])->middleware('permission:orders.edit');
        Route::post('/orders/{order}/ship', [OrderController::class, 'shipOrder'])->middleware('permission:orders.edit');

        // Import/Export
        Route::post('/import/products', [ImportExportController::class, 'importProducts'])->middleware(['permission:inventory.create', 'permission:pricing.view']);
        Route::get('/export/products', [ImportExportController::class, 'exportProducts'])->middleware('permission:reports.export');
        Route::get('/export/template', [ImportExportController::class, 'downloadTemplate'])->middleware('permission:inventory.create');

        // Maintenance
        Route::get('/maintenance/dashboard', [MaintenanceController::class, 'dashboard'])->middleware('permission:maintenance.view');
        Route::get('/maintenance/upcoming-tasks', [MaintenanceController::class, 'upcomingTasks'])->middleware('permission:maintenance.view');
        Route::get('/maintenance/recent-records', [MaintenanceController::class, 'recentRecords'])->middleware('permission:maintenance.view');
        Route::get('/maintenance/consumables', [MaintenanceController::class, 'consumables'])->middleware('permission:maintenance.view');
        Route::get('/maintenance/service-history/pdf', [MaintenanceController::class, 'serviceHistoryPdf'])->middleware('permission:maintenance.view');

        // Machines
        Route::apiResource('machines', MachineController::class)
            ->middlewareFor(['index', 'show'], 'permission:maintenance.view')
            ->middlewareFor(['store', 'update', 'destroy'], 'permission:maintenance.manage');
        Route::get('/machine-types', [MachineController::class, 'getTypes'])->middleware('permission:maintenance.view');

        // Calibrations
        Route::apiResource('calibrations', \App\Http\Controllers\Api\MachineCalibrationController::class)
            ->middlewareFor(['index', 'show'], 'permission:maintenance.view')
            ->middlewareFor(['store', 'update', 'destroy'], 'permission:maintenance.manage');
        Route::middleware('permission:maintenance.manage')->group(function () {
            Route::post('/calibrations/{calibration}/runs', [\App\Http\Controllers\Api\MachineCalibrationController::class, 'storeRun']);
            Route::put('/calibrations/{calibration}/runs/{runId}', [\App\Http\Controllers\Api\MachineCalibrationController::class, 'updateRun'])->whereNumber('runId');
            Route::delete('/calibrations/{calibration}/runs/{runId}', [\App\Http\Controllers\Api\MachineCalibrationController::class, 'destroyRun'])->whereNumber('runId');
        });

        // Assets
        Route::apiResource('assets', AssetController::class)
            ->middlewareFor(['index', 'show'], 'permission:maintenance.view')
            ->middlewareFor(['store', 'update', 'destroy'], 'permission:maintenance.manage');

        // Maintenance Tasks
        Route::apiResource('maintenance-tasks', MaintenanceTaskController::class)
            ->middlewareFor(['index', 'show'], 'permission:maintenance.view')
            ->middlewareFor(['store', 'update', 'destroy'], 'permission:maintenance.manage');

        // Maintenance Records
        Route::apiResource('maintenance-records', MaintenanceRecordController::class)
            ->middlewareFor(['index', 'show'], 'permission:maintenance.view')
            ->middlewareFor(['store', 'update', 'destroy'], 'permission:maintenance.manage');

        // Machine Tooling
        Route::get('/machine-tooling/inventory', [MachineToolingController::class, 'inventory'])->middleware('permission:maintenance.view');
        Route::get('/machine-tooling/all', [MachineToolingController::class, 'all'])->middleware('permission:maintenance.view');
        Route::get('/machine-tooling/statistics', [MachineToolingController::class, 'statistics'])->middleware('permission:maintenance.view');
        Route::get('/machine-tooling/tool-life-units', [MachineToolingController::class, 'toolLifeUnits'])->middleware('permission:maintenance.view');
        Route::get('/machine-tooling/tool-types', [MachineToolingController::class, 'toolTypes'])->middleware('permission:maintenance.view');
        Route::get('/machines/{machine}/tooling', [MachineToolingController::class, 'index'])->middleware('permission:maintenance.view');
        Route::post('/machines/{machine}/tooling', [MachineToolingController::class, 'store'])->middleware('permission:maintenance.manage');
        Route::get('/machines/{machine}/tooling/compatible-tools', [MachineToolingController::class, 'compatibleTools'])->middleware('permission:maintenance.view');
        Route::get('/machine-tooling/{id}', [MachineToolingController::class, 'show'])->middleware('permission:maintenance.view');
        Route::put('/machine-tooling/{id}/update-life', [MachineToolingController::class, 'updateToolLife'])->middleware('permission:maintenance.manage');
        Route::post('/machine-tooling/{id}/replace', [MachineToolingController::class, 'replace'])->middleware('permission:maintenance.manage');
        Route::post('/machine-tooling/{id}/remove', [MachineToolingController::class, 'remove'])->middleware('permission:maintenance.manage');

        // Business Jobs (Project Management)
        Route::apiResource('business-jobs', BusinessJobController::class)
            ->middlewareFor(['index', 'show'], 'permission:jobs.view')
            ->middlewareFor('store', 'permission:jobs.create')
            ->middlewareFor('update', 'permission:jobs.edit')
            ->middlewareFor('destroy', 'permission:jobs.delete');

        // Job-specific Work Orders (Fabrication)
        Route::get('/business-jobs/{jobId}/work-orders', [BusinessJobController::class, 'getWorkOrders'])->middleware('permission:jobs.view');

        // Job-specific Transactions
        Route::get('/business-jobs/{jobId}/transactions', [BusinessJobController::class, 'getTransactions'])->middleware('permission:jobs.view');
        Route::post('/business-jobs/{jobId}/transactions', [BusinessJobController::class, 'createTransaction'])->middleware('permission:jobs.manage-transactions');

        // Job-specific Reservations
        Route::get('/business-jobs/{jobId}/reservations', [BusinessJobController::class, 'getReservations'])->middleware('permission:jobs.view');
        Route::post('/business-jobs/{jobId}/reservations', [BusinessJobController::class, 'createReservation'])->middleware('permission:jobs.manage-reservations');
        Route::get('/business-jobs/{jobId}/reservations/{reservationId}', [BusinessJobController::class, 'getReservation'])->middleware('permission:jobs.view');
        Route::post('/business-jobs/{jobId}/reservations/{reservationId}/status', [BusinessJobController::class, 'updateReservationStatus'])->middleware('permission:jobs.manage-reservations');
        Route::delete('/business-jobs/{jobId}/reservations/{reservationId}', [BusinessJobController::class, 'deleteReservation'])->middleware('permission:jobs.manage-reservations');

        // Job-specific Documents (SOF / EZ Estimate / PO / Other — storage only)
        Route::get('/business-jobs/{jobId}/documents', [\App\Http\Controllers\Api\JobDocumentController::class, 'index'])->middleware('permission:jobs.documents.view');
        Route::get('/business-jobs/{jobId}/documents/{documentId}/download', [\App\Http\Controllers\Api\JobDocumentController::class, 'download'])->middleware('permission:jobs.documents.view');
        Route::post('/business-jobs/{jobId}/documents', [\App\Http\Controllers\Api\JobDocumentController::class, 'store'])->middleware('permission:jobs.documents.manage');
        Route::delete('/business-jobs/{jobId}/documents/{documentId}', [\App\Http\Controllers\Api\JobDocumentController::class, 'destroy'])->middleware('permission:jobs.documents.manage');

        // Shipments + pre/post-delivery inspections. Specific routes before {id}.
        $sh = \App\Http\Controllers\Api\ShipmentController::class;
        $st = \App\Http\Controllers\Api\ShipmentTypeController::class;
        $sr = \App\Http\Controllers\Api\ShipmentRequestController::class;
        Route::get('/shipment-requests', [$sr, 'index'])->middleware('permission:shipments.view');
        Route::post('/shipment-requests', [$sr, 'store'])->middleware('permission:shipments.request');
        Route::post('/shipment-requests/reschedule', [$sr, 'reschedule'])->middleware('permission:shipments.request');
        Route::post('/shipment-requests/{id}/approve', [$sr, 'approve'])->middleware('permission:shipments.approve');
        Route::post('/shipment-requests/{id}/reject', [$sr, 'reject'])->middleware('permission:shipments.approve');
        Route::post('/shipment-requests/{id}/withdraw', [$sr, 'withdraw'])->middleware('permission:shipments.request');
        Route::get('/shipments', [$sh, 'index'])->middleware('permission:shipments.view');
        Route::get('/shipments/queue', [$sh, 'queue'])->middleware('permission:shipments.view');
        Route::get('/shipments/locations', [$sh, 'locations'])->middleware('permission:shipments.view');
        Route::get('/shipments/address-search', [$sh, 'addressSearch'])->middleware(['permission:shipments.manage,settings.edit', 'throttle:30,1']);
        // Shipping address book (Admin > Shipping Settings).
        $slc = \App\Http\Controllers\Api\ShipmentLocationController::class;
        Route::get('/shipment-locations', [$slc, 'index'])->middleware('permission:settings.edit');
        Route::post('/shipment-locations', [$slc, 'store'])->middleware('permission:settings.edit');
        Route::put('/shipment-locations/{id}', [$slc, 'update'])->middleware('permission:settings.edit');
        Route::delete('/shipment-locations/{id}', [$slc, 'destroy'])->middleware('permission:settings.edit');
        Route::get('/shipments/job-options', [$sh, 'jobOptions'])->middleware('permission:shipments.view');
        $se = \App\Http\Controllers\Api\ShipmentElevationController::class;
        Route::get('/shipments/unscheduled', [$se, 'unscheduled'])->middleware('permission:shipments.view');
        Route::get('/work-orders/{id}/shipments', [$se, 'forWorkOrder'])->middleware('permission:shipments.view');
        Route::post('/shipments/elevations/previously-delivered', [$se, 'previouslyDelivered'])->middleware('permission:shipments.manage');
        Route::post('/shipments', [$sh, 'store'])->middleware('permission:shipments.manage');
        Route::get('/shipments/{id}/report', [$sh, 'report'])->middleware('permission:shipments.view');
        Route::get('/shipments/{id}', [$sh, 'show'])->middleware('permission:shipments.view');
        Route::put('/shipments/{id}', [$sh, 'update'])->middleware('permission:shipments.manage');
        Route::delete('/shipments/{id}', [$sh, 'destroy'])->middleware('permission:shipments.manage');
        Route::patch('/shipments/{id}/schedule', [$sh, 'schedule'])->middleware('permission:shipments.manage');
        Route::post('/shipments/{id}/picked-up', [$sh, 'markPickedUp'])->middleware('permission:shipments.manage');
        Route::post('/shipments/{id}/reopen-pickup', [$sh, 'reopenPickup'])->middleware('permission:shipments.manage');
        Route::get('/shipments/{id}/elevations', [$se, 'index'])->middleware('permission:shipments.view');
        Route::put('/shipments/{id}/elevations', [$se, 'sync'])->middleware('permission:shipments.manage');
        Route::patch('/shipments/{id}/elevations/{elevationId}', [$se, 'flag'])->middleware('permission:shipments.manage');
        Route::post('/shipments/{id}/split', [$se, 'split'])->middleware('permission:shipments.manage');
        Route::post('/shipments/{id}/cancel', [$sh, 'cancel'])->middleware('permission:shipments.manage');
        Route::post('/shipments/{id}/ship', [$sh, 'ship'])->middleware('permission:shipments.manage');
        Route::post('/shipments/{id}/verify', [$sh, 'verify'])->middleware('permission:shipments.manage');
        Route::post('/shipments/{id}/documents', [$sh, 'uploadDocuments'])->middleware(['permission:shipments.manage', 'throttle:60,1']);
        Route::get('/shipments/{shipmentId}/documents/{docId}', [$sh, 'document'])->middleware('permission:shipments.view');
        Route::delete('/shipments/{shipmentId}/documents/{docId}', [$sh, 'deleteDocument'])->middleware('permission:shipments.manage');
        Route::post('/shipments/{id}/pre-inspection', [$sh, 'preInspection'])->middleware('permission:shipments.inspect');
        Route::post('/shipments/{id}/post-inspection', [$sh, 'postInspection'])->middleware('permission:shipments.inspect');
        Route::get('/shipments/{shipmentId}/photos/{photoId}', [$sh, 'photo'])->middleware('permission:shipments.view');
        Route::get('/shipments/{shipmentId}/inspections/{inspectionId}/signature', [$sh, 'signature'])->middleware('permission:shipments.view');
        $sc = \App\Http\Controllers\Api\ShipmentCriterionController::class;
        Route::get('/shipment-criteria', [$sc, 'index'])->middleware('permission:shipments.view');
        Route::get('/shipment-criteria/tag-options', [$sc, 'tagOptions'])->middleware('permission:shipments.view');
        Route::post('/shipment-criteria/reorder', [$sc, 'reorder'])->middleware('permission:shipments.types.manage');
        Route::post('/shipment-criteria', [$sc, 'store'])->middleware('permission:shipments.types.manage');
        Route::put('/shipment-criteria/{id}', [$sc, 'update'])->middleware('permission:shipments.types.manage');
        Route::delete('/shipment-criteria/{id}', [$sc, 'destroy'])->middleware('permission:shipments.types.manage');
        Route::get('/shipment-types', [$st, 'index'])->middleware('permission:shipments.view');
        Route::post('/shipment-types', [$st, 'store'])->middleware('permission:shipments.types.manage');
        Route::put('/shipment-types/{id}', [$st, 'update'])->middleware('permission:shipments.types.manage');
        Route::delete('/shipment-types/{id}', [$st, 'destroy'])->middleware('permission:shipments.types.manage');

        // Field & Fleet Assets (vehicles, trailers, swing stages, gang boxes...). Separate from the
        // shop maintenance module above; field crews use the separate field app, synced via DB.
        $fleet = \App\Http\Controllers\Api\FleetController::class;
        $fa = \App\Http\Controllers\Api\FieldAssetController::class;
        $fm = \App\Http\Controllers\Api\FieldAssetMaintenanceController::class;
        $fr = \App\Http\Controllers\Api\FieldAssetRecordsController::class;
        $fd = \App\Http\Controllers\Api\FieldAssetDocumentController::class;

        Route::get('/fleet/dashboard', [$fleet, 'dashboard'])->middleware('permission:fleet.view');
        Route::get('/fleet/upcoming', [$fleet, 'upcoming'])->middleware('permission:fleet.view');
        Route::get('/fleet/inbox', [$fleet, 'inbox'])->middleware('permission:fleet.manage');
        Route::post('/fleet/inbox/{id}/resolve', [$fleet, 'resolveInbox'])->middleware('permission:fleet.manage');
        Route::get('/field-asset-types', [$fleet, 'types'])->middleware('permission:fleet.view');
        Route::post('/field-asset-types', [$fleet, 'storeType'])->middleware('permission:fleet.manage');
        Route::put('/field-asset-types/{id}', [$fleet, 'updateType'])->middleware('permission:fleet.manage');
        Route::delete('/field-asset-types/{id}', [$fleet, 'destroyType'])->middleware('permission:fleet.manage');

        Route::get('/field-assets', [$fa, 'index'])->middleware('permission:fleet.view');
        Route::get('/field-assets/filter-options', [$fa, 'filterOptions'])->middleware('permission:fleet.view');
        Route::post('/field-assets', [$fa, 'store'])->middleware('permission:fleet.manage');
        Route::get('/field-assets/{id}', [$fa, 'show'])->middleware('permission:fleet.view');
        Route::put('/field-assets/{id}', [$fa, 'update'])->middleware('permission:fleet.manage');
        Route::delete('/field-assets/{id}', [$fa, 'destroy'])->middleware('permission:fleet.delete');
        Route::post('/field-assets/{id}/meter', [$fa, 'meter'])->middleware('permission:fleet.manage');
        Route::get('/field-assets/{id}/meter-readings', [$fa, 'meterHistory'])->middleware('permission:fleet.view');
        Route::post('/field-assets/{id}/status', [$fa, 'status'])->middleware('permission:fleet.manage');
        Route::get('/field-assets/{id}/timeline', [$fa, 'timeline'])->middleware('permission:fleet.view');

        Route::get('/field-assets/{assetId}/plans', [$fm, 'plans'])->middleware('permission:fleet.view');
        Route::post('/field-assets/{assetId}/plans', [$fm, 'storePlan'])->middleware('permission:fleet.manage');
        Route::post('/field-assets/{assetId}/plans/apply-template', [$fm, 'applyTemplate'])->middleware('permission:fleet.manage');
        Route::put('/field-asset-plans/{id}', [$fm, 'updatePlan'])->middleware('permission:fleet.manage');
        Route::delete('/field-asset-plans/{id}', [$fm, 'destroyPlan'])->middleware('permission:fleet.manage');

        Route::get('/field-asset-work-orders', [$fm, 'index'])->middleware('permission:fleet.view');
        Route::post('/field-asset-work-orders', [$fm, 'store'])->middleware('permission:fleet.manage');
        Route::get('/field-asset-work-orders/{id}', [$fm, 'show'])->middleware('permission:fleet.view');
        Route::put('/field-asset-work-orders/{id}', [$fm, 'update'])->middleware('permission:fleet.manage');
        Route::post('/field-asset-work-orders/{id}/complete', [$fm, 'complete'])->middleware('permission:fleet.manage');
        Route::delete('/field-asset-work-orders/{id}', [$fm, 'destroy'])->middleware('permission:fleet.manage');

        Route::get('/field-assets/{assetId}/inspections', [$fr, 'inspections'])->middleware('permission:fleet.view');
        Route::get('/field-assets/{assetId}/inspection-checklist', [$fr, 'checklist'])->middleware('permission:fleet.view');
        Route::post('/field-assets/{assetId}/inspections', [$fr, 'storeInspection'])->middleware('permission:fleet.manage');
        Route::post('/field-asset-inspections/{id}/create-work-order', [$fr, 'createWorkOrderFromInspection'])->middleware('permission:fleet.manage');
        Route::get('/field-assets/{assetId}/compliance', [$fr, 'compliance'])->middleware('permission:fleet.view');
        Route::post('/field-assets/{assetId}/compliance', [$fr, 'storeCompliance'])->middleware('permission:fleet.manage');
        Route::put('/field-asset-compliance/{id}', [$fr, 'updateCompliance'])->middleware('permission:fleet.manage');
        Route::delete('/field-asset-compliance/{id}', [$fr, 'destroyCompliance'])->middleware('permission:fleet.manage');

        Route::get('/field-assets/{assetId}/documents', [$fd, 'index'])->middleware('permission:fleet.view');
        Route::get('/field-assets/{assetId}/documents/{documentId}/download', [$fd, 'download'])->middleware('permission:fleet.view');
        Route::post('/field-assets/{assetId}/documents', [$fd, 'store'])->middleware('permission:fleet.documents.manage');
        Route::delete('/field-assets/{assetId}/documents/{documentId}', [$fd, 'destroy'])->middleware('permission:fleet.documents.manage');

        // Door/Frame Configurator
        Route::get('/door-frame-configurations', [DoorFrameConfigurationController::class, 'index'])->middleware('permission:configurator.view');
        Route::post('/door-frame-configurations', [DoorFrameConfigurationController::class, 'store'])->middleware('permission:configurator.edit');
        Route::post('/door-frame-configurations/import-schedule', [\App\Http\Controllers\Api\DoorScheduleImportController::class, 'store'])->middleware('permission:configurator.edit');
        Route::get('/door-frame-configurations/{id}', [DoorFrameConfigurationController::class, 'show'])->middleware('permission:configurator.view');
        Route::put('/door-frame-configurations/{id}', [DoorFrameConfigurationController::class, 'update'])->middleware('permission:configurator.edit');
        Route::delete('/door-frame-configurations/{id}', [DoorFrameConfigurationController::class, 'destroy'])->middleware('permission:configurator.delete');
        Route::post('/door-frame-configurations/{id}/duplicate', [DoorFrameConfigurationController::class, 'duplicate'])->middleware('permission:configurator.edit');
        Route::post('/door-frame-configurations/{id}/unlink', [DoorFrameConfigurationController::class, 'unlink'])->middleware('permission:configurator.edit');
        Route::post('/door-frame-configurations/{id}/merge-pair', [DoorFrameConfigurationController::class, 'mergePair'])->middleware('permission:configurator.edit');
        Route::put('/door-frame-configurations/{id}/opening-specs', [DoorFrameConfigurationController::class, 'updateOpeningSpecs'])->middleware('permission:configurator.edit');
        Route::put('/door-frame-configurations/{id}/frame-config', [DoorFrameConfigurationController::class, 'updateFrameConfig'])->middleware('permission:configurator.edit');
        Route::put('/door-frame-configurations/{id}/frame-parts', [DoorFrameConfigurationController::class, 'updateFrameParts'])->middleware('permission:configurator.edit');
        Route::post('/door-frame-configurations/{id}/frame-parts/generate', [DoorFrameConfigurationController::class, 'generateFrameParts'])->middleware('permission:configurator.edit');
        Route::put('/door-frame-configurations/{id}/frame-parts/{partId}', [DoorFrameConfigurationController::class, 'updateFramePart'])->middleware('permission:configurator.edit');
        Route::delete('/door-frame-configurations/{id}/frame-parts/{partId}', [DoorFrameConfigurationController::class, 'destroyFramePart'])->middleware('permission:configurator.edit');
        Route::put('/door-frame-configurations/{id}/door-config', [DoorFrameConfigurationController::class, 'updateDoorConfig'])->middleware('permission:configurator.edit');
        Route::post('/door-frame-configurations/{id}/door-parts/generate', [DoorFrameConfigurationController::class, 'generateDoorParts'])->middleware('permission:configurator.edit');
        Route::put('/door-frame-configurations/{id}/door-parts/{partId}', [DoorFrameConfigurationController::class, 'updateDoorPart'])->middleware('permission:configurator.edit');
        Route::delete('/door-frame-configurations/{id}/door-parts/{partId}', [DoorFrameConfigurationController::class, 'destroyDoorPart'])->middleware('permission:configurator.edit');

        // Hardware library links + BOM
        Route::post('/door-frame-configurations/{id}/hardware-links', [DoorFrameConfigurationController::class, 'addHardwareLink'])->middleware('permission:configurator.edit');
        Route::put('/door-frame-configurations/{id}/hardware-links/{linkId}', [DoorFrameConfigurationController::class, 'updateHardwareLink'])->middleware('permission:configurator.edit');
        Route::put('/door-frame-configurations/{id}/hardware-links/{linkId}/values', [DoorFrameConfigurationController::class, 'updateHardwareLinkValues'])->middleware('permission:configurator.edit');
        Route::delete('/door-frame-configurations/{id}/hardware-links/{linkId}', [DoorFrameConfigurationController::class, 'destroyHardwareLink'])->middleware('permission:configurator.edit');
        Route::get('/door-frame-configurations/{id}/hardware-values', [DoorFrameConfigurationController::class, 'resolvedHardwareValues'])->middleware('permission:configurator.view');
        Route::get('/door-frame-configurations/{id}/rule-status', [DoorFrameConfigurationController::class, 'ruleStatus'])->middleware('permission:configurator.view');
        Route::post('/door-frame-configurations/{id}/hardware-parts/generate', [DoorFrameConfigurationController::class, 'generateHardwareParts'])->middleware('permission:configurator.edit');
        Route::put('/door-frame-configurations/{id}/hardware-parts/{partId}', [DoorFrameConfigurationController::class, 'updateHardwarePart'])->middleware('permission:configurator.edit');
        Route::delete('/door-frame-configurations/{id}/hardware-parts/{partId}', [DoorFrameConfigurationController::class, 'destroyHardwarePart'])->middleware('permission:configurator.edit');
        Route::get('/door-frame-configurations/{id}/material-consumption', [DoorFrameConfigurationController::class, 'materialConsumption'])->middleware('permission:configurator.view');
        Route::get('/door-frame-configurations/{id}/cost/export', [DoorFrameConfigurationController::class, 'exportCostPdf'])->middleware(['permission:configurator.view', 'permission:pricing.view']);
        Route::get('/door-frame-configurations/{id}/cost', [DoorFrameConfigurationController::class, 'cost'])->middleware(['permission:configurator.view', 'permission:pricing.view']);
        Route::post('/door-frame-configurations/{id}/reserve',[DoorFrameConfigurationController::class, 'reserveConfiguration'])->middleware('permission:configurator.release');
        Route::post('/door-frame-configurations/{id}/unreserve', [DoorFrameConfigurationController::class, 'unreserveConfiguration'])->middleware('permission:configurator.release');
        Route::get('/door-frame-configurations/{id}/release-preflight', [DoorFrameConfigurationController::class, 'releasePreflight'])->middleware('permission:configurator.view');
        Route::post('/door-frame-configurations/{id}/release', [DoorFrameConfigurationController::class, 'release'])->middleware('permission:configurator.release');
        Route::post('/door-frame-configurations/{id}/pre-release', [DoorFrameConfigurationController::class, 'preRelease'])->middleware('permission:configurator.release');
        Route::post('/door-frame-configurations/{id}/undo-pre-release', [DoorFrameConfigurationController::class, 'undoPreRelease'])->middleware('permission:configurator.release');
        Route::post('/door-frame-configurations/{id}/assign-work-order', [DoorFrameConfigurationController::class, 'assignWorkOrder'])->middleware('permission:configurator.release');
        Route::post('/door-frame-configurations/{id}/cut-release', [DoorFrameConfigurationController::class, 'cutRelease'])->middleware('permission:configurator.release');
        Route::put('/door-frame-configurations/{id}/cutflow-options', [DoorFrameConfigurationController::class, 'updateCutflowOptions'])->middleware('permission:configurator.release');
        Route::post('/door-frame-configurations/{id}/unrelease', [DoorFrameConfigurationController::class, 'unrelease'])->middleware('permission:configurator.release');
        Route::post('/door-frame-configurations/{id}/create-reservation', [DoorFrameConfigurationController::class, 'createReservation'])->middleware('permission:configurator.release');
        Route::get('/door-frame-configurations/{id}/export-pdf', [DoorFrameConfigurationController::class, 'exportPdf'])->middleware('permission:configurator.view');
        Route::get('/door-frame-configurations/{id}/export-csv', [DoorFrameConfigurationController::class, 'exportCsv'])->middleware('permission:configurator.view');

        // Door fabrication labels (label data; sheet layout lives in the /config/labels page)
        Route::get('/config/labels/sources', [\App\Http\Controllers\Api\DoorLabelController::class, 'sources'])->middleware('permission:configurator.view');
        Route::get('/config/labels/pdf', [\App\Http\Controllers\Api\DoorLabelController::class, 'pdf'])->middleware('permission:configurator.view');
        Route::post('/config/labels/print', [\App\Http\Controllers\Api\DoorLabelController::class, 'print'])->middleware('permission:configurator.view');
        Route::get('/config/labels', [\App\Http\Controllers\Api\DoorLabelController::class, 'index'])->middleware('permission:configurator.view');

        // Fabricator package (door/frame sheets + cut list / stock / BOM / field-install) and its layout template
        Route::get('/config/package/sources', [\App\Http\Controllers\Api\PackageReportController::class, 'sources'])->middleware('permission:configurator.view');
        Route::get('/config/package', [\App\Http\Controllers\Api\PackageReportController::class, 'show'])->middleware('permission:configurator.view');
        Route::get('/config/package/templates-pdf', [\App\Http\Controllers\Api\PackageReportController::class, 'templatesPdf'])->middleware('permission:configurator.view');
        Route::get('/config/package/cut-list-csv', [\App\Http\Controllers\Api\PackageReportController::class, 'cutListCsv'])->middleware('permission:configurator.view');
        Route::get('/config/pdf-templates', [\App\Http\Controllers\Api\PackageReportController::class, 'templates'])->middleware('permission:configurator.view');
        Route::put('/config/pdf-templates/{type}', [\App\Http\Controllers\Api\PackageReportController::class, 'updateTemplate'])->middleware('permission:configurator.catalog.manage');

        // Configurator Catalog (frame systems / series / profiles / components / fasteners)
        Route::get('/config/catalog/tree', [ConfiguratorCatalogController::class, 'tree'])->middleware('permission:configurator.view');

        Route::post('/config/frame-systems', [ConfiguratorCatalogController::class, 'storeSystem'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/frame-systems/{id}', [ConfiguratorCatalogController::class, 'updateSystem'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/frame-systems/{id}', [ConfiguratorCatalogController::class, 'destroySystem'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/frame-series', [ConfiguratorCatalogController::class, 'storeSeries'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/frame-series/{id}', [ConfiguratorCatalogController::class, 'updateSeries'])->middleware('permission:configurator.catalog.manage');
        Route::post('/config/frame-series/{id}/duplicate', [ConfiguratorCatalogController::class, 'duplicateSeries'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/frame-series/{id}', [ConfiguratorCatalogController::class, 'destroySeries'])->middleware('permission:configurator.catalog.manage');

        // Frame series editor
        Route::get('/config/frame-series/{id}/editor', [\App\Http\Controllers\Api\FrameSeriesEditorController::class, 'show'])->middleware('permission:configurator.view');
        Route::put('/config/frame-series/{id}/profiles', [\App\Http\Controllers\Api\FrameSeriesEditorController::class, 'saveProfiles'])->middleware('permission:configurator.catalog.manage');
        Route::post('/config/frame-series-preview', [\App\Http\Controllers\Api\FrameSeriesEditorController::class, 'preview'])->middleware('permission:configurator.view');
        Route::post('/config/frame-parts', [\App\Http\Controllers\Api\FrameSeriesEditorController::class, 'storePart'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/frame-profiles', [ConfiguratorCatalogController::class, 'storeProfile'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/frame-profiles/{id}', [ConfiguratorCatalogController::class, 'updateProfile'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/frame-profiles/{id}', [ConfiguratorCatalogController::class, 'destroyProfile'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/frame-components', [ConfiguratorCatalogController::class, 'storeComponent'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/frame-components/{id}', [ConfiguratorCatalogController::class, 'updateComponent'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/frame-components/{id}', [ConfiguratorCatalogController::class, 'destroyComponent'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/frame-fasteners', [ConfiguratorCatalogController::class, 'storeFastener'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/frame-fasteners/{id}', [ConfiguratorCatalogController::class, 'updateFastener'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/frame-fasteners/{id}', [ConfiguratorCatalogController::class, 'destroyFastener'])->middleware('permission:configurator.catalog.manage');

        // Configurator Admin: pick a setup and see the parts it would produce, plus the catalog behind it.
        Route::middleware('permission:configurator.catalog.manage')->prefix('config/admin')->group(function () {
            Route::get('/options', [\App\Http\Controllers\Api\ConfiguratorSetupController::class, 'options']);
            Route::post('/preview', [\App\Http\Controllers\Api\ConfiguratorSetupController::class, 'preview']);
            Route::get('/missing-parts', [\App\Http\Controllers\Api\ConfiguratorSetupController::class, 'missingParts']);
            Route::get('/mill-parts', [\App\Http\Controllers\Api\ConfiguratorSetupController::class, 'millParts']);
            Route::post('/mill-parts', [\App\Http\Controllers\Api\ConfiguratorSetupController::class, 'storeMillPart']);
            Route::delete('/mill-parts/{id}', [\App\Http\Controllers\Api\ConfiguratorSetupController::class, 'destroyMillPart']);
            Route::get('/hardware', [\App\Http\Controllers\Api\ConfiguratorSetupController::class, 'hardware']);
            Route::put('/hardware/{id}', [\App\Http\Controllers\Api\ConfiguratorSetupController::class, 'updateHardware']);
            Route::put('/hardware/{id}/cuts', [\App\Http\Controllers\Api\ConfiguratorSetupController::class, 'updateCuts']);
        });

        // Configurator Door Catalog (door types / rails / rail lugs / mid lugs / glass specs / setting block kits / tie rods)
        Route::get('/config/door-catalog', [ConfiguratorDoorCatalogController::class, 'index'])->middleware('permission:configurator.view');
        Route::get('/config/products/search-by-part-number', [ConfiguratorDoorCatalogController::class, 'searchProductsByPartNumber'])->middleware('permission:configurator.view');
        Route::get('/config/part-number-usage', [ConfiguratorDoorCatalogController::class, 'partNumberUsage'])->middleware('permission:inventory.view');

        Route::post('/config/door-types', [ConfiguratorDoorCatalogController::class, 'storeDoorType'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/door-types/{id}', [ConfiguratorDoorCatalogController::class, 'updateDoorType'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/door-types/{id}', [ConfiguratorDoorCatalogController::class, 'destroyDoorType'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/rails', [ConfiguratorDoorCatalogController::class, 'storeRail'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/rails/{id}', [ConfiguratorDoorCatalogController::class, 'updateRail'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/rails/{id}', [ConfiguratorDoorCatalogController::class, 'destroyRail'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/rail-lugs', [ConfiguratorDoorCatalogController::class, 'storeRailLug'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/rail-lugs/{id}', [ConfiguratorDoorCatalogController::class, 'updateRailLug'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/rail-lugs/{id}', [ConfiguratorDoorCatalogController::class, 'destroyRailLug'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/mid-lugs', [ConfiguratorDoorCatalogController::class, 'storeMidLug'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/mid-lugs/{id}', [ConfiguratorDoorCatalogController::class, 'updateMidLug'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/mid-lugs/{id}', [ConfiguratorDoorCatalogController::class, 'destroyMidLug'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/glass-specs', [ConfiguratorDoorCatalogController::class, 'storeGlassSpec'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/glass-specs/{id}', [ConfiguratorDoorCatalogController::class, 'updateGlassSpec'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/glass-specs/{id}', [ConfiguratorDoorCatalogController::class, 'destroyGlassSpec'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/setting-block-kits', [ConfiguratorDoorCatalogController::class, 'storeSettingBlockKit'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/setting-block-kits/{id}', [ConfiguratorDoorCatalogController::class, 'updateSettingBlockKit'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/setting-block-kits/{id}', [ConfiguratorDoorCatalogController::class, 'destroySettingBlockKit'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/tie-rods', [ConfiguratorDoorCatalogController::class, 'storeTieRod'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/tie-rods/{id}', [ConfiguratorDoorCatalogController::class, 'updateTieRod'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/tie-rods/{id}', [ConfiguratorDoorCatalogController::class, 'destroyTieRod'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/hinge-spacing-standards', [ConfiguratorDoorCatalogController::class, 'storeHingeSpacingStandard'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hinge-spacing-standards/{id}', [ConfiguratorDoorCatalogController::class, 'updateHingeSpacingStandard'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/hinge-spacing-standards/{id}', [ConfiguratorDoorCatalogController::class, 'destroyHingeSpacingStandard'])->middleware('permission:configurator.catalog.manage');

        // Hardware Library Catalog (read-only browse for the hardware step)
        // Configurator rules (Configurator Admin > Rules). Static paths before the {rule} wildcard.
        Route::get('/config/rules', [\App\Http\Controllers\Api\ConfiguratorRuleController::class, 'index'])->middleware('permission:configurator.view');
        Route::post('/config/rules', [\App\Http\Controllers\Api\ConfiguratorRuleController::class, 'store'])->middleware('permission:configurator.catalog.manage');
        Route::post('/config/rules/test', [\App\Http\Controllers\Api\ConfiguratorRuleController::class, 'test'])->middleware('permission:configurator.view');
        Route::put('/config/rules/{rule}', [\App\Http\Controllers\Api\ConfiguratorRuleController::class, 'update'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/rules/{rule}', [\App\Http\Controllers\Api\ConfiguratorRuleController::class, 'destroy'])->middleware('permission:configurator.catalog.manage');

        Route::get('/config/hwlib-catalog', [ConfiguratorHwlibCatalogController::class, 'index'])->middleware('permission:configurator.view');

        // Hardware Library Admin (categories/variables/items/backers/fasteners/sets)
        Route::get('/config/hwlib-admin', [ConfiguratorHwlibAdminController::class, 'adminIndex'])->middleware('permission:configurator.view');
        Route::get('/config/settings', [ConfiguratorHwlibAdminController::class, 'settings'])->middleware('permission:configurator.view');
        Route::put('/config/settings', [ConfiguratorHwlibAdminController::class, 'updateSettings'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/hwlib-categories', [ConfiguratorHwlibAdminController::class, 'storeCategory'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-categories/{id}', [ConfiguratorHwlibAdminController::class, 'updateCategory'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/hwlib-categories/{id}', [ConfiguratorHwlibAdminController::class, 'destroyCategory'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-categories/{id}/variables', [ConfiguratorHwlibAdminController::class, 'setCategoryVariables'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/hwlib-subcategories', [ConfiguratorHwlibAdminController::class, 'storeSubcategory'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-subcategories/{id}', [ConfiguratorHwlibAdminController::class, 'updateSubcategory'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/hwlib-subcategories/{id}', [ConfiguratorHwlibAdminController::class, 'destroySubcategory'])->middleware('permission:configurator.catalog.manage');

        Route::get('/config/hwlib-variables', [ConfiguratorHwlibAdminController::class, 'indexVariables'])->middleware('permission:configurator.view');
        Route::post('/config/hwlib-variables', [ConfiguratorHwlibAdminController::class, 'storeVariable'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-variables/{id}', [ConfiguratorHwlibAdminController::class, 'updateVariable'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/hwlib-variables/{id}', [ConfiguratorHwlibAdminController::class, 'destroyVariable'])->middleware('permission:configurator.catalog.manage');

        Route::get('/config/hwlib-functions', [ConfiguratorHwlibAdminController::class, 'indexFunctions'])->middleware('permission:configurator.view');
        Route::post('/config/hwlib-functions', [ConfiguratorHwlibAdminController::class, 'storeFunction'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-functions/{id}', [ConfiguratorHwlibAdminController::class, 'updateFunction'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/hwlib-functions/{id}', [ConfiguratorHwlibAdminController::class, 'destroyFunction'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/hwlib-items', [ConfiguratorHwlibAdminController::class, 'storeItem'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-items/{id}', [ConfiguratorHwlibAdminController::class, 'updateItem'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/hwlib-items/{id}', [ConfiguratorHwlibAdminController::class, 'destroyItem'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-items/{id}/values', [ConfiguratorHwlibAdminController::class, 'setItemValues'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-items/{id}/functions', [ConfiguratorHwlibAdminController::class, 'setItemFunctions'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-items/{id}/backers', [ConfiguratorHwlibAdminController::class, 'setItemBackers'])->middleware('permission:configurator.catalog.manage');
        Route::post('/config/hwlib-items/{id}/documents', [ConfiguratorHwlibAdminController::class, 'storeItemDocument'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-item-documents/{docId}', [ConfiguratorHwlibAdminController::class, 'updateItemDocument'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/hwlib-item-documents/{docId}', [ConfiguratorHwlibAdminController::class, 'destroyItemDocument'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/hwlib-backers', [ConfiguratorHwlibAdminController::class, 'storeBacker'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-backers/{id}', [ConfiguratorHwlibAdminController::class, 'updateBacker'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/hwlib-backers/{id}', [ConfiguratorHwlibAdminController::class, 'destroyBacker'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-backers/{id}/fasteners', [ConfiguratorHwlibAdminController::class, 'setBackerFasteners'])->middleware('permission:configurator.catalog.manage');

        Route::post('/config/hwlib-fasteners', [ConfiguratorHwlibAdminController::class, 'storeFastener'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-fasteners/{id}', [ConfiguratorHwlibAdminController::class, 'updateFastener'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/hwlib-fasteners/{id}', [ConfiguratorHwlibAdminController::class, 'destroyFastener'])->middleware('permission:configurator.catalog.manage');

        Route::get('/config/hwlib-sets', [ConfiguratorHwlibAdminController::class, 'indexSets'])->middleware('permission:configurator.view');
        Route::post('/config/hwlib-sets', [ConfiguratorHwlibAdminController::class, 'storeSet'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-sets/{id}', [ConfiguratorHwlibAdminController::class, 'updateSet'])->middleware('permission:configurator.catalog.manage');
        Route::delete('/config/hwlib-sets/{id}', [ConfiguratorHwlibAdminController::class, 'destroySet'])->middleware('permission:configurator.catalog.manage');
        Route::post('/config/hwlib-sets/{id}/duplicate', [ConfiguratorHwlibAdminController::class, 'duplicateSet'])->middleware('permission:configurator.catalog.manage');
        Route::put('/config/hwlib-sets/{id}/items',[ConfiguratorHwlibAdminController::class, 'setSetItems'])->middleware('permission:configurator.catalog.manage');
        Route::post('/config/hwlib-sets/{id}/apply', [ConfiguratorHwlibAdminController::class, 'applySet'])->middleware('permission:configurator.edit');
        Route::delete('/config/hwlib-sets/{id}/apply/{configurationId}', [ConfiguratorHwlibAdminController::class, 'unapplySet'])->middleware('permission:configurator.edit');

        // Fabrication Work Orders and everything scoped under them (drawings,
        // elevations, stages, steps, fab-user list, elevation-type config).
        // Read requires fabrication.work-orders.view; mutations layer on
        // .create / .edit / .delete.
        Route::middleware('permission:fabrication.work-orders.view')->group(function () {
            Route::get('/work-orders', [\App\Http\Controllers\Api\WorkOrderController::class, 'index']);
            Route::get('/work-queue', [\App\Http\Controllers\Api\WorkQueueController::class, 'index']);
            Route::post('/work-queue/reassign', [\App\Http\Controllers\Api\WorkQueueController::class, 'reassign'])->middleware('permission:fabrication.work-orders.edit');
            Route::put('/work-queue/work-orders/{id}/operators/{userId}/schedule', [\App\Http\Controllers\Api\WorkQueueController::class, 'setOperatorSchedule'])->middleware('permission:fabrication.work-orders.edit');
            Route::get('/programming-queue', [\App\Http\Controllers\Api\ProgrammingQueueController::class, 'index']);
            Route::post('/programming-queue/reorder', [\App\Http\Controllers\Api\ProgrammingQueueController::class, 'reorder'])->middleware('permission:fabrication.cut-lists.edit');
            Route::delete('/programming-queue/order', [\App\Http\Controllers\Api\ProgrammingQueueController::class, 'resetOrder'])->middleware('permission:fabrication.cut-lists.edit');
            // CNC programs a line is cut with; a program's first run on a job opens a first article inspection.
            Route::get('/fab-programs', [\App\Http\Controllers\Api\FabProgramController::class, 'search']);
            Route::get('/elevations/{elevationId}/programs', [\App\Http\Controllers\Api\FabProgramController::class, 'index']);
            Route::post('/elevations/{elevationId}/programs', [\App\Http\Controllers\Api\FabProgramController::class, 'store'])->middleware('permission:fabrication.cut-lists.edit');
            Route::delete('/elevations/{elevationId}/programs/{programId}', [\App\Http\Controllers\Api\FabProgramController::class, 'destroy'])->middleware('permission:fabrication.cut-lists.edit');
            $se = \App\Http\Controllers\Api\ScheduleEntryController::class;
            Route::post('/schedule-entries', [$se, 'store'])->middleware('permission:fabrication.work-orders.edit');
            Route::patch('/schedule-entries/{id}', [$se, 'update'])->middleware('permission:fabrication.work-orders.edit');
            Route::delete('/schedule-entries/{id}', [$se, 'destroy'])->middleware('permission:fabrication.work-orders.edit');
            // Static paths BEFORE the /work-orders/{id} wildcard.
            Route::post('/work-orders/resequence-priority', [\App\Http\Controllers\Api\WorkOrderController::class, 'resequencePriority'])->middleware('permission:fabrication.work-orders.edit');
            Route::post('/work-orders/reorder', [\App\Http\Controllers\Api\WorkOrderController::class, 'reorder'])->middleware('permission:fabrication.work-orders.edit');
            Route::get('/work-orders/{id}', [\App\Http\Controllers\Api\WorkOrderController::class, 'show']);
            Route::get('/work-orders/{id}/pdf', [\App\Http\Controllers\Api\WorkOrderController::class, 'pdf']);
            Route::post('/work-orders/parse-excel', [\App\Http\Controllers\Api\WorkOrderController::class, 'parseExcel'])->middleware('permission:fabrication.work-orders.create');
            Route::post('/work-orders', [\App\Http\Controllers\Api\WorkOrderController::class, 'store'])->middleware('permission:fabrication.work-orders.create');
            Route::put('/work-orders/{id}', [\App\Http\Controllers\Api\WorkOrderController::class, 'update'])->middleware('permission:fabrication.work-orders.edit');
            Route::patch('/work-orders/{id}', [\App\Http\Controllers\Api\WorkOrderController::class, 'update'])->middleware('permission:fabrication.work-orders.edit');
            Route::delete('/work-orders/{id}', [\App\Http\Controllers\Api\WorkOrderController::class, 'destroy'])->middleware('permission:fabrication.work-orders.delete');
            Route::put('/work-orders/{id}/assignments', [\App\Http\Controllers\Api\WorkOrderController::class, 'updateAssignments'])->middleware('permission:fabrication.work-orders.edit');
            Route::patch('/work-orders/{id}/status', [\App\Http\Controllers\Api\WorkOrderController::class, 'updateStatus'])->middleware('permission:fabrication.work-orders.edit');
            Route::post('/work-orders/{id}/completion-email', [\App\Http\Controllers\Api\WorkOrderController::class, 'sendCompletionEmail'])->middleware(['permission:fabrication.work-orders.edit', 'permission:fabrication.work-orders.completion-email']);
            Route::post('/work-orders/{id}/cutlist-upload', [\App\Http\Controllers\Api\WorkOrderController::class, 'uploadCutlist'])->middleware('permission:fabrication.cut-lists.edit');

            // Cut lists (CutFlow cut_jobs/parts) — edit while uncut, view once cut
            $cl = \App\Http\Controllers\Api\CutListController::class;
            Route::get('/cut-lists', [$cl, 'index']);
            Route::get('/cut-lists/part-options', [$cl, 'partOptions']);
            Route::get('/cut-lists/work-order-options', [$cl, 'workOrderOptions'])->middleware('permission:fabrication.cut-lists.edit');
            Route::post('/cut-lists', [$cl, 'store'])->middleware('permission:fabrication.cut-lists.edit');
            Route::get('/cut-lists/{id}', [$cl, 'show']);
            Route::get('/cut-lists/{id}/log', [$cl, 'log']);
            Route::get('/cut-lists/{id}/pdf', [$cl, 'pdf']);
            Route::get('/cut-lists/{id}/elevation-links', [$cl, 'elevationLinks']);
            Route::put('/cut-lists/{id}/elevation-links', [$cl, 'saveElevationLinks'])->middleware('permission:fabrication.cut-lists.edit');
            Route::put('/cut-lists/{id}/work-order', [$cl, 'linkWorkOrder'])->middleware('permission:fabrication.cut-lists.edit');
            Route::get('/cut-lists-cutters', [$cl, 'cutters']);
            Route::post('/cut-lists/{id}/mark-cut', [$cl, 'markCut'])->middleware('permission:fabrication.cut-lists.edit');
            Route::get('/cut-lists/{id}/sill-quarter-points', [$cl, 'sillQuarterPoints']);
            Route::put('/cut-lists/{id}', [$cl, 'update'])->middleware('permission:fabrication.cut-lists.edit');
            Route::delete('/cut-lists/{id}', [$cl, 'destroy'])->middleware('permission:fabrication.cut-lists.edit');
            Route::post('/cut-lists/{id}/parts/bulk', [$cl, 'bulkStoreParts'])->middleware('permission:fabrication.cut-lists.edit');
            Route::post('/cut-lists/{id}/parts', [$cl, 'storePart'])->middleware('permission:fabrication.cut-lists.edit');
            Route::put('/cut-lists/{id}/parts/{partId}', [$cl, 'updatePart'])->middleware('permission:fabrication.cut-lists.edit');
            Route::delete('/cut-lists/{id}/parts/{partId}', [$cl, 'destroyPart'])->middleware('permission:fabrication.cut-lists.edit');

            // Work Order Drawings (shop drawings file uploads)
            Route::get('/work-orders/{id}/drawings', [\App\Http\Controllers\Api\WoDrawingController::class, 'index']);
            Route::get('/work-orders/{id}/drawings/{drawing}/download', [\App\Http\Controllers\Api\WoDrawingController::class, 'download']);
            Route::post('/work-orders/{id}/drawings', [\App\Http\Controllers\Api\WoDrawingController::class, 'store'])->middleware('permission:fabrication.work-orders.edit');
            Route::delete('/work-orders/{id}/drawings/{drawing}', [\App\Http\Controllers\Api\WoDrawingController::class, 'destroy'])->middleware('permission:fabrication.work-orders.edit');

            // Elevations (per work order)
            Route::get('/work-orders/{id}/elevations', [\App\Http\Controllers\Api\ElevationController::class, 'index']);
            Route::post('/work-orders/{id}/elevations', [\App\Http\Controllers\Api\ElevationController::class, 'store'])->middleware('permission:fabrication.work-orders.edit');
            Route::patch('/elevations/{id}', [\App\Http\Controllers\Api\ElevationController::class, 'update'])->middleware('permission:fabrication.work-orders.edit');
            Route::patch('/elevations/{id}/complete-all-stages', [\App\Http\Controllers\Api\ElevationController::class, 'completeAllStages'])->middleware('permission:fabrication.work-orders.edit');
            Route::delete('/elevations/{id}', [\App\Http\Controllers\Api\ElevationController::class, 'destroy'])->middleware('permission:fabrication.work-orders.edit');

            // Configurator openings available to pull into this work order's Door Schedule
            Route::get('/work-orders/{id}/available-configurations', [\App\Http\Controllers\Api\ElevationController::class, 'availableConfigurations']);
            Route::post('/work-orders/{id}/attach-configuration/{configId}', [\App\Http\Controllers\Api\ElevationController::class, 'attachConfiguration'])->middleware('permission:fabrication.work-orders.edit');

            Route::post('/work-orders/{id}/detach-configuration/{configId}', [\App\Http\Controllers\Api\ElevationController::class, 'detachConfiguration'])->middleware('permission:fabrication.work-orders.edit');

            // Elevation Stage cycling (reuse existing stage controller)
            Route::get('/work-order-stages', [\App\Http\Controllers\Api\WorkOrderStageController::class, 'index']);
            Route::patch('/work-orders/{id}/stages/bulk-complete', [\App\Http\Controllers\Api\WorkOrderStageController::class, 'bulkComplete'])->middleware('permission:fabrication.work-orders.edit');
            Route::post('/work-order-stages/bulk-assign', [\App\Http\Controllers\Api\WorkOrderStageController::class, 'bulkAssign'])->middleware('permission:fabrication.work-orders.edit');
            Route::post('/work-order-stages', [\App\Http\Controllers\Api\WorkOrderStageController::class, 'store'])->middleware('permission:fabrication.work-orders.edit');
            Route::patch('/work-order-stages/{id}', [\App\Http\Controllers\Api\WorkOrderStageController::class, 'update'])->middleware('permission:fabrication.work-orders.edit');
            Route::delete('/work-order-stages/{id}', [\App\Http\Controllers\Api\WorkOrderStageController::class, 'destroy'])->middleware('permission:fabrication.work-orders.edit');

            // Elevation Types (admin-managed list)
            Route::get('/elevation-types', [\App\Http\Controllers\Api\ElevationTypeController::class, 'index']);
            Route::post('/elevation-types', [\App\Http\Controllers\Api\ElevationTypeController::class, 'store'])->middleware('permission:fabrication.shop-setup.manage');
            Route::put('/elevation-types/{id}', [\App\Http\Controllers\Api\ElevationTypeController::class, 'update'])->middleware('permission:fabrication.shop-setup.manage');
            Route::delete('/elevation-types/{id}', [\App\Http\Controllers\Api\ElevationTypeController::class, 'destroy'])->middleware('permission:fabrication.shop-setup.manage');
            Route::get('/job-step-templates', [\App\Http\Controllers\Api\JobStepTemplateController::class, 'index']);
            Route::post('/job-step-templates', [\App\Http\Controllers\Api\JobStepTemplateController::class, 'store'])->middleware('permission:fabrication.shop-setup.manage');
            Route::put('/job-step-templates/order', [\App\Http\Controllers\Api\JobStepTemplateController::class, 'reorder'])->middleware('permission:fabrication.shop-setup.manage');
            Route::patch('/job-step-templates/{id}', [\App\Http\Controllers\Api\JobStepTemplateController::class, 'update'])->middleware('permission:fabrication.shop-setup.manage');
            Route::delete('/job-step-templates/{id}', [\App\Http\Controllers\Api\JobStepTemplateController::class, 'destroy'])->middleware('permission:fabrication.shop-setup.manage');
            Route::post('/stage-templates', [\App\Http\Controllers\Api\ElevationTypeController::class, 'storeTemplate'])->middleware('permission:fabrication.shop-setup.manage');
            Route::patch('/stage-templates/{id}', [\App\Http\Controllers\Api\ElevationTypeController::class, 'updateTemplate'])->middleware('permission:fabrication.shop-setup.manage');
            Route::delete('/stage-templates/{id}', [\App\Http\Controllers\Api\ElevationTypeController::class, 'destroyTemplate'])->middleware('permission:fabrication.shop-setup.manage');

            // Complexity tiers (stage template sets)
            Route::get('/stage-template-sets', [\App\Http\Controllers\Api\StageTemplateSetController::class, 'index']);
            Route::post('/stage-template-sets', [\App\Http\Controllers\Api\StageTemplateSetController::class, 'store'])->middleware('permission:fabrication.shop-setup.manage');
            Route::post('/stage-template-sets/{id}/duplicate', [\App\Http\Controllers\Api\StageTemplateSetController::class, 'duplicate'])->middleware('permission:fabrication.shop-setup.manage');
            Route::patch('/stage-template-sets/{id}',[\App\Http\Controllers\Api\StageTemplateSetController::class, 'update'])->middleware('permission:fabrication.shop-setup.manage');
            Route::delete('/stage-template-sets/{id}', [\App\Http\Controllers\Api\StageTemplateSetController::class, 'destroy'])->middleware('permission:fabrication.shop-setup.manage');

            Route::get('/fab-users', [\App\Http\Controllers\Api\FabUserController::class, 'index']);
            Route::post('/fab-users', [\App\Http\Controllers\Api\FabUserController::class, 'store'])->middleware('permission:fabrication.shop-setup.manage');
            Route::put('/fab-users/{id}', [\App\Http\Controllers\Api\FabUserController::class, 'update'])->middleware('permission:fabrication.shop-setup.manage');
            Route::delete('/fab-users/{id}', [\App\Http\Controllers\Api\FabUserController::class, 'destroy'])->middleware('permission:fabrication.shop-setup.manage');
            Route::get('/fab-users/{id}/pin', [\App\Http\Controllers\Api\FabUserController::class, 'showPin'])->middleware('permission:users.edit');
            Route::post('/fab-users/{id}/set-pin', [\App\Http\Controllers\Api\FabUserController::class, 'setPin'])->middleware('permission:fabrication.shop-setup.manage');

            Route::get('/work-orders/{workOrderId}/steps', [\App\Http\Controllers\Api\JobStepController::class, 'index']);
            Route::patch('/work-orders/{workOrderId}/steps/complete-all', [\App\Http\Controllers\Api\JobStepController::class, 'completeAll'])->middleware('permission:fabrication.work-orders.edit');
            Route::post('/job-steps', [\App\Http\Controllers\Api\JobStepController::class, 'store'])->middleware('permission:fabrication.work-orders.edit');
            Route::patch('/job-steps/{id}', [\App\Http\Controllers\Api\JobStepController::class, 'update'])->middleware('permission:fabrication.work-orders.edit');
            Route::delete('/job-steps/{id}', [\App\Http\Controllers\Api\JobStepController::class, 'destroy'])->middleware('permission:fabrication.work-orders.edit');
        });

        // Fabrication Documents
        Route::get('/fabrication-documents/filter-options', [FabricationDocumentController::class, 'filterOptions'])->middleware('permission:fabrication.view');
        Route::get('/fabrication-documents', [FabricationDocumentController::class, 'index'])->middleware('permission:fabrication.view');
        Route::post('/fabrication-documents', [FabricationDocumentController::class, 'store'])->middleware('permission:fabrication.create');
        Route::get('/fabrication-documents/{fabricationDocument}', [FabricationDocumentController::class, 'show'])->middleware('permission:fabrication.view');
        // Laravel's method-parameter override (Request::capture()) treats a POST with
        // a `_method=PUT` body field as PUT before routing, so this single PUT route
        // already handles the frontend's multipart POST-with-_method=PUT edit calls.
        Route::put('/fabrication-documents/{fabricationDocument}', [FabricationDocumentController::class, 'update'])->middleware('permission:fabrication.edit');
        Route::delete('/fabrication-documents/{fabricationDocument}', [FabricationDocumentController::class, 'destroy'])->middleware('permission:fabrication.delete');
        Route::post('/fabrication-documents/{fabricationDocument}/revisions/{revision}/restore', [FabricationDocumentController::class, 'restoreRevision'])->middleware('permission:fabrication.edit');
        Route::delete('/fabrication-documents/{fabricationDocument}/revisions/{revision}', [FabricationDocumentController::class, 'destroyRevision'])->middleware('permission:fabrication.delete');

        // Quality Reports (PDF ingestion, elevation matching, verification)
        Route::middleware('permission:quality.view')->group(function () {
            Route::get('/quality-reports', [\App\Http\Controllers\Api\QualityReportController::class, 'index']);
            // Static path BEFORE the /quality-reports/{id} wildcard.
            Route::get('/quality-reports/elevation-options', [\App\Http\Controllers\Api\QualityReportController::class, 'elevationOptions']);
            Route::get('/quality-reports/analytics/incident-rate', [\App\Http\Controllers\Api\QualityAnalyticsController::class, 'incidentRateByMonth']);
            Route::get('/quality-reports/analytics/problem-types', [\App\Http\Controllers\Api\QualityAnalyticsController::class, 'problemTypeRolling13Week']);
            Route::get('/quality-reports/analytics/weekly-trend', [\App\Http\Controllers\Api\QualityAnalyticsController::class, 'weeklyTrend13Week']);
            Route::post('/quality-reports/analytics/export-pdf', [\App\Http\Controllers\Api\QualityAnalyticsController::class, 'exportPdf']);
            Route::get('/quality-reports/export/csv', [\App\Http\Controllers\Api\QualityReportController::class, 'exportCsv']);
            Route::get('/quality-reports/export/pdf', [\App\Http\Controllers\Api\QualityReportController::class, 'exportPdf']);
            Route::get('/quality-reports/{id}', [\App\Http\Controllers\Api\QualityReportController::class, 'show']);
            Route::get('/quality-reports/{id}/files/{fileId}/download', [\App\Http\Controllers\Api\QualityReportController::class, 'downloadFile']);
            Route::get('/quality-reports/{id}/files/{fileId}/view', [\App\Http\Controllers\Api\QualityReportController::class, 'viewFile']);
            Route::post('/quality-reports', [\App\Http\Controllers\Api\QualityReportController::class, 'store'])->middleware('permission:quality.create');
            Route::put('/quality-reports/{id}', [\App\Http\Controllers\Api\QualityReportController::class, 'update'])->middleware('permission:quality.edit');
            Route::post('/quality-reports/{id}/rematch', [\App\Http\Controllers\Api\QualityReportController::class, 'rematch'])->middleware('permission:quality.edit');
            Route::post('/quality-reports/{id}/verify', [\App\Http\Controllers\Api\QualityReportController::class, 'verify'])->middleware('permission:quality.verify');
            Route::post('/quality-reports/{id}/review', [\App\Http\Controllers\Api\QualityReportController::class, 'review'])->middleware('permission:quality.verify');
            Route::post('/quality-reports/{id}/reject', [\App\Http\Controllers\Api\QualityReportController::class, 'reject'])->middleware('permission:quality.verify');
            Route::delete('/quality-reports/{id}', [\App\Http\Controllers\Api\QualityReportController::class, 'destroy'])->middleware('permission:quality.delete');

            // Door inspections: digital packet sign-offs from the shop floor (static paths before {elevation}).
            Route::get('/door-inspections', [\App\Http\Controllers\Api\DoorInspectionController::class, 'index']);
            Route::get('/door-inspections/filters', [\App\Http\Controllers\Api\DoorInspectionController::class, 'filters']);
            Route::get('/door-inspections/report', [\App\Http\Controllers\Api\DoorInspectionController::class, 'report']);
            Route::get('/door-inspections/export/csv', [\App\Http\Controllers\Api\DoorInspectionController::class, 'exportCsv']);
            Route::get('/door-inspections/{elevation}', [\App\Http\Controllers\Api\DoorInspectionController::class, 'show'])->whereNumber('elevation');
            Route::post('/door-inspections/{elevation}/verify', [\App\Http\Controllers\Api\DoorInspectionController::class, 'verify'])->whereNumber('elevation')->middleware('permission:quality.verify');
        });

        // Fabrication inspections: QC sample of finished elevations (gates shipping) and first article inspections.
        // Static paths before the {id} wildcard.
        Route::middleware('permission:quality.inspections.view')->group(function () {
            Route::get('/quality-inspections/due', [\App\Http\Controllers\Api\QualityInspectionController::class, 'due']);
            Route::get('/quality-inspections/criteria', [\App\Http\Controllers\Api\QualityInspectionController::class, 'criteria']);
            Route::post('/quality-inspections/criteria', [\App\Http\Controllers\Api\QualityInspectionController::class, 'storeCriterion'])->middleware('permission:quality.inspections.configure');
            Route::put('/quality-inspections/criteria/{id}', [\App\Http\Controllers\Api\QualityInspectionController::class, 'updateCriterion'])->middleware('permission:quality.inspections.configure');
            Route::delete('/quality-inspections/criteria/{id}', [\App\Http\Controllers\Api\QualityInspectionController::class, 'destroyCriterion'])->middleware('permission:quality.inspections.configure');
            Route::get('/quality-inspections/compliance', [\App\Http\Controllers\Api\QualityInspectionReportController::class, 'compliance']);
            Route::get('/quality-inspections/export/csv', [\App\Http\Controllers\Api\QualityInspectionReportController::class, 'exportCsv']);
            Route::get('/quality-inspections/export/audit-pdf', [\App\Http\Controllers\Api\QualityInspectionReportController::class, 'auditPdf']);
            Route::get('/quality-inspections/blank-sheet/{kind}', [\App\Http\Controllers\Api\QualityInspectionReportController::class, 'blankSheet'])->where('kind', 'fai|elevation');
            Route::get('/quality-inspections/elevations/{elevationId}/checklist', [\App\Http\Controllers\Api\QualityInspectionController::class, 'elevationChecklist'])->middleware('permission:quality.inspections.perform');
            Route::post('/quality-inspections/elevations/{elevationId}', [\App\Http\Controllers\Api\QualityInspectionController::class, 'recordElevation'])->middleware('permission:quality.inspections.perform');
            Route::get('/quality-inspections/fai/{requirementId}/checklist', [\App\Http\Controllers\Api\QualityInspectionController::class, 'faiChecklist'])->middleware('permission:quality.inspections.perform');
            Route::post('/quality-inspections/fai/{requirementId}', [\App\Http\Controllers\Api\QualityInspectionController::class, 'recordFai'])->middleware('permission:quality.inspections.perform');
            Route::post('/quality-inspections/fai/{requirementId}/waive', [\App\Http\Controllers\Api\QualityInspectionController::class, 'waiveFai'])->middleware('permission:quality.inspections.configure');
            Route::post('/quality-inspections/samples/{sampleId}/override', [\App\Http\Controllers\Api\QualityInspectionController::class, 'override'])->middleware('permission:quality.inspections.override');
            Route::get('/quality-inspections', [\App\Http\Controllers\Api\QualityInspectionController::class, 'index']);
            Route::get('/quality-inspections/{id}', [\App\Http\Controllers\Api\QualityInspectionController::class, 'show'])->whereNumber('id');
            Route::get('/quality-inspections/{id}/photos/{photoId}', [\App\Http\Controllers\Api\QualityInspectionController::class, 'photo'])->whereNumber('id');
            Route::get('/quality-inspections/{id}/signature', [\App\Http\Controllers\Api\QualityInspectionController::class, 'signature'])->whereNumber('id');
            Route::post('/quality-inspections/{id}/quality-report', [\App\Http\Controllers\Api\QualityInspectionController::class, 'raiseQualityReport'])->whereNumber('id')->middleware('permission:quality.create');
        });
    });
});
