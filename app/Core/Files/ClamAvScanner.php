<?php

namespace App\Core\Files;

/** Cliente del demonio clamd (comando INSTREAM). Si no responde, el archivo queda pendiente. */
final class ClamAvScanner implements FileScanner
{
    public function scan(string $content, string $mime): ScanResult
    {
        $timeout = (int) config('files.clamav.timeout');
        $socket = @stream_socket_client((string) config('files.clamav.socket'), $errno, $error, $timeout);
        if ($socket === false) {
            return ScanResult::Pending;
        }

        stream_set_timeout($socket, $timeout);
        fwrite($socket, "zINSTREAM\0");
        foreach (str_split($content, 65536) as $chunk) {
            fwrite($socket, pack('N', strlen($chunk)).$chunk);
        }
        fwrite($socket, pack('N', 0));
        $reply = (string) stream_get_contents($socket);
        fclose($socket);

        return match (true) {
            str_contains($reply, 'FOUND') => ScanResult::Infected,
            str_contains($reply, 'stream: OK') => ScanResult::Clean,
            default => ScanResult::Pending,
        };
    }
}
