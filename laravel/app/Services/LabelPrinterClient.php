<?php

namespace App\Services;

use App\Models\LabelPrinter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Prints label PDFs on a {@see LabelPrinter} set up in Admin > System Settings:
 *
 * - zebra: a networked Zebra (ZD621). Each page becomes a ZPL bitmap sent straight to its raw port.
 * - pi: a CUPS queue on a Raspberry Pi, via a minimal IPP/1.1 Print-Job request over HTTP — no cups-client binary
 *   needed in the container. Queue path and media names come from services.label_printer.
 *
 * Every label that really goes out is added to the printer's count.
 *
 * With services.label_printer.rasterize on, office PDFs are rasterized here with Ghostscript (1-bit PWG raster at the printer's dpi) before sending: the
 * print server then only passes pixels through instead of parsing fonts and rendering the PDF itself,
 * which on a small CUPS box took 20-30s per label. Falls back to sending the PDF if rasterizing fails.
 */
class LabelPrinterClient
{
    private const ZEBRA_PORT = 9100;

    /** Seconds the Zebra may go without accepting data before the job is given up on. */
    private const ZEBRA_STALL_TIMEOUT = 20;

    /** @param  int  $labels  labels in the PDF, for the printer's count */
    public function printPdf(string $pdf, string $jobName, LabelPrinter $printer, int $labels = 1, int $copies = 1): array
    {
        $result = $this->send($pdf, $jobName, $printer, max(1, $copies));
        if (! $result['fake']) {
            $printer->recordPrinted($labels * max(1, $copies));
        }

        return $result;
    }

    private function send(string $pdf, string $jobName, LabelPrinter $printer, int $copies): array
    {
        $cfg = config('services.label_printer');

        if ($cfg['fake']) {
            Log::info('LabelPrinter (fake): would print', ['printer' => $printer->name, 'job' => $jobName, 'bytes' => strlen($pdf)]);

            return ['job_id' => null, 'fake' => true];
        }

        if (! $printer->host) {
            throw new RuntimeException("{$printer->name} has no IP address. Set it in Admin > System Settings.");
        }

        if ($printer->isZebra()) {
            [$host, $port] = array_pad(explode(':', $printer->host, 2), 2, self::ZEBRA_PORT);
            $pbm = $this->rasterize($pdf, $printer->dpi ?: 203, 'pbmraw');
            $this->sendRaw($host, (int) $port, $this->zpl($pbm, $copies), $printer->name);

            return ['job_id' => null, 'fake' => false];
        }

        $media = $cfg['sizes'][$printer->labelSize()]['media'];
        $httpUrl = $printer->printServerUrl();
        $printerUri = preg_replace('#^https?://#', 'ipp://', $httpUrl);
        $parts = parse_url($httpUrl);
        if (empty($parts['port'])) {
            $printerUri = preg_replace('#^(ipp://[^/]+)#', '$1:631', $printerUri);
        }

        $format = 'application/pdf';
        $doc = $pdf;
        if (! empty($cfg['rasterize'])) {
            try {
                $doc = $this->rasterize($pdf, (int) ($cfg['dpi'] ?? 203));
                $format = 'image/pwg-raster';
            } catch (\Throwable $e) {
                Log::warning('LabelPrinter: rasterize failed, sending PDF instead: '.$e->getMessage());
            }
        }

        $body = $this->buildPrintJob($printerUri, $jobName, $media, $copies, $format).$doc;

        $res = Http::withBody($body, 'application/ipp')->timeout(30)->post($httpUrl);
        if (! $res->successful()) {
            throw new RuntimeException('Label printer HTTP '.$res->status());
        }

        $raw = $res->body();
        if (strlen($raw) < 8) {
            throw new RuntimeException('Label printer returned an invalid IPP response');
        }
        $status = unpack('n', substr($raw, 2, 2))[1];
        if ($status >= 0x0100) {
            throw new RuntimeException(sprintf('Label printer rejected the job (IPP status 0x%04x)', $status));
        }

        // Pull job-id (integer attr 0x21, name "job-id") out of the response if present.
        $jobId = null;
        if (preg_match('/\x21\x00\x06job-id\x00\x04(.{4})/s', $raw, $m)) {
            $jobId = unpack('N', $m[1])[1];
        }

        return ['job_id' => $jobId, 'fake' => false];
    }

    /**
     * Ghostscript pbmraw output (one P4 bitmap per page, 1 = black) -> one ZPL label per page.
     */
    public function zpl(string $pbm, int $copies = 1): string
    {
        $zpl = '';
        $pos = 0;
        while ($pos < strlen($pbm)) {
            if (! preg_match('/\GP4\s+(?:#[^\n]*\n)*(\d+)\s+(\d+)\s/', $pbm, $m, 0, $pos)) {
                throw new RuntimeException('unexpected bitmap data for the label');
            }
            [$header, $width, $height] = $m;
            $rowBytes = intdiv($width + 7, 8);
            $total = $rowBytes * $height;
            $bitmap = strtoupper(bin2hex(substr($pbm, $pos + strlen($header), $total)));
            $pos += strlen($header) + $total;

            $zpl .= "^XA^PW{$width}^LL{$height}^LH0,0^FO0,0^GFA,{$total},{$total},{$rowBytes},{$bitmap}^FS^PQ{$copies}^XZ\n";
        }

        return $zpl;
    }

    /** Write to a raw TCP port, giving up if the printer stops accepting data (a plain fwrite could block forever). */
    protected function sendRaw(string $host, int $port, string $data, string $name = 'the Zebra'): void
    {
        $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $error, 5);
        if (! $socket) {
            throw new RuntimeException("no answer from {$name} at {$host}:{$port} ({$error})");
        }

        try {
            stream_set_blocking($socket, false);
            for ($sent = 0; $sent < strlen($data); $sent += $n) {
                $read = $except = null;
                $write = [$socket];
                $ready = stream_select($read, $write, $except, self::ZEBRA_STALL_TIMEOUT);
                $n = $ready ? @fwrite($socket, substr($data, $sent, 65536)) : false;
                if ($n === false) {
                    throw new RuntimeException("{$name} stopped responding. Check it for paper, ribbon or an open lid; some labels may already have printed.");
                }
            }
        } finally {
            fclose($socket);
        }
    }

    /**
     * PDF -> 1-bit raster via Ghostscript: PWG (image/pwg-raster) for CUPS, 'pbmraw' for the Zebra.
     * Page size comes from the PDF.
     */
    public function rasterize(string $pdf, int $dpi = 203, string $device = 'pwgraster'): string
    {
        $in = tempnam(sys_get_temp_dir(), 'lbl');
        $out = $in.'.out';
        try {
            file_put_contents($in, $pdf);
            $p = new Process([
                'gs', '-q', '-dBATCH', '-dNOPAUSE', '-dSAFER', "-sDEVICE={$device}", "-r{$dpi}",
                // Anti-aliasing needs grey levels, which a 1-bit device doesn't have.
                ...($device === 'pbmraw' ? [] : ['-dTextAlphaBits=4', '-dGraphicsAlphaBits=4']),
                '-sOutputFile='.$out, $in,
            ]);
            $p->setTimeout(20)->run();
            if (! $p->isSuccessful() || ! is_file($out) || filesize($out) < 1796) {
                throw new RuntimeException('gs failed: '.trim($p->getErrorOutput() ?: $p->getOutput()));
            }

            return file_get_contents($out);
        } finally {
            @unlink($in);
            @unlink($out);
        }
    }

    private function attr(int $tag, string $name, string $value): string
    {
        return chr($tag).pack('n', strlen($name)).$name.pack('n', strlen($value)).$value;
    }

    private function buildPrintJob(string $printerUri, string $jobName, string $media, int $copies, string $format = 'application/pdf'): string
    {
        $out = pack('CC', 1, 1).pack('n', 0x0002).pack('N', random_int(1, 0x7FFFFFFF));
        $out .= chr(0x01); // operation attributes
        $out .= $this->attr(0x47, 'attributes-charset', 'utf-8');
        $out .= $this->attr(0x48, 'attributes-natural-language', 'en');
        $out .= $this->attr(0x45, 'printer-uri', $printerUri);
        $out .= $this->attr(0x42, 'requesting-user-name', 'forgedesk');
        $out .= $this->attr(0x42, 'job-name', mb_substr($jobName, 0, 100));
        $out .= $this->attr(0x49, 'document-format', $format);
        $out .= chr(0x02); // job attributes
        $out .= $this->attr(0x21, 'copies', pack('N', $copies));
        $out .= $this->attr(0x44, 'media', $media);
        $out .= chr(0x03); // end of attributes

        return $out;
    }
}
