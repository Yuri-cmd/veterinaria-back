<?php

namespace App\Core\Files;

/**
 * No es un antivirus: reconoce el archivo de prueba EICAR y los PDF con código ejecutable. Sirve para desarrollo y
 * pruebas; en producción nunca da un archivo por limpio.
 */
final class BasicScanner implements FileScanner
{
    public function scan(string $content, string $mime): ScanResult
    {
        if (str_contains($content, 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE')) {
            return ScanResult::Infected;
        }
        if ($mime === 'application/pdf' && preg_match('#/(JavaScript|JS|Launch)\b#', $content) === 1) {
            return ScanResult::Infected;
        }

        return app()->isProduction() ? ScanResult::Pending : ScanResult::Clean;
    }
}
