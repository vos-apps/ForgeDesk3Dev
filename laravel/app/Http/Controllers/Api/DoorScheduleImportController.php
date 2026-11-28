<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BusinessJob;
use App\Services\Configurator\DoorScheduleImport;
use Illuminate\Http\Request;
use RuntimeException;

class DoorScheduleImportController extends Controller
{
    /** Without `commit` this only previews: nothing is saved. */
    public function store(Request $request, DoorScheduleImport $import)
    {
        $data = $request->validate([
            'file' => 'required|file|max:1024|extensions:csv,txt',
            'business_job_id' => 'required|integer|exists:business_jobs,id',
            'job_scope' => 'required|in:door_and_frame,frame_only,door_only',
            'commit' => 'nullable|boolean',
        ]);
        $job = BusinessJob::findOrFail($data['business_job_id']);

        try {
            $rows = $import->parse($request->file('file')->get());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if (! $request->boolean('commit')) {
            return response()->json(['committed' => false] + $import->plan($job, $rows));
        }

        $plan = $import->create($job, $rows, $data['job_scope'], $request->user()->id, $request->file('file')->getClientOriginalName(),
            // Creating hardware sets is a catalog change, the same as adding one by hand.
            fn (array $plan) => abort_if($plan['summary']['sets_to_create'] > 0 && ! $request->user()->hasPermission('configurator.catalog.manage'),
                403, 'This schedule adds hardware sets, which needs permission to manage the configurator catalog.'));

        return response()->json(['committed' => true] + $plan, 201);
    }
}
