<?php

namespace App\Modules\Imports\Application;

use App\Core\Audit\AuditLogger;
use App\Core\Http\ApiProblem;
use App\Modules\Clients\Models\Client;
use App\Modules\Imports\Models\ImportBatch;
use App\Modules\Imports\Models\ImportRecord;
use App\Modules\Merging\Application\MergeRecords;
use App\Modules\Patients\Models\Patient;
use App\Modules\Preventive\Models\PreventiveApplication;
use App\Modules\Preventive\Models\PreventiveSchedule;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Models\Appointment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Deshace un lote. Solo borra lo que sigue tal como se importó: un registro que ya se usó o se modificó se conserva y se
 * informa, porque borrarlo perdería trabajo hecho después.
 */
final class RevertImport
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{removed: int, kept: list<array{row: int, message: string}>}
     */
    public function __invoke(ImportBatch $batch): array
    {
        return DB::transaction(function () use ($batch): array {
            $locked = ImportBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === ImportBatch::REVERTED) {
                throw new ApiProblem(409, 'Este lote ya se deshizo.', 'already_reverted');
            }

            $removed = 0;
            $kept = [];
            $records = ImportRecord::query()->where('batch_id', $locked->id)->whereNull('reverted_at')->orderByDesc('row_number')->get();
            foreach ($records as $record) {
                try {
                    $reason = DB::transaction(fn (): ?string => $this->remove($record));
                } catch (QueryException $exception) {
                    // 23000: otra tabla todavía apunta al registro.
                    if ($exception->getCode() !== '23000') {
                        throw $exception;
                    }
                    $reason = 'Ya tiene información relacionada.';
                }
                if ($reason !== null) {
                    $kept[] = ['row' => $record->row_number, 'message' => $reason];

                    continue;
                }
                $record->update(['reverted_at' => now()->utc()]);
                $removed++;
            }

            $locked->update(['status' => $kept === [] ? ImportBatch::REVERTED : ImportBatch::PARTIALLY_REVERTED]);
            $this->audit->record('import.reverted', 'import_batch', $locked->id, null, ['removed' => $removed, 'kept' => count($kept)]);

            return ['removed' => $removed, 'kept' => array_reverse($kept)];
        });
    }

    /** Devuelve por qué se conserva el registro, o null si se borró (o ya no existía). */
    private function remove(ImportRecord $record): ?string
    {
        $model = match ($record->entity_type) {
            'client' => Client::query(),
            'patient' => Patient::query(),
            'preventive_application' => PreventiveApplication::query(),
            'appointment' => Appointment::query(),
            default => throw new ApiProblem(409, 'El lote tiene un tipo de registro desconocido.', 'unknown_entity'),
        };
        $row = $model->whereKey($record->entity_id)->lockForUpdate()->first();
        if ($row === null) {
            return null;
        }
        if ($this->wasModified($row)) {
            return 'Se modificó después de importarlo.';
        }

        return match (true) {
            $row instanceof Client => $this->delete($row),
            $row instanceof Patient => $this->removePatient($row),
            $row instanceof PreventiveApplication => $this->removeApplication($row),
            default => $this->removeAppointment($row),
        };
    }

    private function wasModified(Model $row): bool
    {
        return (string) $row->getRawOriginal('updated_at') !== (string) $row->getRawOriginal('created_at');
    }

    /** @return null siempre: no hay motivo para conservarlo. */
    private function delete(Model $row): null
    {
        $row->newQuery()->whereKey($row->getKey())->delete();

        return null;
    }

    private function removePatient(Patient $patient): ?string
    {
        // Varias de estas tablas borran en cascada: se revisan todas antes para no perder nada en silencio.
        foreach (MergeRecords::PATIENT_TABLES as $table) {
            if (DB::table($table)->where('patient_id', $patient->id)->exists()) {
                return 'El paciente ya tiene información registrada.';
            }
        }

        return $this->delete($patient);
    }

    private function removeApplication(PreventiveApplication $application): ?string
    {
        if ($application->voided_at !== null) {
            return 'Se anuló después de importarla.';
        }
        PreventiveSchedule::query()->where('source_application_id', $application->id)->where('status', 'pending')->delete();
        PreventiveSchedule::query()->where('closed_by_application_id', $application->id)->where('status', 'done')
            ->update(['status' => 'pending', 'closed_by_application_id' => null]);

        return $this->delete($application);
    }

    private function removeAppointment(Appointment $appointment): ?string
    {
        if ($appointment->status !== AppointmentStatus::Pending
            || DB::table('admissions')->where('appointment_id', $appointment->id)->exists()
            || DB::table('outbound_messages')->where('subject_id', $appointment->id)->exists()) {
            return 'La cita ya se atendió, cambió de estado o se avisó al cliente.';
        }

        return $this->delete($appointment);
    }
}
