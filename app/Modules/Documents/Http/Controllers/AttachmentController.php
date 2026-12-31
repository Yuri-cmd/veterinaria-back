<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Core\Files\ScanResult;
use App\Core\Http\ApiProblem;
use App\Http\Controllers\Controller;
use App\Modules\Documents\Application\AttachmentStore;
use App\Modules\Documents\Models\Attachment;
use App\Modules\Patients\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Archivos adjuntos de un paciente: fotos, radiografías, resultados e informes externos. */
class AttachmentController extends Controller
{
    private const CATEGORIES = ['photo' => 'Foto', 'image' => 'Imagen diagnóstica', 'result' => 'Resultado', 'report' => 'Informe externo', 'other' => 'Otro'];

    public function __construct(private readonly AccessLogger $access) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['patient_id' => ['required', 'string', 'max:26'], 'encounter_id' => ['nullable', 'string', 'max:26'], 'follow_up_id' => ['nullable', 'string', 'max:26']]);
        $patient = Patient::query()->findOrFail((string) $request->query('patient_id'));
        $rows = Attachment::query()->where('patient_id', $patient->id)->where('scan_status', '!=', ScanResult::Infected->value)
            ->when($request->query('encounter_id'), fn ($query, $id) => $query->where('encounter_id', (string) $id))
            ->when($request->query('follow_up_id'), fn ($query, $id) => $query->where('follow_up_id', (string) $id))
            ->orderByDesc('created_at')->limit(200)->get();
        $this->access->record(AccessLogger::VIEW, 'attachments', $patient->id);

        return response()->json(['data' => $rows->map(fn (Attachment $row): array => $this->shape($row))->all()]);
    }

    public function store(Request $request, AttachmentStore $store): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:51200'],
            'patient_id' => ['required', 'string', 'max:26'],
            'encounter_id' => ['nullable', 'string', 'max:26'],
            'follow_up_id' => ['nullable', 'string', 'max:26'],
            'category' => ['required', Rule::in(array_keys(self::CATEGORIES))],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        /** @var UploadedFile $file */
        $file = $data['file'];
        /** @var array{patient_id: string, encounter_id?: string|null, follow_up_id?: string|null, category: string, note?: string|null} $data */

        return response()->json(['data' => $this->shape($store->store($file, $data))], 201);
    }

    public function download(string $attachment): StreamedResponse
    {
        $row = Attachment::query()->findOrFail($attachment);
        if ($row->scan_status !== ScanResult::Clean || ! Storage::disk('local')->exists($row->path)) {
            throw new ApiProblem(409, 'El archivo aún está en revisión del antivirus.', 'file_not_available');
        }
        $this->access->record(AccessLogger::DOWNLOAD, 'attachment', $row->id);

        $headers = ['Content-Type' => $row->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];
        $disposition = $row->mime === 'application/dicom' ? 'attachment' : 'inline';

        return Storage::disk('local')->response($row->path, $row->original_name, $headers, $disposition);
    }

    public function void(Request $request, string $attachment): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']]);
        $row = Attachment::query()->findOrFail($attachment);
        if ($row->voided_at !== null) {
            throw new ApiProblem(409, 'El archivo ya estaba anulado.', 'already_void');
        }
        $row->update(['voided_at' => CarbonImmutable::now(), 'voided_by' => $request->user()?->getKey(), 'void_reason' => trim($data['reason'])]);

        return response()->json(['data' => $this->shape($row)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(Attachment $row): array
    {
        return [
            'id' => $row->id,
            'encounter_id' => $row->encounter_id,
            'follow_up_id' => $row->follow_up_id,
            'category' => $row->category,
            'category_label' => self::CATEGORIES[$row->category] ?? $row->category,
            'name' => $row->original_name,
            'mime' => $row->mime,
            'size' => $row->size,
            'note' => $row->note,
            'scan_status' => $row->scan_status->value,
            'scan_label' => $row->scan_status->label(),
            'voided_at' => $row->voided_at?->toIso8601String(),
            'void_reason' => $row->void_reason,
            'created_at' => $row->created_at->toIso8601String(),
        ];
    }
}
