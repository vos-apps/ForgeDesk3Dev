<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DoorFrameConfiguration;
use App\Models\FdUser;
use App\Models\FdWoElevation;
use App\Models\LabelPrinter;
use App\Services\Configurator\DoorLabelService;
use App\Services\KioskToken;
use App\Services\LabelPrinterClient;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class DoorLabelController extends Controller
{
    /**
     * Doors that can be labelled, grouped job -> work order, for the picker.
     */
    public function sources(Request $request)
    {
        $configs = DoorFrameConfiguration::with(['businessJob', 'workOrder', 'doors', 'openingSpecs'])
            ->notArchived()
            ->whereIn('job_scope', ['door_and_frame', 'door_only'])
            ->whereHas('doorConfigs')
            ->get();

        $jobs = $configs->groupBy('business_job_id')->map(function ($group) {
            $job = $group->first()->businessJob;

            return [
                'id' => $job?->id,
                'name' => $job?->job_name ?: $job?->job_number,
                'work_orders' => $group->groupBy(fn ($c) => $c->work_order_id ?? 0)->map(fn ($wo) => [
                    'id' => $wo->first()->work_order_id,
                    'name' => $wo->first()->workOrder?->release_token ?? 'No work order',
                    'configurations' => $wo->map(fn ($c) => [
                        'id' => $c->id,
                        'tags' => $c->doors->pluck('door_tag')->implode(' / ') ?: "Config #{$c->id}",
                        'handing' => $c->openingSpecs?->deriveDoorHanding(),
                        'status' => $c->status,
                    ])->sortBy('tags', SORT_NATURAL | SORT_FLAG_CASE)->values(),
                ])->values(),
            ];
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return response()->json([
            'jobs' => $jobs,
            'printers' => LabelPrinter::ordered()->get()->map->forMenu(),
            'default_printer' => LabelPrinter::defaultFor('door', $request->user())?->id,
        ]);
    }

    /**
     * Label data for the given configurations (renderer-agnostic — see DoorLabelService).
     */
    public function index(Request $request, DoorLabelService $service)
    {
        $data = $request->validate([
            'configuration_ids' => 'required|array|min:1',
            'configuration_ids.*' => 'integer|exists:door_frame_configurations,id',
        ]);

        $configs = DoorFrameConfiguration::whereIn('id', $data['configuration_ids'])->get();

        return response()->json([
            'labels' => $service->build($configs),
        ]);
    }

    /** Label-size PDF, one leaf per page — what gets sent to the label printer (also handy as a preview). */
    public function pdf(Request $request, DoorLabelService $service)
    {
        $labels = $this->labelsFor($request, $service);

        return $this->render($labels, $this->printerFor($request))->stream('door-labels.pdf');
    }

    /** Render the labels and send them to the chosen label printer. */
    public function print(Request $request, DoorLabelService $service, LabelPrinterClient $printer)
    {
        $labels = $this->labelsFor($request, $service);
        $target = $this->printerFor($request);

        return $this->send($this->render($labels, $target), 'Door labels', count($labels), $target, $printer);
    }

    /**
     * Shop floor tablet: the printers it can choose from, and the company's door-label default. No one is signed in
     * there, so each tablet keeps its own choice (e.g. the station 1 or station 4 printer) on the device.
     */
    public function shopPrinters()
    {
        return response()->json([
            'printers' => LabelPrinter::ordered()->get()->map(fn (LabelPrinter $p) => ['id' => $p->id, 'name' => $p->name]),
            'default_printer' => LabelPrinter::defaultFor('door')?->id,
        ]);
    }

    /**
     * Shop floor tablet (no ForgeDesk sign-in): print the label for one work order line (door or frame). It goes to the
     * PIN-signed-in fab user's printer, else the printer the tablet chose, else the company's door-label printer.
     */
    public function printElevation(Request $request, FdWoElevation $elevation, DoorLabelService $service, LabelPrinterClient $printer)
    {
        $target = $this->fabUserPrinter($request) ?? LabelPrinter::pick($request->input('printer'), 'door');

        if ($elevation->elevationType?->name === 'Door') {
            $labels = $service->forElevation($elevation);

            return $this->send($this->render($labels, $target), 'Door label', count($labels), $target, $printer);
        }

        $points = config('services.label_printer.sizes.'.$target->labelSize().'.points');
        $pdf = Pdf::loadView('pdfs.frame-label', ['label' => $service->frameLabel($elevation), 'height' => $points[1]])
            ->setPaper([0, 0, ...$points]);

        return $this->send($pdf, 'Frame label', 1, $target, $printer);
    }

    private function send($pdf, string $jobName, int $count, LabelPrinter $target, LabelPrinterClient $printer)
    {
        try {
            $result = $printer->printPdf($pdf->output(), $jobName, $target, $count);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Could not print: '.$e->getMessage()], 502);
        }

        return response()->json([
            'printed' => $count, 'job_id' => $result['job_id'], 'fake' => $result['fake'],
            'printer' => $target->id, 'printer_name' => $target->name,
        ]);
    }

    private function labelsFor(Request $request, DoorLabelService $service): array
    {
        $data = $request->validate([
            'configuration_ids' => 'required|array|min:1',
            'configuration_ids.*' => 'integer|exists:door_frame_configurations,id',
        ]);

        $labels = $service->build(DoorFrameConfiguration::whereIn('id', $data['configuration_ids'])->get());
        abort_if(empty($labels), 422, 'No door leaves found for the selected configurations.');

        return $labels;
    }

    /** The printer of the fab user signed in on the tablet, when the kiosk token proves the PIN sign-in. */
    private function fabUserPrinter(Request $request): ?LabelPrinter
    {
        $fabUser = $request->filled('fab_user_id') ? FdUser::find($request->integer('fab_user_id')) : null;

        return $fabUser && KioskToken::verify($request->header('X-Kiosk-Token'), $fabUser) ? $fabUser->labelPrinter : null;
    }

    private function printerFor(Request $request): LabelPrinter
    {
        return LabelPrinter::pick($request->input('printer'), 'door', $request->user());
    }

    private function render(array $labels, LabelPrinter $printer)
    {
        $size = $printer->labelSize();

        return Pdf::loadView('pdfs.door-labels-'.$size, ['labels' => $labels])
            ->setPaper([0, 0, ...config("services.label_printer.sizes.$size.points")]);
    }
}
