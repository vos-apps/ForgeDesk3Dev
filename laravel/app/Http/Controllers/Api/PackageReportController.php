<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ConfiguratorPdfTemplate;
use App\Models\DoorFrameConfiguration;
use App\Models\FdWorkOrder;
use App\Services\Configurator\PackageReportService;
use App\Services\Configurator\TemplatePacket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PackageReportController extends Controller
{
    /**
     * Jobs -> work orders that have configurations, for the picker. An opening is listed under every work order
     * its door or frame lines are on (pre-released doors can sit on one and the frame on another); one with no
     * lines yet is listed under the work order it is assigned to.
     */
    public function sources()
    {
        $configs = DoorFrameConfiguration::with(['businessJob', 'workOrder', 'elevations.elevationType', 'elevations.workOrder'])->notArchived()->get();

        $jobs = $configs->groupBy('business_job_id')->map(function ($group) {
            $workOrders = [];
            foreach ($group as $config) {
                foreach (self::piecesByWorkOrder($config) as $woId => $entry) {
                    $workOrders[$woId] ??= ['id' => $woId ?: null, 'name' => $entry['work_order']?->release_token ?? 'No work order', 'configuration_ids' => []];
                    $workOrders[$woId]['configuration_ids'][] = $config->id;
                }
            }

            return [
                'id' => $group->first()->business_job_id,
                'name' => $group->first()->businessJob?->job_name ?: $group->first()->businessJob?->job_number,
                'work_orders' => collect($workOrders)->map(fn ($w) => $w + ['count' => count($w['configuration_ids'])])
                    ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            ];
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return response()->json(['jobs' => $jobs]);
    }

    /**
     * The work orders an opening's pieces are on, keyed by work order id (0 for none), each with which pieces.
     *
     * @return array<int, array{work_order: ?FdWorkOrder, door: bool, frame: bool}>
     */
    private static function piecesByWorkOrder(DoorFrameConfiguration $config): array
    {
        $out = [];
        foreach ($config->elevations as $line) {
            $kind = strtolower((string) $line->elevationType?->name);
            if (! in_array($kind, ['door', 'frame'], true) || ! $line->work_order_id) {
                continue;
            }
            $out[$line->work_order_id] ??= ['work_order' => $line->workOrder, 'door' => false, 'frame' => false];
            $out[$line->work_order_id][$kind] = true;
        }

        return $out ?: [(int) $config->work_order_id => ['work_order' => $config->workOrder, 'door' => true, 'frame' => true]];
    }

    /**
     * The configurations to print, and when a work order is chosen, only the pieces of each that are on it.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, DoorFrameConfiguration>
     */
    private function configsFor(array $data, PackageReportService $service)
    {
        $configs = DoorFrameConfiguration::with(['elevations.elevationType', 'elevations.workOrder', 'workOrder'])->whereIn('id', $data['configuration_ids'])->get();
        if (empty($data['work_order_id'])) {
            return $configs;
        }

        $pieces = $configs->mapWithKeys(fn ($c) => [$c->id => self::piecesByWorkOrder($c)[$data['work_order_id']] ?? null])->filter();
        $service->forWorkOrder($pieces->map(fn ($p) => ['door' => $p['door'], 'frame' => $p['frame']])->all(),
            FdWorkOrder::find($data['work_order_id'])?->release_token);

        return $configs->whereIn('id', $pieces->keys())->values();
    }

    public function show(Request $request, PackageReportService $service)
    {
        $data = $request->validate([
            'configuration_ids' => 'required|array|min:1',
            'configuration_ids.*' => 'integer|exists:door_frame_configurations,id',
            'work_order_id' => 'nullable|integer|exists:fd_work_orders,id',
            'sections' => 'nullable|array',
        ]);

        $configs = $this->configsFor($data, $service);
        $sections = collect($data['sections'] ?? [])->map(fn ($v) => filter_var($v, FILTER_VALIDATE_BOOLEAN))->all();

        return response()->json($service->build($configs, $sections));
    }

    /** The package's hardware templates as one PDF, every page at its own size. */
    public function templatesPdf(Request $request, PackageReportService $service, TemplatePacket $packet)
    {
        $data = $request->validate([
            'configuration_ids' => 'required|array|min:1',
            'configuration_ids.*' => 'integer|exists:door_frame_configurations,id',
            'work_order_id' => 'nullable|integer|exists:fd_work_orders,id',
            'sections' => 'nullable|array',
        ]);

        $configs = $this->configsFor($data, $service);
        $sections = collect($data['sections'] ?? [])->only(['doors', 'frames'])->map(fn ($v) => filter_var($v, FILTER_VALIDATE_BOOLEAN))->all();
        $built = $service->build($configs, ['cut_list' => false, 'stock' => false, 'bom' => false, 'field_install' => false, 'templates' => true] + $sections);
        $paths = collect($built['templates'])->where('missing', false)->pluck('path')->unique()->values()->all();
        if (! $paths) {
            return response()->json(['message' => 'No hardware templates to print for these openings.'], 422);
        }

        try {
            $pdf = $packet->merge($paths);
        } catch (\Throwable $e) {
            Log::error('Failed to join the hardware templates', ['paths' => $paths, 'message' => $e->getMessage()]);

            return response()->json(['message' => 'The templates could not be joined. One of the files may be damaged or locked; open them one at a time from the list.'], 422);
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="HardwareTemplates.pdf"']);
    }

    public function cutListCsv(Request $request, PackageReportService $service)
    {
        $data = $request->validate([
            'configuration_ids' => 'required|array|min:1',
            'configuration_ids.*' => 'integer|exists:door_frame_configurations,id',
            'work_order_id' => 'nullable|integer|exists:fd_work_orders,id',
            'sections' => 'nullable|array',
        ]);

        $configs = $this->configsFor($data, $service);
        $sections = collect($data['sections'] ?? [])->map(fn ($v) => filter_var($v, FILTER_VALIDATE_BOOLEAN))->all();
        $rows = $service->cutListCsvRows($configs, $sections);

        $job = $configs->first()?->businessJob?->job_number ?? 'job';
        $filename = 'CutList_'.preg_replace('/[^A-Za-z0-9_-]/', '_', $job).'.csv';

        return response()->stream(function () use ($rows) {
            $file = fopen('php://output', 'w');
            foreach ($rows as $row) {
                fputcsv($file, $row);
            }
            fclose($file);
        }, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => "attachment; filename=\"{$filename}\""]);
    }

    public function templates()
    {
        return response()->json([
            'blocks' => PackageReportService::BLOCKS,
            'layouts' => [
                'door' => ConfiguratorPdfTemplate::layoutFor('door'),
                'frame' => ConfiguratorPdfTemplate::layoutFor('frame'),
            ],
        ]);
    }

    public function updateTemplate(Request $request, string $type)
    {
        abort_unless(in_array($type, ['door', 'frame'], true), 404);

        $keys = array_keys(PackageReportService::BLOCKS[$type]);
        $data = $request->validate([
            'layout' => 'required|array|min:1',
            'layout.*.key' => 'required|in:'.implode(',', $keys),
            'layout.*.span' => 'required|integer|min:1|max:12',
            'layout.*.enabled' => 'required|boolean',
            'layout.*.cols' => 'nullable|array',
            'layout.*.cols.*' => 'boolean',
        ]);

        ConfiguratorPdfTemplate::updateOrCreate(['report_type' => $type], ['layout' => $data['layout']]);

        return response()->json(['message' => 'Template saved', 'layout' => $data['layout']]);
    }
}
