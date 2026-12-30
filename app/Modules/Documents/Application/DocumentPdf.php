<?php

namespace App\Modules\Documents\Application;

use App\Core\Files\PdfRenderer;
use App\Core\Http\ApiProblem;
use App\Modules\Documents\Domain\DocumentStatus;
use App\Modules\Documents\Domain\TemplateCategory;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentFile;
use App\Modules\Documents\Models\DocumentSignature;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Organization;
use App\Modules\Scheduling\Application\ClinicTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * El PDF de un documento (D02). La copia archivada es la que se entrega mientras el documento vale; un anulado o
 * sustituido se entrega marcado como tal, sin tocar lo archivado.
 */
final class DocumentPdf
{
    public function __construct(private readonly PdfRenderer $renderer, private readonly ClinicTime $clock) {}

    /** Guarda la copia de este momento. Si ya existe, se conserva la primera. */
    public function archive(Document $document, string $kind): DocumentFile
    {
        $existing = DocumentFile::query()->where('document_id', $document->id)->where('kind', $kind)->first();
        if ($existing !== null) {
            return $existing;
        }

        $bytes = $this->render($document, $kind === DocumentFile::SIGNED, null);
        $path = "documents/{$document->getAttribute('organization_id')}/{$document->id}-{$kind}.pdf";
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new ApiProblem(500, 'No se pudo guardar el PDF del documento.', 'document_file_not_saved');
        }

        return DocumentFile::query()->create([
            'document_id' => $document->id, 'kind' => $kind, 'path' => $path, 'sha256' => hash('sha256', $bytes), 'size' => strlen($bytes),
        ]);
    }

    public function contents(Document $document): string
    {
        if ($document->status === DocumentStatus::Draft) {
            throw new ApiProblem(409, 'El documento todavía es un borrador: emítelo para tener su PDF.', 'document_not_issued');
        }
        if ($document->status === DocumentStatus::Void) {
            return $this->render($document, true, 'ANULADO');
        }
        if ($document->status === DocumentStatus::Superseded) {
            return $this->render($document, true, 'SUSTITUIDO');
        }

        $kind = $document->signature()->exists() ? DocumentFile::SIGNED : DocumentFile::ISSUED;
        // Lo emitido antes de existir el archivo se genera la primera vez que se pide.
        $file = DB::transaction(function () use ($document, $kind): DocumentFile {
            Document::query()->whereKey($document->id)->lockForUpdate()->first();

            return $this->archive($document, $kind);
        });
        $bytes = Storage::disk('local')->get($file->path);
        if ($bytes === null || ! hash_equals($file->sha256, hash('sha256', $bytes))) {
            throw new ApiProblem(409, 'El archivo guardado no coincide con su huella. Avisa a quien administra el sistema.', 'document_file_altered');
        }

        return $bytes;
    }

    private function render(Document $document, bool $withSignature, ?string $stamp): string
    {
        $organization = Organization::query()->find($document->getAttribute('organization_id'));
        $clinic = (string) ($organization->trade_name ?? $organization?->legal_name);
        $branch = (string) Branch::query()->find($document->branch_id)?->name;
        $signature = $withSignature ? $document->signature()->first() : null;

        return $this->renderer->render($this->html($document, $clinic, $branch, $signature, $stamp), [
            'Title' => $document->title.' '.$document->code,
            'Author' => $clinic,
            'Subject' => (string) $document->code,
            'Keywords' => 'SHA-256 '.$document->content_hash,
        ]);
    }

    private function html(Document $document, string $clinic, string $branch, ?DocumentSignature $signature, ?string $stamp): string
    {
        $signed = '';
        if ($signature !== null) {
            // La imagen ya se validó al firmar como PNG en base64.
            $signed = '<div class="sign"><img src="'.e($signature->image).'" alt="Firma">'
                .'<p>'.e($signature->signer_name).' · '.e($signature->signer_document).'</p>'
                .'<p class="small">Firma simple en pantalla, '.e($this->when($signature->signed_at)).'. No es una firma digital.</p></div>';
        } elseif ($document->template()->first()?->requires_signature === true) {
            $signed = '<div class="sign"><p class="line">Firma del tutor</p></div>';
        } elseif ($document->template()->first()?->category === TemplateCategory::Vaccination) {
            $signed = '<div class="sign"><p class="line">Firma y sello del profesional</p></div>';
        }
        $issued = $document->issued_at === null ? '' : ' · emitido el '.e($this->when($document->issued_at));
        $mark = $stamp === null ? '' : '<p class="stamp">'.e($stamp).'</p>';

        return '<!doctype html><html lang="es"><head><meta charset="utf-8"><style>
            @page { margin: 18mm 18mm 22mm; }
            body { font-family: "DejaVu Sans", sans-serif; font-size: 11pt; color: #111; line-height: 1.45; }
            h1 { font-size: 15pt; margin: 8px 0 2px; }
            .clinic { font-weight: bold; border-bottom: 2px solid #005e53; padding-bottom: 6px; }
            .body { white-space: pre-wrap; margin-top: 16px; }
            .small { font-size: 8pt; color: #555; }
            .stamp { border: 2px solid #b00; color: #b00; display: inline-block; padding: 2px 10px; font-weight: bold; }
            .sign { margin-top: 36px; page-break-inside: avoid; }
            .sign img { max-height: 90px; max-width: 260px; }
            .line { border-top: 1px solid #111; width: 260px; padding-top: 4px; }
            .foot { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7.5pt; color: #555; }
        </style></head><body>
            <div class="foot">'.e((string) $document->code).' · SHA-256 del texto: '.e((string) $document->content_hash).'</div>
            <div class="clinic">'.e($clinic).($branch === '' ? '' : ' · '.e($branch)).'</div>
            <h1>'.e($document->title).'</h1>
            <p class="small">'.e((string) $document->code).$issued.'</p>
            '.$mark.'
            <div class="body">'.e($document->body).'</div>
            '.$signed.'
        </body></html>';
    }

    private function when(CarbonImmutable $moment): string
    {
        return $this->clock->local($moment)->format('d/m/Y H:i');
    }
}
