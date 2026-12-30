<?php

namespace App\Services\Configurator;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Joins hardware template PDFs into one file to print. They are laid on the metal, so every page keeps its own size
 * and orientation.
 */
class TemplatePacket
{
    /** @param  array<int, string>  $paths  on the public disk */
    public function merge(array $paths): string
    {
        $disk = Storage::disk('public');
        $out = tempnam(sys_get_temp_dir(), 'tpl');
        try {
            $p = new Process([
                'gs', '-q', '-dBATCH', '-dNOPAUSE', '-dSAFER', '-sDEVICE=pdfwrite', '-dAutoRotatePages=/None',
                '-dPDFSTOPONERROR', '-sOutputFile='.$out, ...array_map(fn ($path) => $disk->path($path), $paths),
            ]);
            $p->setTimeout(60)->run();
            if (! $p->isSuccessful() || ! filesize($out)) {
                throw new RuntimeException('gs failed: '.trim($p->getErrorOutput() ?: $p->getOutput()));
            }

            return file_get_contents($out);
        } finally {
            @unlink($out);
        }
    }
}
