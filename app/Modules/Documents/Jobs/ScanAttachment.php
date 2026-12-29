<?php

namespace App\Modules\Documents\Jobs;

use App\Core\Files\FileScanner;
use App\Core\Files\ScanResult;
use App\Core\Tenancy\TenantContext;
use App\Modules\Documents\Models\Attachment;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Pasa el archivo por el antivirus. Uno infectado se borra del disco; la constancia queda. */
class ScanAttachment implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $backoff = 60;

    public function __construct(public string $organizationId, public string $attachmentId) {}

    public function handle(FileScanner $scanner, TenantContext $tenant): void
    {
        $tenant->runAs($this->organizationId, function () use ($scanner): void {
            $attachment = Attachment::query()->find($this->attachmentId);
            if ($attachment === null || $attachment->scan_status !== ScanResult::Pending) {
                return;
            }
            $result = $scanner->scan((string) Storage::disk('local')->get($attachment->path), $attachment->mime);
            if ($result === ScanResult::Pending) {
                // En cola se reintenta; al subir en línea simplemente queda «En revisión».
                if ($this->job !== null && $this->job->getConnectionName() !== 'sync') {
                    throw new RuntimeException('El antivirus no respondió.');
                }

                return;
            }
            if ($result === ScanResult::Infected) {
                Storage::disk('local')->delete($attachment->path);
            }
            $attachment->update(['scan_status' => $result]);
        });
    }
}
