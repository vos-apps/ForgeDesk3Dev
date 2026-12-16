<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BoxLabel;
use App\Models\LabelPrinter;
use App\Services\BoxLabelService;
use Illuminate\Http\Request;

/** Box labels: parts packed in a box, printed with a QR to the contents page. A box at a storage location stocks its products there (BoxStock). */
class BoxLabelController extends Controller
{
    public function __construct(private BoxLabelService $boxes) {}

    public function index(Request $request)
    {
        $q = BoxLabel::with(['storageLocation', 'shipment:id,shipment_number,status', 'creator:id,name'])
            ->withCount('items')->orderByDesc('id');

        if ($request->filled('shipment_id')) {
            $q->where('shipment_id', (int) $request->shipment_id);
        }
        if ($request->filled('storage_location_id')) {
            $q->where('storage_location_id', (int) $request->storage_location_id);
        }
        if ($request->boolean('missing')) {
            $q->whereNotNull('missing_at')->with('missingSession:id,session_number');
        }
        if ($request->filled('search')) {
            $term = '%'.mb_strtolower(trim($request->search)).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(box_number) LIKE ?', [$term])
                ->orWhereRaw('LOWER(name) LIKE ?', [$term])
                ->orWhereHas('items', fn ($i) => $i->whereRaw('LOWER(description) LIKE ?', [$term])
                    ->orWhereHas('product', fn ($p) => $p->whereRaw('LOWER(sku) LIKE ?', [$term])->orWhereRaw('LOWER(description) LIKE ?', [$term]))));
        }

        return $q->paginate(min((int) $request->get('per_page', 50), 200))->through(fn (BoxLabel $b) => $b->only(['id', 'box_number', 'name', 'items_count', 'created_at', 'last_printed_at', 'source', 'missing_at']) + [
            'missing_session' => $b->relationLoaded('missingSession') ? $b->missingSession?->session_number : null,
            'storage_location' => $b->storageLocation ? ['id' => $b->storageLocation->id, 'name' => $b->storageLocation->name, 'code' => $b->storageLocation->code] : null,
            'shipment' => $b->shipment?->only(['id', 'shipment_number', 'status']),
            'creator' => $b->creator?->only(['id', 'name']),
        ]);
    }

    public function show(int $id)
    {
        return $this->payload(BoxLabel::findOrFail($id));
    }

    public function store(Request $request)
    {
        $box = $this->boxes->save(null, $this->validated($request), $request->user());

        return response()->json($this->payload($box), 201);
    }

    public function update(Request $request, int $id)
    {
        return $this->payload($this->boxes->save(BoxLabel::findOrFail($id), $this->validated($request), $request->user()));
    }

    public function destroy(Request $request, int $id)
    {
        $this->boxes->delete(BoxLabel::findOrFail($id), $request->user());

        return response()->json(['deleted' => true]);
    }

    /** A missing box has turned up where it should be, or at another storage location. */
    public function found(Request $request, int $id)
    {
        $box = BoxLabel::findOrFail($id);
        $to = $request->validate(['storage_location_id' => 'nullable|integer|exists:storage_locations,id'])['storage_location_id'] ?? null;
        $to ? $this->boxes->move($box, (int) $to, $request->user()) : $this->boxes->found($box);

        return $this->payload($box);
    }

    /** Give up on a missing box: its stock comes out of inventory. */
    public function writeOff(Request $request, int $id)
    {
        $box = BoxLabel::findOrFail($id);
        abort_unless($box->missing_at, 422, "{$box->box_number} isn't marked missing.");
        $this->boxes->writeOff($box, $request->user());

        return $this->payload($box);
    }

    public function pdf(Request $request, int $id)
    {
        // Only the label size matters for a PDF, so an unknown printer just means the default size.
        $printer = LabelPrinter::resolve($request->get('printer')) ?? LabelPrinter::defaultFor('box', $request->user());
        $box = BoxLabel::findOrFail($id);

        return $this->boxes->render($box, $printer)->stream('box-label-'.$box->box_number.'.pdf');
    }

    public function print(Request $request, int $id)
    {
        $target = LabelPrinter::pick($request->input('printer'), 'box', $request->user());
        $box = BoxLabel::findOrFail($id);

        try {
            $result = $this->boxes->print($box, $target);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Could not print: '.$e->getMessage()], 502);
        }

        return response()->json([
            'printed' => 1, 'job_id' => $result['job_id'], 'fake' => $result['fake'],
            'printer' => $target->id, 'printer_name' => $target->name,
        ]);
    }

    /** The box with its lines, location and shipment, without the product model's computed stock fields. */
    private function payload(BoxLabel $box): array
    {
        $box->load(['items.product', 'storageLocation', 'shipment', 'creator:id,name']);
        $loc = $box->storageLocation;
        $ship = $box->shipment;

        return $box->only(['id', 'box_number', 'name', 'notes', 'source', 'storage_location_id', 'shipment_id', 'created_at', 'updated_at', 'last_printed_at', 'missing_at']) + [
            'creator' => $box->creator?->only(['id', 'name']),
            'storage_location' => $loc ? ['id' => $loc->id, 'name' => $loc->name, 'code' => $loc->code, 'full_path' => $loc->full_path] : null,
            'shipment' => $ship ? $ship->only(['id', 'shipment_number', 'status', 'destination']) + ['ship_date' => $ship->ship_date?->format('Y-m-d')] : null,
            'items' => $box->items->map(fn ($i) => [
                'id' => $i->id,
                'product' => $i->product ? ['id' => $i->product->id, 'sku' => $i->product->sku, 'description' => $i->product->description,
                    'pack_size' => $i->product->hasPackSize() ? (float) $i->product->pack_size : null, 'purchase_uom' => $i->product->purchase_uom] : null,
                'description' => $i->description,
                'quantity' => $i->quantity,
                'eaches' => $i->eachesText(),
                'pack' => $i->packText(),
            ])->values()->all(),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:5000',
            'storage_location_id' => 'nullable|integer|exists:storage_locations,id',
            'shipment_id' => 'nullable|integer|exists:shipments,id',
            'items' => 'required|array|min:1|max:200',
            'items.*.product_id' => 'nullable|integer|exists:products,id',
            'items.*.description' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|numeric|min:0|max:99999999',
        ]);

        foreach ($data['items'] as $i => $item) {
            if (empty($item['product_id']) && trim((string) ($item['description'] ?? '')) === '') {
                throw \Illuminate\Validation\ValidationException::withMessages(["items.$i.description" => 'Each line needs a part or a description.']);
            }
        }

        return $data;
    }
}
