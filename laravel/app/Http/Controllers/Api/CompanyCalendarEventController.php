<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CompanyCalendarEvent;
use App\Services\CompanyHolidays;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Company holidays and meeting days (listed under Admin > Company Calendar, marked on the queues). */
class CompanyCalendarEventController extends Controller
{
    /** All events, or those overlapping from..to. */
    public function index(Request $request)
    {
        $request->validate(['from' => 'sometimes|date', 'to' => 'sometimes|date']);

        return response()->json(
            CompanyCalendarEvent::query()
                ->when($request->filled('from'), fn ($q) => $q->whereDate('end_date', '>=', $request->input('from')))
                ->when($request->filled('to'), fn ($q) => $q->whereDate('start_date', '<=', $request->input('to')))
                ->orderBy('start_date')->orderBy('start_quarter')->orderBy('id')
                ->get()
        );
    }

    public function store(Request $request)
    {
        return $this->save($request, new CompanyCalendarEvent, 201);
    }

    public function update(Request $request, int $id)
    {
        return $this->save($request, CompanyCalendarEvent::findOrFail($id), 200);
    }

    /** Add a year's company holidays (New Year's, Memorial Day, July 4th, Labor Day, Thanksgiving, Christmas). */
    public function addHolidays(Request $request)
    {
        $year = (int) $request->validate(['year' => 'required|integer|between:2000,2100'])['year'];

        return response()->json(['year' => $year, 'added' => CompanyHolidays::ensure($year)]);
    }

    public function destroy(int $id)
    {
        CompanyCalendarEvent::findOrFail($id)->delete();

        return response()->json(['ok' => true]);
    }

    /** The form always sends the whole event, so create and update share one set of rules. */
    private function save(Request $request, CompanyCalendarEvent $event, int $status)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'type' => ['required', Rule::in(CompanyCalendarEvent::TYPES)],
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'start_quarter' => 'sometimes|integer|between:0,3',
            'end_quarter' => 'sometimes|integer|between:0,3',
            'affects_work' => 'sometimes|boolean',
            'affects_shipping' => 'sometimes|boolean',
            'notes' => 'nullable|string|max:500',
        ]);
        $data['end_date'] ??= $data['start_date'];
        $data += ['start_quarter' => 0, 'end_quarter' => 3];

        if ($data['end_quarter'] < $data['start_quarter']) {
            return response()->json(['message' => 'The partial day ends before it starts.'], 422);
        }
        if ($data['end_date'] !== $data['start_date'] && ($data['start_quarter'] != 0 || $data['end_quarter'] != 3)) {
            return response()->json(['message' => 'A partial day has to be a single date.'], 422);
        }

        $event->fill($data)->save();

        return response()->json($event->fresh(), $status);
    }
}
