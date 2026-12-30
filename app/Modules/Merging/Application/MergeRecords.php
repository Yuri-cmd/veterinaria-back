<?php

namespace App\Modules\Merging\Application;

use App\Core\Audit\AuditLogger;
use App\Core\Http\ApiProblem;
use App\Core\Tenancy\TenantContext;
use App\Modules\Admission\Domain\AdmissionStatus;
use App\Modules\Admission\Models\Admission;
use App\Modules\Clients\Application\ClientNormalizer;
use App\Modules\Clients\Models\Client;
use App\Modules\Merging\Models\MergeLog;
use App\Modules\Patients\Models\Patient;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fusión controlada y reversible (R9). El registro fusionado no se borra: queda con estado «merged» apuntando al que
 * sobrevive, y `merge_logs` guarda lo movido para deshacerlo. Se bloquean ambos registros durante la operación.
 */
final class MergeRecords
{
    /** Tablas con `patient_id` que pasan del paciente fusionado al que sobrevive. Una prueba exige que estén todas. */
    public const PATIENT_TABLES = [
        'appointments', 'admissions', 'waiting_list_entries', 'identity_verifications', 'outbound_messages',
        'vital_signs', 'patient_weights', 'patient_history_items', 'patient_allergies', 'patient_alerts',
        'clinical_encounters', 'patient_diagnoses', 'prescriptions', 'allergy_overrides', 'contraindication_overrides',
        'medication_dispensations', 'medication_administrations', 'adverse_reactions', 'treatment_plans', 'documents', 'attachments',
        'preventive_applications', 'preventive_schedules', 'preventive_reactions', 'follow_ups',
    ];

    public function __construct(private readonly TenantContext $tenant, private readonly AuditLogger $audit) {}

    public function mergeClients(string $survivorId, string $sourceId, string $reason): MergeLog
    {
        return DB::transaction(function () use ($survivorId, $sourceId, $reason): MergeLog {
            [$survivor, $source] = $this->lock(Client::class, $survivorId, $sourceId, 'cliente');
            if ($survivor->kind !== $source->kind) {
                throw ValidationException::withMessages(['source_id' => ['Solo se fusionan clientes del mismo tipo: personas con personas, empresas con empresas.']]);
            }

            $recorder = new MergeRecorder($this->organizationId());
            $this->moveClientOwners($recorder, $survivor->id, $source->id);
            foreach (['appointments', 'admissions'] as $table) {
                $recorder->move($table, 'client_id', $source->id, $survivor->id);
            }
            $this->moveClientContacts($recorder, $survivor->id, $source->id);
            $recorder->move('client_addresses', 'client_id', $source->id, $survivor->id);

            $snapshot = $source->only(['status', 'document_type', 'document_number', 'full_name']);
            $source->forceFill(['status' => Client::STATUS_MERGED, 'merged_into_id' => $survivor->id])->save();
            $this->refreshClientSearch($survivor);

            return $this->log(MergeLog::CLIENT, $survivor->id, $source->id, $reason, $recorder, $snapshot, 'client.merged');
        });
    }

    public function mergePatients(string $survivorId, string $sourceId, string $reason): MergeLog
    {
        return DB::transaction(function () use ($survivorId, $sourceId, $reason): MergeLog {
            [$survivor, $source] = $this->lock(Patient::class, $survivorId, $sourceId, 'paciente');
            if ($survivor->isDeceased() || $source->isDeceased()) {
                throw ValidationException::withMessages(['source_id' => ['Un paciente fallecido no se fusiona: su expediente se conserva como está.']]);
            }
            if (! $source->is_provisional && $source->species !== $survivor->species) {
                throw ValidationException::withMessages(['source_id' => ['Solo se fusionan pacientes de la misma especie (un paciente provisional sí puede fusionarse con cualquiera).']]);
            }
            $open = Admission::query()->whereIn('patient_id', [$survivor->id, $source->id])->whereIn('status', AdmissionStatus::active())->count();
            if ($open > 1) {
                throw new ApiProblem(409, 'Los dos pacientes tienen una admisión abierta. Cierra una de ellas antes de fusionar.', 'both_admitted');
            }

            $recorder = new MergeRecorder($this->organizationId());
            $primaryClient = $this->movePatientOwners($recorder, $survivor->id, $source->id);
            // Solo puede haber un refuerzo pendiente por producto: si ambos lo tenían, queda el del que sobrevive.
            $scheduled = DB::table('preventive_schedules')->where('organization_id', $this->organizationId())->where('patient_id', $survivor->id)->where('status', 'pending')->pluck('product_id')->all();
            $repeated = DB::table('preventive_schedules')->where('organization_id', $this->organizationId())->where('patient_id', $source->id)->where('status', 'pending')->whereIn('product_id', $scheduled)->pluck('id')->all();
            foreach ($repeated as $scheduleId) {
                $recorder->adjust('preventive_schedules', (string) $scheduleId, ['status' => 'cancelled']);
            }
            foreach (self::PATIENT_TABLES as $table) {
                $recorder->move($table, 'patient_id', $source->id, $survivor->id);
            }
            // Una emergencia sin titular conocido: las admisiones recién movidas toman al titular del expediente.
            if ($primaryClient !== null) {
                $orphans = DB::table('admissions')->where('organization_id', $this->organizationId())->where('patient_id', $survivor->id)->whereNull('client_id')->pluck('id')->map(fn ($id): string => (string) $id)->all();
                foreach ($orphans as $admissionId) {
                    $recorder->adjust('admissions', $admissionId, ['client_id' => $primaryClient]);
                }
            }
            // El microchip es único por clínica: si el fusionado lo tenía y el que sobrevive no, pasa a este.
            if ($source->microchip !== null && $survivor->microchip === null) {
                $recorder->adjust('patients', $source->id, ['microchip' => null]);
                $recorder->adjust('patients', $survivor->id, ['microchip' => $source->microchip]);
            }

            $snapshot = $source->only(['status', 'name', 'code', 'species', 'is_provisional']);
            $source->forceFill(['status' => Patient::STATUS_MERGED, 'merged_into_id' => $survivor->id])->save();

            return $this->log(MergeLog::PATIENT, $survivor->id, $source->id, $reason, $recorder, $snapshot, 'patient.merged');
        });
    }

