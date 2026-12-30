<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Http\Controllers\Controller;
use App\Modules\Documents\Application\DocumentFlow;
use App\Modules\Documents\Application\DocumentPdf;
use App\Modules\Documents\Http\Requests\CreateDocumentRequest;
use App\Modules\Documents\Http\Requests\SignDocumentRequest;
use App\Modules\Documents\Models\Document;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Documentos de un paciente: borrador, emisión, firma del tutor, anulación y sustitución. */
class DocumentController extends Controller
{
    public function __construct(private readonly DocumentFlow $flow, private readonly AccessLogger $access) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['patient_id' => ['required', 'string', 'max:26']]);
        $patient = Patient::query()->findOrFail((string) $request->query('patient_id'));
        $rows = Document::query()->with(['template', 'signature'])->where('patient_id', $patient->id)->orderByDesc('created_at')->limit(100)->get();
        $this->access->record('view', 'documents', $patient->id);

        return response()->json(['data' => [
            'patient' => ['id' => $patient->id, 'name' => $patient->name, 'code' => $patient->code],
            'signers' => $this->flow->signers($patient->id)->map(fn (PatientOwner $owner): array => ['client_id' => $owner->client_id, 'name' => $owner->client->full_name, 'relationship' => $owner->relationship])->all(),
            'documents' => $rows->map(fn (Document $row): array => $this->shape($row))->all(),
        ]]);
    }

    public function show(string $document): JsonResponse
    {
        $row = Document::query()->findOrFail($document);
        $this->access->record('view', 'document', $row->id);

        return response()->json(['data' => $this->shape($row, true)]);
    }

    /** El PDF para entregar o imprimir; cada descarga queda registrada. */
    public function pdf(string $document, DocumentPdf $pdf): Response
    {
        $row = Document::query()->findOrFail($document);
        $contents = $pdf->contents($row);
        $this->access->record(AccessLogger::DOWNLOAD, 'document', $row->id);

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$row->code.'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function store(CreateDocumentRequest $request): JsonResponse
    {
        $row = $this->flow->createDraft((string) $request->validated('template_id'), (string) $request->validated('patient_id'), $request->validated('detail'));

        return response()->json(['data' => $this->shape($row, true)], 201);
    }

    public function update(Request $request, string $document): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:15000'], 'lock_version' => ['required', 'integer']]);
        $row = $this->flow->updateDraft(Document::query()->findOrFail($document), $data['body'], (int) $data['lock_version']);

        return response()->json(['data' => $this->shape($row, true)]);
    }

    public function destroy(string $document): JsonResponse
    {
        $this->flow->discardDraft(Document::query()->findOrFail($document));

        return response()->json(null, 204);
    }

    public function issue(Request $request, string $document): JsonResponse
    {
        $data = $request->validate(['lock_version' => ['required', 'integer']]);
        $row = $this->flow->issue(Document::query()->findOrFail($document), (int) $data['lock_version']);

        return response()->json(['data' => $this->shape($row, true)]);
    }

    public function sign(SignDocumentRequest $request, string $document): JsonResponse
    {
        /** @var array{client_id: string, image: string} $data */
        $data = $request->validated();
        $row = $this->flow->sign(Document::query()->findOrFail($document), $data, $request->ip(), $request->userAgent());

        return response()->json(['data' => $this->shape($row, true)]);
    }

    public function void(Request $request, string $document): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']]);
        $row = $this->flow->void(Document::query()->findOrFail($document), $data['reason']);

        return response()->json(['data' => $this->shape($row, true)]);
    }

    public function replace(string $document): JsonResponse
    {
        $row = $this->flow->replace(Document::query()->findOrFail($document));

        return response()->json(['data' => $this->shape($row, true)], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(Document $document, bool $withSignatureImage = false): array
    {
        $document->load(['template', 'signature']);
        $signature = $document->signature;

        return [
            'id' => $document->id,
            'code' => $document->code,
            'title' => $document->title,
            'body' => $document->body,
            'status' => $document->status->value,
            'status_label' => $document->status->label(),
            'category' => $document->template?->category->value,
            'requires_signature' => (bool) $document->template?->requires_signature,
            'template_version' => $document->template_version,
            'patient_id' => $document->patient_id,
            'replaces_id' => $document->replaces_id,
            'content_hash' => $document->content_hash,
            'issued_at' => $document->issued_at?->toIso8601String(),
            'voided_at' => $document->voided_at?->toIso8601String(),
            'void_reason' => $document->void_reason,
            'created_at' => $document->created_at->toIso8601String(),
            'lock_version' => $document->lock_version,
            'signature' => $signature === null ? null : [
                'signer_name' => $signature->signer_name,
                'signer_document' => $signature->signer_document,
                'relationship' => $signature->relationship,
                'signed_at' => $signature->signed_at->toIso8601String(),
                'image' => $withSignatureImage ? $signature->image : null,
            ],
        ];
    }
}
