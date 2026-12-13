<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\LabelPrinter;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Label printers (Admin > System Settings) and the print menus that offer them. */
class LabelPrinterController extends Controller
{
    /** Print menus: every printer by name, and where the signed-in person's door and box labels go by default. */
    public function menu(Request $request)
    {
        return response()->json([
            'printers' => LabelPrinter::ordered()->get()->map->forMenu(),
            'defaults' => [
                'door' => LabelPrinter::defaultFor('door', $request->user())?->id,
                'box' => LabelPrinter::defaultFor('box', $request->user())?->id,
            ],
        ]);
    }

    /** Admin: every printer with its settings and label count, plus the company defaults. */
    public function index()
    {
        $settings = CompanySetting::current()->refresh();

        return response()->json([
            'printers' => LabelPrinter::ordered()->get(),
            'default_door_printer_id' => $settings->default_door_printer_id,
            'default_box_printer_id' => $settings->default_box_printer_id,
            'label_sizes' => array_keys(config('services.label_printer.sizes')),
        ]);
    }

    public function store(Request $request)
    {
        $printer = LabelPrinter::create($this->validated($request));

        return response()->json($printer->fresh(), 201);
    }

    public function update(Request $request, LabelPrinter $labelPrinter)
    {
        $labelPrinter->update($this->validated($request));

        return response()->json($labelPrinter->fresh());
    }

    /** People and company defaults that pointed here fall back (see LabelPrinter::defaultFor). */
    public function destroy(LabelPrinter $labelPrinter)
    {
        $labelPrinter->delete();

        return response()->json(['deleted' => true]);
    }

    /** Start the label count again, e.g. when a new roll goes in. */
    public function resetCount(LabelPrinter $labelPrinter)
    {
        $labelPrinter->forceFill(['labels_printed' => 0, 'labels_counted_since' => now()])->save();

        return response()->json($labelPrinter->fresh());
    }

    /** The printers door and box labels go to for people who haven't picked their own (door: also the shop-floor tablets). */
    public function updateDefaults(Request $request)
    {
        $data = $request->validate([
            'default_door_printer_id' => ['nullable', 'integer', 'exists:label_printers,id'],
            'default_box_printer_id' => ['nullable', 'integer', 'exists:label_printers,id'],
        ]);
        CompanySetting::current()->update($data);

        return response()->json(['message' => 'Default printers saved'] + $data);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'type' => ['required', Rule::in(LabelPrinter::TYPES)],
            // IP or hostname, optionally with a port. No scheme or path.
            'host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-]+(:\d{1,5})?$/'],
            'label_size' => ['required', Rule::in(array_keys(config('services.label_printer.sizes')))],
            'dpi' => ['nullable', 'integer', Rule::in([203, 300])],
        ], [
            'host.regex' => 'Enter just the IP address, e.g. 192.168.4.31 (optionally :port).',
        ]);
        $data['dpi'] ??= 203;

        return $data;
    }
}
