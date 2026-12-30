<?php

namespace App\Modules\Documents\Application;

use App\Core\Catalogs\Catalogs;
use App\Core\Http\ApiProblem;
use App\Core\Sequences\Sequences;
use App\Core\States\StateMachine;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Documents\Domain\DocumentStatus;
use App\Modules\Documents\Domain\TemplateCategory;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentFile;
use App\Modules\Documents\Models\DocumentSignature;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Organization;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use App\Modules\Preventive\Application\VaccinationStatement;
use App\Modules\Scheduling\Application\ClinicTime;
use App\Modules\Staff\Models\Credential;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo de un documento: borrador (editable) → emitido (numerado y con huella) → firmado; o anulado y sustituido.
 * Un consentimiento solo lo firma quien puede autorizar procedimientos de ese paciente.
 */
final class DocumentFlow
{
    public function __construct(
        private readonly Sequences $sequences,
        private readonly StateMachine $states,
        private readonly ClinicTime $clock,
        private readonly Catalogs $catalogs,
        private readonly TenantContext $tenant,
        private readonly DocumentPdf $pdf,
        private readonly VaccinationStatement $vaccinations,
    ) {}

    public function createDraft(string $templateId, string $patientId, ?string $detail, ?Document $replaces = null): Document
    {
        $template = DocumentTemplate::query()->findOrFail($templateId);
        if (! $template->is_active) {
            throw new ApiProblem(422, 'Esa plantilla está desactivada.', 'template_inactive');
        }
        $patient = Patient::query()->findOrFail($patientId);

        $version = $template->versionFor($this->tenant->branchId());

        $body = $template->body($version);
        if ($template->category === TemplateCategory::Vaccination) {
            $body = $this->fillVaccinations($body, $patient);
        }

        $document = new Document([
            'template_id' => $template->id, 'template_version' => $version, 'patient_id' => $patient->id,
            'title' => $template->name, 'body' => $this->render($body, $patient, trim((string) $detail)),
            'status' => DocumentStatus::Draft, 'replaces_id' => $replaces?->id, 'created_by' => Auth::id(),
        ]);
        $document->save();

        return $document;
    }

    /** Sustituir: un borrador nuevo de la misma plantilla; el original queda «Sustituido» al emitir este. */
    public function replace(Document $document): Document
    {
        $this->assertIssued($document);
        // Un certificado de vacunación se sustituye con lo que dice el carné hoy, no con el texto anterior.
        if ($this->isGenerated($document)) {
            return $this->createDraft($document->template_id, $document->patient_id, null, $document);
        }

        return DB::transaction(function () use ($document): Document {
            $copy = $this->createDraft($document->template_id, $document->patient_id, null, $document);
            $copy->forceFill(['body' => $document->body, 'template_version' => $document->template_version])->save();

            return $copy;
        });
    }

    public function updateDraft(Document $document, string $body, int $lockVersion): Document
    {
        $this->assertDraft($document);
        if ($this->isGenerated($document)) {
            throw new ApiProblem(409, 'El certificado se arma con lo registrado en el carné y no se edita. Si algo falta, regístralo y crea otro.', 'generated_document');
        }
        $document->body = trim($body);
        $document->forceFill(['lock_version' => $lockVersion + 1])->saveWithVersion($lockVersion);

        return $document;
    }

    public function discardDraft(Document $document): void
    {
        $this->assertDraft($document);
        $document->delete();
    }

    public function issue(Document $document, int $lockVersion): Document
    {
        return DB::transaction(function () use ($document, $lockVersion): Document {
            $document = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($document);
            if ($document->template()->firstOrFail()->requires_credential) {
                $this->assertCredential();
            }
            if (str_contains($document->body, '{{')) {
                throw ValidationException::withMessages(['body' => ['Completa los campos entre llaves antes de emitir.']]);
            }

            if ($this->isGenerated($document) && ! str_contains($document->body, $this->vaccinations->lines($document->patient_id) ?: "\0")) {
                throw new ApiProblem(409, 'El carné cambió desde que se preparó el certificado. Descarta este borrador y crea otro.', 'record_changed');
            }

            $code = $this->sequences->next('document', $document->branch_id)->formatted('DOC');
            $document->forceFill(['code' => $code, 'content_hash' => self::hash($code, $document->title, $document->body), 'issued_at' => CarbonImmutable::now(), 'issued_by' => Auth::id()]);
            $this->states->transition($document, 'status', DocumentStatus::Issued, expectedVersion: $lockVersion);

            if ($document->replaces_id !== null) {
                $old = Document::query()->whereKey($document->replaces_id)->lockForUpdate()->firstOrFail();
                $this->states->transition($old, 'status', DocumentStatus::Superseded);
                $old->save();
            }
            $this->pdf->archive($document, DocumentFile::ISSUED);

            return $document;
        });
    }

