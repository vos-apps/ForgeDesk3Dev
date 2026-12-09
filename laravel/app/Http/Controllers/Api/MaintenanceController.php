<?php

namespace App\Http\Controllers\Api;

use App\Support\Search;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Machine;
use App\Models\MaintenanceRecord;
use App\Models\MaintenanceTask;
use App\Models\Product;
use Illuminate\Http\Request;

class MaintenanceController extends Controller
{
    public function dashboard()
    {
        $machines = Machine::count();
        $assets = Asset::count();
        $activeTasks = MaintenanceTask::where('status', 'active')->count();
        $totalRecords = MaintenanceRecord::count();

        $allTasks = MaintenanceTask::where('status', 'active')->with('maintenanceRecords')->get();
        $overdueTasks = $allTasks->filter(fn ($task) => $task->is_overdue)->count();
        $dueSoonTasks = $allTasks->filter(fn ($task) => $task->is_due_soon)->count();

        $totalDowntime = Machine::sum('total_downtime_minutes');
        $lastService = MaintenanceRecord::latest('performed_at')->first();

        return response()->json([
            'machine_count' => $machines,
            'asset_count' => $assets,
            'active_task_count' => $activeTasks,
            'total_record_count' => $totalRecords,
            'overdue_task_count' => $overdueTasks,
            'due_soon_task_count' => $dueSoonTasks,
            'total_downtime_minutes' => $totalDowntime,
            'total_downtime_hours' => round($totalDowntime / 60, 2),
            'last_service_date' => $lastService ? $lastService->performed_at : null,
        ]);
    }

    /**
     * Maintenance consumables — plain stock items (pneumatic fittings, clamp
     * pads, dust collector bags, etc) tagged into the "Maintenance
     * Consumables" category, surfaced only on the Maintenance page. These are
     * ordinary Products; quantity/location/cycle-count all work exactly as
     * they do everywhere else in the app, this just filters to the category.
     */
    public function consumables(Request $request)
    {
        $category = Category::where('code', 'maintenance_consumables')->first();

        if (! $category) {
            return response()->json(['consumables' => [], 'category_id' => null]);
        }

        $query = Product::whereHas('categories', function ($q) use ($category) {
            $q->where('categories.id', $category->id);
        });

        if ($request->filled('search')) {
            $search = $request->search;
            Search::apply($query, $search, ['sku', 'description', 'part_number']);
        }

        $consumables = $query->with(['inventoryLocations.storageLocation', 'supplier'])
            ->orderBy('description')
            ->get();

        return response()->json([
            'consumables' => $consumables,
            'category_id' => $category->id,
        ]);
    }

    public function upcomingTasks()
    {
        $tasks = MaintenanceTask::where('status', 'active')
            ->with(['machine', 'maintenanceRecords'])
            ->get();

        $upcoming = $tasks->filter(function ($task) {
            return $task->is_overdue || $task->is_due_soon;
        })->map(function ($task) {
            return [
                'id' => $task->id,
                'title' => $task->title,
                'machine' => $task->machine->name,
                'machine_id' => $task->machine_id,
                'priority' => $task->priority,
                'next_due_date' => $task->next_due_date,
                'last_performed_at' => $task->last_performed_at,
                'frequency_label' => $task->frequency_label,
                'is_overdue' => $task->is_overdue,
                'is_due_soon' => $task->is_due_soon,
            ];
        })->sortBy(function ($task) {
            return $task['next_due_date'];
        })->values();

        return response()->json($upcoming);
    }

    public function recentRecords()
    {
        $records = MaintenanceRecord::with(['machine', 'task'])
            ->latest('performed_at')
            ->limit(10)
            ->get();

        return response()->json($records);
    }

    public function serviceHistoryPdf(Request $request)
    {
        $query = MaintenanceRecord::with(['machine', 'task', 'performer']);

        if ($request->filled('machine_id')) {
            $query->where('machine_id', $request->machine_id);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('performed_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('performed_at', '<=', $request->date_to);
        }

        $records = $query->latest('performed_at')->get();

        $summary = [
            'total_records' => $records->count(),
            'total_downtime_minutes' => $records->sum('downtime_minutes'),
            'total_labor_hours' => $records->sum('labor_hours'),
            'machine' => $request->filled('machine_id') ? Machine::find($request->machine_id)?->name : 'All Machines',
            'date_from' => $request->date_from,
            'date_to' => $request->date_to,
        ];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdfs.maintenance-service-history', [
            'records' => $records,
            'summary' => $summary,
        ]);

        $pdf->setPaper('letter', 'landscape');

        return $pdf->stream('maintenance-service-history-'.date('Y-m-d').'.pdf');
    }
}