    /** Deshace una fusión: devuelve lo movido y reactiva el registro fusionado. */
    public function undo(string $logId): MergeLog
    {
        return DB::transaction(function () use ($logId): MergeLog {
            $log = MergeLog::query()->whereKey($logId)->lockForUpdate()->firstOrFail();
            if ($log->isUndone()) {
                throw new ApiProblem(409, 'Esta fusión ya se deshizo.', 'merge_already_undone');
            }
            $model = $log->entity === MergeLog::CLIENT ? Client::class : Patient::class;
            $survivor = $model::query()->whereKey($log->survivor_id)->lockForUpdate()->firstOrFail();
            $source = $model::query()->whereKey($log->merged_id)->lockForUpdate()->firstOrFail();
            if ($survivor->status === 'merged') {
                throw new ApiProblem(409, 'El registro que sobrevivió fue fusionado después con otro: deshaz primero esa fusión.', 'survivor_merged');
            }

            foreach (array_reverse($log->moved_json['adjusted']) as $adjust) {
                DB::table($adjust['table'])->where('id', $adjust['id'])->update($adjust['before']);
            }
            foreach ($log->removed_json ?? [] as $removed) {
                foreach ($removed['rows'] as $row) {
                    DB::table($removed['table'])->insertOrIgnore($row);
                }
            }
            foreach ($log->moved_json['moved'] as $moved) {
                DB::table($moved['table'])->whereIn('id', $moved['ids'])->where($moved['column'], $log->survivor_id)->update([$moved['column'] => $log->merged_id]);
            }

            $source->forceFill(['status' => (string) ($log->merged_snapshot_json['status'] ?? 'active'), 'merged_into_id' => null])->save();
            if ($survivor instanceof Client) {
                $this->refreshClientSearch($survivor);
            }
            $log->forceFill(['undone_at' => now(), 'undone_by' => Auth::id()])->save();
            $this->audit->record($log->entity.'.merge_undone', $log->entity, $log->merged_id, null, ['survivor_id' => $log->survivor_id, 'merged_id' => $log->merged_id]);

            return $log;
        });
    }