    /**
     * @param  array{client_id: string, image: string}  $data
     */
    public function sign(Document $document, array $data, ?string $ip, ?string $userAgent): Document
    {
        return DB::transaction(function () use ($document, $data, $ip, $userAgent): Document {
            $document = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            if (! $document->template()->firstOrFail()->requires_signature) {
                throw new ApiProblem(422, 'Este documento no lleva firma del tutor.', 'signature_not_required');
            }
            if ($document->status !== DocumentStatus::Issued) {
                throw new ApiProblem(409, 'Solo se firma un documento emitido y sin firmar.', 'document_not_issued');
            }
            $signer = $this->signers($document->patient_id)->firstWhere('client_id', $data['client_id']);
            if ($signer === null) {
                throw ValidationException::withMessages(['client_id' => ['Esa persona no está autorizada a firmar por este paciente.']]);
            }

            DocumentSignature::query()->create([
                'document_id' => $document->id, 'client_id' => $signer->client_id, 'signer_name' => $signer->client->full_name,
                'signer_document' => mb_strtoupper($signer->client->document_type).' '.$signer->client->document_number,
                'relationship' => $signer->relationship, 'image' => $data['image'], 'content_hash' => (string) $document->content_hash,
                'ip' => $ip, 'user_agent' => mb_substr((string) $userAgent, 0, 300), 'signed_at' => CarbonImmutable::now(), 'captured_by' => Auth::id(),
            ]);
            $this->states->transition($document, 'status', DocumentStatus::Signed);
            $document->save();
            $this->pdf->archive($document, DocumentFile::SIGNED);

            return $document;
        });
    }

    public function void(Document $document, string $reason): Document
    {
        $this->assertIssued($document);
        $document->forceFill(['voided_at' => CarbonImmutable::now(), 'voided_by' => Auth::id(), 'void_reason' => trim($reason)]);
        $this->states->transition($document, 'status', DocumentStatus::Void, trim($reason));
        $document->save();

        return $document;
    }

    /**
     * Quienes hoy pueden autorizar procedimientos del paciente: el titular principal y los responsables con ese permiso.
     *
     * @return Collection<int, PatientOwner>
     */
    public function signers(string $patientId): Collection
    {
        $today = $this->clock->today();

        return PatientOwner::query()->with('client')->where('patient_id', $patientId)->orderByDesc('is_primary')->get()
            ->filter(fn (PatientOwner $owner): bool => ($owner->is_primary || $owner->can_authorize_procedures) && $owner->isActiveOn($today))
            ->values();
    }

    public static function hash(string $code, string $title, string $body): string
    {
        return hash('sha256', $code."\n".$title."\n".$body);
    }

    private function render(string $template, Patient $patient, string $detail): string
    {
        $owner = PatientOwner::query()->with('client')->where('patient_id', $patient->id)->where('is_primary', true)->first();
        $branch = Branch::query()->find($this->tenant->branchId());
        $organization = Organization::query()->find($this->tenant->organizationId());
        $values = [
            'paciente' => $patient->name,
            'especie' => $this->catalogs->find('species', $patient->species)->name ?? $patient->species,
            'tutor' => $owner?->client->full_name,
            'tutor_documento' => $owner === null ? null : mb_strtoupper($owner->client->document_type).' '.$owner->client->document_number,
            'profesional' => $this->staff()?->full_name,
            'fecha' => $this->clock->today()->format('d/m/Y'),
            'clinica' => $organization->trade_name ?? $organization?->legal_name,
            'sede' => $branch?->name,
            'detalle' => $detail === '' ? null : $detail,
        ];

        // Lo que no se conoce queda entre llaves para completarlo a mano antes de emitir; «detalle» vacío simplemente se omite.
        foreach ($values as $key => $value) {
            if ($value !== null) {
                $template = str_replace('{{'.$key.'}}', $value, $template);
            } elseif ($key === 'detalle') {
                $template = str_replace('{{detalle}}', '', $template);
            }
        }

        return trim($template);
    }

    private function isGenerated(Document $document): bool
    {
        return $document->template()->firstOrFail()->category === TemplateCategory::Vaccination;
    }

    private function fillVaccinations(string $body, Patient $patient): string
    {
        $lines = $this->vaccinations->lines($patient->id);
        if ($lines === '') {
            throw new ApiProblem(422, 'No hay vacunas aplicadas en la clínica para certificar. Las declaradas por el tutor no se certifican.', 'no_vaccines');
        }
        $breed = $patient->breed === null ? null : ($this->catalogs->find('breed', $patient->breed)->name ?? $patient->breed);
        $sex = $patient->sex === null ? null : ($this->catalogs->find('sex', $patient->sex)->name ?? $patient->sex);
        $identification = implode("\n", array_filter([
            $breed === null ? null : "Raza: {$breed}",
            $sex === null ? null : "Sexo: {$sex}",
            $patient->birth_date === null ? null : 'Nacimiento: '.$patient->birth_date->format('d/m/Y').($patient->birth_estimated ? ' (estimado)' : ''),
            $patient->color === null ? null : "Color o señas: {$patient->color}",
            $patient->microchip === null ? null : "Microchip: {$patient->microchip}",
        ]));

        return str_replace(['{{identificacion}}', '{{vacunas}}'], [$identification, $lines], $body);
    }

    private function staff(): ?Staff
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user === null ? null : Staff::query()->where('user_id', $user->id)->where('status', Staff::STATUS_ACTIVE)->first();
    }

    private function assertCredential(): void
    {
        $staff = $this->staff();
        $valid = $staff !== null && Credential::query()->where('staff_id', $staff->id)->where('status', Credential::STATUS_VERIFIED)->get()
            ->contains(fn (Credential $credential): bool => $credential->isValid());
        if (! $valid) {
            throw new ApiProblem(422, 'Este documento lo emite un profesional con credencial verificada y vigente.', 'credential_required');
        }
    }

    private function assertDraft(Document $document): void
    {
        if ($document->status !== DocumentStatus::Draft) {
            throw new ApiProblem(409, 'El documento ya fue emitido y no se edita.', 'document_locked');
        }
    }

    private function assertIssued(Document $document): void
    {
        if (! in_array($document->status, [DocumentStatus::Issued, DocumentStatus::Signed], true)) {
            throw new ApiProblem(409, 'Esta acción es para documentos emitidos.', 'document_not_issued');
        }
    }
}
