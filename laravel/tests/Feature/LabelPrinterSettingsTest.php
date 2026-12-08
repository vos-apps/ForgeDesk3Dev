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

    public function test_shop_printer_gets_one_zpl_label_per_page_and_the_office_queue_gets_nothing(): void
    {
        CompanySetting::current()->update(['shop_printer_host' => '192.168.4.60', 'shop_printer_dpi' => 300]);
        $client = new class extends LabelPrinterClient
        {
            public array $sent = [];

            public ?int $dpi = null;

            public function rasterize(string $pdf, int $dpi = 203, string $device = 'pwgraster'): string
            {
                $this->dpi = $dpi;

                // Two pages, 12 x 2 dots; the first has a data byte that looks like whitespace.
                return "P4\n# gs\n12 2\n\x0A\xF0\x00\x10P4\n12 2\n\xFF\xF0\x00\x00";
            }

            protected function sendRaw(string $host, int $port, string $data): void
            {
                $this->sent[] = [$host, $port, $data];
            }
        };

        $client->printPdf('%PDF', 'x', 1, 'shop');

        $this->assertSame(300, $client->dpi);
        $this->assertSame([['192.168.4.60', 9100,
            "^XA^PW12^LL2^LH0,0^FO0,0^GFA,4,4,2,0AF00010^FS^PQ1^XZ\n^XA^PW12^LL2^LH0,0^FO0,0^GFA,4,4,2,FFF00000^FS^PQ1^XZ\n",
        ]], $client->sent);
        Http::assertNothingSent();
    }

    public function test_shop_printer_without_an_address_says_so(): void
    {
        $this->expectExceptionMessage('no IP address');

        app(LabelPrinterClient::class)->printPdf('%PDF', 'x', 1, 'shop');
    }

    public function test_door_labels_default_to_the_shop_printer_once_it_is_set_up(): void
    {
        $setting = CompanySetting::current();
        $this->assertSame('office', $setting->defaultDoorLabelPrinter());

        $setting->update(['shop_printer_host' => '192.168.4.60', 'shop_label_size' => '4x6']);

        $this->assertSame('shop', $setting->defaultDoorLabelPrinter());
        $this->assertSame('4x6', $setting->labelSize('shop'));
        $this->assertSame('4x3', $setting->refresh()->labelSize('office'));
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
            $door('X2218A', 'RH', false, true), $door('Config #4821 East Entry', null, false, false)];
        $qr = (new \Endroid\QrCode\Builder\Builder(writer: new \Endroid\QrCode\Writer\PngWriter))
            ->build(data: 'http://example.test/box-labels/12', size: 300, margin: 0)->getDataUri();

        foreach (config('services.label_printer.sizes') as $size => $spec) {
            $box = [
                'name' => 'Riverside Medical hinges + screws', 'code' => 'BOX-00012', 'path' => 'SHP-00042 Riverside Medical Office Building · FAB-E-2-4',
                'items' => array_fill(0, 4, ['sku' => 'Hinge screws, 12-24 x 3/4 FHMS stainless (bag)', 'qty' => '12500 EA', 'pack' => '125.5 BX']),
                'more' => 12, 'qr' => $qr,
            ];
            // Without pack lines a 4x6 lists 6 parts.
            $plain = ['items' => array_fill(0, $size === '4x6' ? 6 : 4, ['sku' => 'Hinge screws, 12-24 x 3/4 FHMS stainless (bag)', 'qty' => '12500'])] + $box;
            foreach ([['door-labels', ['labels' => $labels], 4], ['box-label', $box, 1], ['box-label', $plain, 1]] as [$view, $data, $pages]) {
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
