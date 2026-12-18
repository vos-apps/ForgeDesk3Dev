<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Models\LabelPrinter;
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
        LabelPrinter::query()->delete(); // none carried over by the migration
    }

    private function pi(array $attrs = []): LabelPrinter
    {
        return LabelPrinter::create($attrs + ['name' => 'Office printer', 'type' => 'pi', 'host' => '192.168.4.50', 'label_size' => '4x3']);
    }

    private function zebra(array $attrs = []): LabelPrinter
    {
        return LabelPrinter::create($attrs + ['name' => 'Shop printer', 'type' => 'zebra', 'host' => '192.168.4.60', 'label_size' => '4x3', 'dpi' => 203]);
    }

    public function test_a_pi_gets_an_ipp_job_at_its_address_and_label_size_and_counts_it(): void
    {
        $pi = $this->pi(['label_size' => '4x6']);

        app(LabelPrinterClient::class)->printPdf('%PDF', 'x', $pi, 3);

        Http::assertSent(fn ($r) => $r->url() === 'http://192.168.4.50:631/printers/label'
            && str_contains($r->body(), 'ipp://192.168.4.50:631/printers/label')
            && str_contains($r->body(), 'na_index-4x6_4x6in'));
        $this->assertSame(3, $pi->fresh()->labels_printed);
        $this->assertNotNull($pi->fresh()->last_printed_at);
    }

    public function test_a_saved_port_overrides_631(): void
    {
        $this->assertSame('http://printbox:8631/printers/label', $this->pi(['host' => 'printbox:8631'])->printServerUrl());
    }

    public function test_a_zebra_gets_one_zpl_label_per_page_and_no_ipp(): void
    {
        $zebra = $this->zebra(['dpi' => 300]);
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

            protected function sendRaw(string $host, int $port, string $data, string $name = 'the Zebra'): void
            {
                $this->sent[] = [$host, $port, $data];
            }
        };

        $client->printPdf('%PDF', 'x', $zebra, 2);

        $this->assertSame(300, $client->dpi);
        $this->assertSame([['192.168.4.60', 9100,
            "^XA^PW12^LL2^LH0,0^FO0,0^GFA,4,4,2,0AF00010^FS^PQ1^XZ\n^XA^PW12^LL2^LH0,0^FO0,0^GFA,4,4,2,FFF00000^FS^PQ1^XZ\n",
        ]], $client->sent);
        Http::assertNothingSent();
        $this->assertSame(2, $zebra->fresh()->labels_printed);
    }

    public function test_simulated_prints_are_not_counted(): void
    {
        config(['services.label_printer.fake' => true]);
        $pi = $this->pi();

        $this->assertTrue(app(LabelPrinterClient::class)->printPdf('%PDF', 'x', $pi, 5)['fake']);
        $this->assertSame(0, $pi->fresh()->labels_printed);
    }

    public function test_door_labels_default_to_a_zebra_and_box_labels_to_a_pi(): void
    {
        $this->assertNull(LabelPrinter::defaultFor('door'));

        $pi = $this->pi();
        $this->assertSame($pi->id, LabelPrinter::defaultFor('door')->id, 'any printer beats none');

        $zebra = $this->zebra();
        $this->assertSame($zebra->id, LabelPrinter::defaultFor('door')->id);
        $this->assertSame($pi->id, LabelPrinter::defaultFor('box')->id);

        CompanySetting::current()->update(['default_box_printer_id' => $zebra->id]);
        $this->assertSame($zebra->id, LabelPrinter::defaultFor('box')->id);
    }

    public function test_the_field_apps_old_printer_names_still_find_their_printers(): void
    {
        $pi = $this->pi(['legacy_key' => 'office']);
        $zebra = $this->zebra(['legacy_key' => 'shop']);

        $this->assertSame($pi->id, LabelPrinter::resolve('office')->id);
        $this->assertSame($zebra->id, LabelPrinter::resolve('shop')->id);
        $this->assertSame($zebra->id, LabelPrinter::resolve((string) $zebra->id)->id);
        $this->assertNull(LabelPrinter::resolve('basement'));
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
