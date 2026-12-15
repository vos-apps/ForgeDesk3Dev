<?php

namespace App\Services;

use App\Models\BoxLabel;
use App\Models\LabelPrinter;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\DB;

/** Saving, rendering and printing box labels, shared by the web page and the field app's ingest. */
class BoxLabelService
{
    public function __construct(private LabelPrinterClient $printer, private BoxStock $stock) {}

    /**
     * Create or replace a box and its lines. `items` rows carry a product_id or a description (or both), and a quantity.
     *
     * @param  array{name?: ?string, notes?: ?string, storage_location_id?: ?int, shipment_id?: ?int, items: array}  $data
     */
    public function save(?BoxLabel $box, array $data, ?User $user = null, array $extra = []): BoxLabel
    {
        return DB::transaction(function () use ($box, $data, $user, $extra) {
            $fields = [
                'name' => ($n = trim((string) ($data['name'] ?? ''))) !== '' ? $n : null,
                'notes' => ($n = trim((string) ($data['notes'] ?? ''))) !== '' ? $n : null,
                'storage_location_id' => $data['storage_location_id'] ?? null,
                'shipment_id' => $data['shipment_id'] ?? null,
            ];
            if ($box) {
                $box->update($fields);
                $box->items()->delete();
            } else {
                $box = BoxLabel::create($fields + $extra + ['box_number' => BoxLabel::nextNumber(), 'created_by' => $user?->id]);
            }

            foreach (array_values($data['items']) as $i => $item) {
                $box->items()->create([
                    'product_id' => $item['product_id'] ?? null,
                    'description' => ($d = trim((string) ($item['description'] ?? ''))) !== '' ? $d : null,
                    'quantity' => $item['quantity'],
                    'sort_order' => $i,
                ]);
            }

            // A box kept at a storage location stocks its products there (see BoxStock).
            $this->stock->sync($box, $user?->id);

            return $box->load(['items.product', 'storageLocation', 'shipment']);
        });
    }

    /** Delete a box; the stock it held at its storage location goes with it, recorded as adjustments. */
    public function delete(BoxLabel $box, ?User $user = null): void
    {
        DB::transaction(function () use ($box, $user) {
            $box->delete();
            $this->stock->sync($box, $user?->id);
        });
    }

    /** The label as a PDF at the chosen printer's label size. */
    public function render(BoxLabel $box, ?LabelPrinter $printer = null)
    {
        $box->loadMissing(['items.product', 'storageLocation', 'shipment.jobs']);
        $size = $printer?->labelSize() ?? config('services.label_printer.default_size');

        $rows = $box->items->filter(fn ($i) => $i->label() !== '');
        // A pack line under the quantity makes a row taller: a 4x6 only clears the QR with 4 of those.
        $packs = $rows->take(6)->contains(fn ($i) => $i->inPacks());
        $items = $rows->take($size === '4x6' && ! $packs ? 6 : 4)->map(fn ($i) => [
            'sku' => \Illuminate\Support\Str::limit($i->label(), 40),
            'qty' => $i->eachesText(),
            'pack' => $i->packText(),
        ])->values()->all();

        $qr = (new Builder(writer: new PngWriter))->build(
            data: $box->contentsUrl(),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 300,
            margin: 0,
        )->getDataUri();

        return Pdf::loadView('pdfs.box-label-'.$size, [
            'name' => $box->title(),
            'code' => $box->box_number,
            'path' => $this->subtitle($box),
            'items' => $items,
            'more' => max(0, $rows->count() - count($items)),
            'qr' => $qr,
        ])->setPaper([0, 0, ...config("services.label_printer.sizes.$size.points")]);
    }

    /** @return array{job_id: mixed, fake: bool} */
    public function print(BoxLabel $box, LabelPrinter $printer): array
    {
        $result = $this->printer->printPdf($this->render($box, $printer)->output(), 'Box '.$box->box_number, $printer);
        $box->forceFill(['last_printed_at' => now()])->save();

        return $result;
    }

    /** The small line above the title: the shipment it's going out on, and where it's kept. */
    private function subtitle(BoxLabel $box): string
    {
        $ship = $box->shipment ? trim($box->shipment->shipment_number.' '.($box->shipment->jobLabel() ?? '')) : null;
        $where = $box->storageLocation ? ($box->storageLocation->code ?: $box->storageLocation->full_path) : null;

        return collect([$ship, $where])->filter()->implode(' · ');
    }
}
