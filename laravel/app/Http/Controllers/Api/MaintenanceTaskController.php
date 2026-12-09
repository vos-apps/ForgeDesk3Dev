<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MaintenanceTask;
use Illuminate\Http\Request;

class MaintenanceTaskController extends Controller
{
    public function index(Request $request)
    {
        $query = MaintenanceTask::with(['machine', 'maintenanceRecords', 'assignedUser']);

        if ($request->filled('machine_id')) {
            $query->where('machine_id', $request->machine_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }

        if ($request->has('overdue')) {
            $tasks = $query->get()->filter(function ($task) {
                return $task->is_overdue;
            })->values();

            return response()->json($tasks);
        }

        if ($request->has('due_soon')) {
            $tasks = $query->get()->filter(function ($task) {
                return $task->is_due_soon;
            })->values();

            return response()->json($tasks);
        }

        $perPage = $request->get('per_page', 25);

        if ($perPage === 'all') {
            return response()->json($query->get());
        }

        return response()->json($query->paginate($perPage));
    }

    public function store(Request $request)
    {
        $task = MaintenanceTask::create($this->validated($request));

        return response()->json($task->load(['machine', 'assignedUser', 'maintenanceRecords']), 201);
    }

    // The route parameter is {maintenance_task}: the argument must be named to match, or Laravel injects an
    // empty task and show/update/destroy silently do nothing.
    public function show(MaintenanceTask $maintenanceTask)
    {
        return response()->json($maintenanceTask->load([
            'machine',
            'maintenanceRecords',
            'assignedUser',
        ]));
    }

    public function update(Request $request, MaintenanceTask $maintenanceTask)
    {
        $maintenanceTask->update($this->validated($request));

        return response()->json($maintenanceTask->load(['machine', 'assignedUser', 'maintenanceRecords']));
    }

    public function destroy(MaintenanceTask $maintenanceTask)
    {
        $maintenanceTask->delete();

        return response()->json(null, 204);
    }

    /** A repeat interval needs both its count and unit; with one, the schedule starts today unless a date is given. */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'machine_id' => 'required|exists:machines,id',
            'title' => 'required|max:255',
            'description' => 'nullable',
            'frequency' => 'nullable|max:255',
            'assigned_to' => 'nullable|exists:users,id',
            'interval_count' => 'nullable|integer|min:1|max:1000|required_with:interval_unit',
            'interval_unit' => 'nullable|in:day,week,month,year|required_with:interval_count',
            'start_date' => 'nullable|date',
            'status' => 'nullable|in:active,paused,retired',
            'priority' => 'nullable|in:low,medium,high,critical',
        ], [
            'interval_count.required_with' => 'Enter how many days, weeks, months or years between services.',
            'interval_unit.required_with' => 'Choose days, weeks, months or years for the interval.',
        ]);

        if (! empty($data['interval_count']) && empty($data['start_date'])) {
            $data['start_date'] = now()->toDateString();
        }
        $data['frequency'] = MaintenanceTask::describeInterval($data['interval_count'] ?? null, $data['interval_unit'] ?? null);

        return $data;
    }
}
