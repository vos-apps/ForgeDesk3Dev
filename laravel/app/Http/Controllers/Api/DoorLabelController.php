<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\DoorFrameConfiguration;
use App\Models\FdWoElevation;
use App\Services\Configurator\DoorLabelService;
use App\Services\LabelPrinterClient;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DoorLabelController extends Controller
{
    /**
     * Doors that can be labelled, grouped job -> work order, for the picker.
     */
    public function sources()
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

        $settings = CompanySetting::current()->refresh();

        return response()->json([
            'jobs' => $jobs,
            'label_sizes' => ['shop' => $settings->labelSize('shop'), 'office' => $settings->labelSize('office')],
            'default_printer' => $settings->defaultDoorLabelPrinter(),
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

    /** Shop floor tablet: print the label for one work order line (door or frame) on the shop printer. */
    public function printElevation(FdWoElevation $elevation, DoorLabelService $service, LabelPrinterClient $printer)
    {
        if ($elevation->elevationType?->name === 'Door') {
            $labels = $service->forElevation($elevation);

            return $this->send($this->render($labels, 'shop'), 'Door label', count($labels), 'shop', $printer);
        }

        $points = config('services.label_printer.sizes.'.CompanySetting::current()->labelSize('shop').'.points');
        $pdf = Pdf::loadView('pdfs.frame-label', ['label' => $service->frameLabel($elevation), 'height' => $points[1]])
            ->setPaper([0, 0, ...$points]);

        return $this->send($pdf, 'Frame label', 1, 'shop', $printer);
    }

    private function send($pdf, string $jobName, int $count, string $target, LabelPrinterClient $printer)
    {
        try {
            $result = $printer->printPdf($pdf->output(), $jobName, 1, $target);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Could not print: '.$e->getMessage()], 502);
        }

        return response()->json(['printed' => $count, 'job_id' => $result['job_id'], 'fake' => $result['fake']]);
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

    private function printerFor(Request $request): string
    {
        $data = $request->validate(['printer' => ['nullable', Rule::in(CompanySetting::LABEL_PRINTERS)]]);

        return $data['printer'] ?? CompanySetting::current()->defaultDoorLabelPrinter();
    }

    private function render(array $labels, string $printer)
    {
        $size = CompanySetting::current()->labelSize($printer);

        return Pdf::loadView('pdfs.door-labels-'.$size, ['labels' => $labels])
            ->setPaper([0, 0, ...config("services.label_printer.sizes.$size.points")]);
    }
}
