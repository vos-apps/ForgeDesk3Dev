<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Services\LabelPrinterClient;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LabelPrinterSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.label_printer.url' => 'http://10.0.0.1:631/printers/label', 'services.label_printer.fake' => false]);
        Http::fake(['*' => Http::response("\x01\x01\x00\x00\x00\x00\x00\x01\x03")]);
    }

    public function test_defaults_to_4x3_and_the_configured_server(): void
    {
        app(LabelPrinterClient::class)->printPdf('%PDF', 'x');

        Http::assertSent(fn ($r) => $r->url() === 'http://10.0.0.1:631/printers/label'
            && str_contains($r->body(), 'custom_4x3_4x3in'));
    }

    public function test_saved_ip_and_size_drive_printing(): void
    {
        CompanySetting::current()->update(['label_printer_host' => '192.168.4.50', 'label_size' => '4x6']);

        app(LabelPrinterClient::class)->printPdf('%PDF', 'x');

        Http::assertSent(fn ($r) => $r->url() === 'http://192.168.4.50:631/printers/label'
            && str_contains($r->body(), 'ipp://192.168.4.50:631/printers/label')
            && str_contains($r->body(), 'na_index-4x6_4x6in'));
    }

    public function test_saved_port_overrides_the_configured_one(): void
    {
        $setting = CompanySetting::current();
        $setting->update(['label_printer_host' => 'printbox:8631']);

        $this->assertSame('http://printbox:8631/printers/label', $setting->labelPrinterUrl());
    }

    /** Worst-case content must stay on one page per label at both sizes. */
    public function test_each_label_fits_one_page_at_both_sizes(): void
    {
        $items = ['Midrail', 'Glass Stops', 'Set Blocks', 'Hinge Screws', 'Glass Jack', 'Strike', 'EPT', 'Overhead Stop'];
        $door = fn ($tag, $hand, $pair, $inswing) => [
            'job' => 'Riverside Medical Office Building Phase 2 · WO#25-1043-02', 'door' => $tag, 'hand' => $hand,
            'side' => $hand ? $hand[0] : null, 'pair' => $pair, 'inswing' => $inswing, 'items' => $items,
        ];
        $labels = [$door('101A', 'LH', true, false), $door('VESTIBULE-102B', 'RHR', false, false),
            $door('203', 'RH', false, true), $door('Config #4821 East Entry', null, false, false)];
        $qr = (new \Endroid\QrCode\Builder\Builder(writer: new \Endroid\QrCode\Writer\PngWriter))
            ->build(data: 'http://example.test/storage-locations?location=1', size: 300, margin: 0)->getDataUri();

        foreach (config('services.label_printer.sizes') as $size => $spec) {
            $box = [
                'name' => 'BOX-FAB-E-2-4', 'code' => 'FAB-E-2-4', 'path' => 'Shop / Fab / Aisle E / Rack 2 / Shelf 4',
                'items' => array_fill(0, 4, ['sku' => 'E9-2217-C2-LONGSKU', 'qty' => '1250', 'home' => 'FAB-A-12-3']),
                'more' => 12, 'qr' => $qr,
            ];
            foreach ([['door-labels', ['labels' => $labels], 4], ['box-label', $box, 1]] as [$view, $data, $pages]) {
                $pdf = Pdf::loadView("pdfs.$view-$size", $data)->setPaper([0, 0, ...$spec['points']]);
                $out = $pdf->output();
                if ($dir = getenv('LABEL_SAMPLE_DIR')) {
                    file_put_contents("$dir/$view-$size.pdf", $out);
                }
                $this->assertSame($pages, $pdf->getDomPDF()->getCanvas()->get_page_count(), "$view $size");
            }
        }
    }
}
