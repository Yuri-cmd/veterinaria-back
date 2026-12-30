<?php

namespace App\Modules\Documents\Application;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/** Convierte HTML propio en PDF. Sin red, sin PHP ni JavaScript dentro del documento. */
final class PdfRenderer
{
    /**
     * @param  array<string, string>  $info  metadatos del PDF (Title, Author…)
     */
    public function render(string $html, array $info): string
    {
        $cache = storage_path('framework/cache/dompdf');
        File::ensureDirectoryExists($cache);

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setFontCache($cache);
        $options->setTempDir($cache);

        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        foreach ($info as $label => $value) {
            $pdf->addInfo($label, $value);
        }

        return (string) $pdf->output();
    }
}