    /**
     * @template T of Client|Patient
     *
     * @param  class-string<T>  $model
     * @return array{0: T, 1: T}
     */
    private function lock(string $model, string $survivorId, string $sourceId, string $label): array
    {
        if ($survivorId === $sourceId) {
            throw ValidationException::withMessages(['source_id' => ["Elige otro {$label}: no se puede fusionar consigo mismo."]]);
        }
        $rows = $model::query()->whereIn('id', [$survivorId, $sourceId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $survivor = $rows->get($survivorId) ?? throw new ApiProblem(404, "No encontramos al {$label} que sobrevive.", 'not_found', 'No encontrado');
        $source = $rows->get($sourceId) ?? throw ValidationException::withMessages(['source_id' => ["No encontramos al {$label} a fusionar."]]);
        foreach ([$survivor, $source] as $record) {
            if ($record->status === 'merged') {
                throw new ApiProblem(409, "Ese {$label} ya fue fusionado con otro.", 'already_merged');
            }
        }

        return [$survivor, $source];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function log(string $entity, string $survivorId, string $mergedId, string $reason, MergeRecorder $recorder, array $snapshot, string $action): MergeLog
    {
        $log = MergeLog::query()->create([
            'entity' => $entity, 'survivor_id' => $survivorId, 'merged_id' => $mergedId, 'reason' => $reason,
            'moved_json' => $recorder->changes(), 'removed_json' => $recorder->removedRows(), 'merged_snapshot_json' => $snapshot,
            'performed_by' => Auth::id(),
        ]);
        $this->audit->record($action, $entity, $mergedId, null, ['survivor_id' => $survivorId, 'merged_id' => $mergedId], $reason);

        return $log;
    }

    private function organizationId(): string
    {
        return $this->tenant->organizationId() ?? throw new ApiProblem(403, 'No hay una clínica activa.', 'no_tenant');
    }

    /** Los vínculos del cliente fusionado pasan al que sobrevive; si ya era titular del mismo paciente, el vínculo repetido se quita y se suman los permisos. */
    private function moveClientOwners(MergeRecorder $recorder, string $survivorId, string $sourceId): void
    {
        $org = $this->organizationId();
        $existing = DB::table('patient_owners')->where('organization_id', $org)->where('client_id', $survivorId)->get()->keyBy('patient_id');
        $move = [];
        $remove = [];
        foreach (DB::table('patient_owners')->where('organization_id', $org)->where('client_id', $sourceId)->get() as $row) {
            $twin = $existing->get($row->patient_id);
            if ($twin === null) {
                $move[] = (string) $row->id;

                continue;
            }
            $remove[] = (string) $row->id;
            $merged = [];
            foreach (['is_primary', 'can_pick_up', 'can_receive_info', 'can_receive_results', 'can_authorize_procedures'] as $flag) {
                if ($row->{$flag} && ! $twin->{$flag}) {
                    $merged[$flag] = true;
                }
            }
            if ($merged !== []) {
                $recorder->adjust('patient_owners', (string) $twin->id, $merged);
            }
        }
        $recorder->moveRows('patient_owners', 'client_id', $move, $survivorId);
        $recorder->remove('patient_owners', $remove);
    }

    /** Los contactos repetidos (mismo tipo y valor) no se duplican; un contacto principal no choca con el del que sobrevive. */
    private function moveClientContacts(MergeRecorder $recorder, string $survivorId, string $sourceId): void
    {
        $org = $this->organizationId();
        $have = DB::table('client_contacts')->where('organization_id', $org)->where('client_id', $survivorId)->get();
        $keys = $have->map(fn (object $row): string => $row->type.'|'.$row->normalized_value)->all();
        $primaryTypes = $have->where('is_primary', true)->pluck('type')->all();
        $move = [];
        $remove = [];
        $demote = [];
        foreach (DB::table('client_contacts')->where('organization_id', $org)->where('client_id', $sourceId)->get() as $row) {
            if (in_array($row->type.'|'.$row->normalized_value, $keys, true)) {
                $remove[] = (string) $row->id;

                continue;
            }
            $move[] = (string) $row->id;
            if ($row->is_primary && in_array($row->type, $primaryTypes, true)) {
                $demote[] = (string) $row->id;
            }
        }
        foreach ($demote as $id) {
            $recorder->adjust('client_contacts', $id, ['is_primary' => false]);
        }
        $recorder->moveRows('client_contacts', 'client_id', $move, $survivorId);
        $recorder->remove('client_contacts', $remove);
    }

    /** Devuelve el titular principal del paciente que sobrevive (para las admisiones sin titular). */
    private function movePatientOwners(MergeRecorder $recorder, string $survivorId, string $sourceId): ?string
    {
        $org = $this->organizationId();
        $existing = DB::table('patient_owners')->where('organization_id', $org)->where('patient_id', $survivorId)->orderByDesc('is_primary')->get();
        $clients = $existing->pluck('client_id')->all();
        $hasPrimary = $existing->contains('is_primary', true);
        $move = [];
        $remove = [];
        $demote = [];
        foreach (DB::table('patient_owners')->where('organization_id', $org)->where('patient_id', $sourceId)->get() as $row) {
            if (in_array($row->client_id, $clients, true)) {
                $remove[] = (string) $row->id;

                continue;
            }
            $move[] = (string) $row->id;
            if ($row->is_primary && $hasPrimary) {
                $demote[] = (string) $row->id;
            }
        }
        foreach ($demote as $id) {
            $recorder->adjust('patient_owners', $id, ['is_primary' => false]);
        }
        $recorder->moveRows('patient_owners', 'patient_id', $move, $survivorId);
        $recorder->remove('patient_owners', $remove);

        $primary = DB::table('patient_owners')->where('organization_id', $org)->where('patient_id', $survivorId)->orderByDesc('is_primary')->value('client_id');

        return $primary === null ? null : (string) $primary;
    }

    private function refreshClientSearch(Client $client): void
    {
        $contacts = DB::table('client_contacts')->where('client_id', $client->id)->get(['type', 'normalized_value']);
        $phones = $contacts->where('type', '!=', 'email')->pluck('normalized_value')->all();
        $emails = $contacts->where('type', 'email')->pluck('normalized_value')->all();
        $client->forceFill(['search_text' => ClientNormalizer::searchText($client->full_name, $client->trade_name, $client->document_number, $phones, $emails)])->save();
    }
}
