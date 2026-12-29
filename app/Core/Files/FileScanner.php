<?php

namespace App\Core\Files;

/** Antivirus intercambiable. */
interface FileScanner
{
    public function scan(string $content, string $mime): ScanResult;
}
