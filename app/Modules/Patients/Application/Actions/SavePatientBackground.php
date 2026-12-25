<?php

namespace App\Modules\Patients\Application\Actions;

use App\Core\Http\ApiProblem;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientAllergy;
use App\Modules\Patients\Models\PatientHistoryItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Antecedentes y alergias del paciente. Nada se borra: lo registrado por error pasa a «entered_in_error» con su motivo.
 * Un dato nuevo queda sin confirmar hasta que un profesional con permiso lo verifica; si cambia su contenido, la
 * confirmación se pierde para que nadie dé por verificado algo que ya no es lo que se verificó.
 */
final class SavePatientBackground
{
    /** Campos cuyo cambio invalida una confirmación previa. */
    private const HISTORY_CONTENT = ['kind', 'title', 'detail', 'occurred_on', 'source'];

    private const ALLERGY_CONTENT = ['category', 'substance', 'severity', 'reaction', 'source'];

    /**
     * @param  array<string, mixed>  $data
     */
    public function addHistory(Patient $patient, array $data, bool $confirm): PatientHistoryItem
    {
        $this->assertWritable($patient);

        return DB::transaction(function () use ($patient, $data, $confirm): PatientHistoryItem {
            $item = new PatientHistoryItem($this->historyFields($data));
            $item->patient_id = $patient->id;
            $item->status = 'active';
            $item->created_by = Auth::id();
            $this->stampConfirmation($item, $confirm);
            $item->save();

            return $item->load(['confirmer', 'creator']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateHistory(PatientHistoryItem $item, array $data, int $lockVersion, bool $confirm): PatientHistoryItem
    {
        $this->assertWritable(self::patientOf($item));
        $item->fill($this->historyFields($data));
        $this->applyStatus($item, $data);
        $this->reviewConfirmation($item, self::HISTORY_CONTENT, $confirm);
        $item->saveWithVersion($lockVersion, $data);

        return $item->refresh()->load(['confirmer', 'creator']);
    }

    public function confirmHistory(PatientHistoryItem $item, int $lockVersion): PatientHistoryItem
    {
        return $this->confirm($item, $lockVersion);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addAllergy(Patient $patient, array $data, bool $confirm): PatientAllergy
    {
        $this->assertWritable($patient);

        return DB::transaction(function () use ($patient, $data, $confirm): PatientAllergy {
            // Se bloquea al paciente para que dos registros simultáneos de la misma alergia no se dupliquen.
            Patient::query()->whereKey($patient->id)->lockForUpdate()->firstOrFail();
            $fields = $this->allergyFields($data);
            $this->assertNotDuplicated($patient->id, $fields['category'], $fields['substance_key'], null);

            $allergy = new PatientAllergy($fields);
            $allergy->patient_id = $patient->id;
            $allergy->status = 'active';
            $allergy->created_by = Auth::id();
            $this->stampConfirmation($allergy, $confirm);
            $allergy->save();

            return $allergy->load(['confirmer', 'creator']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAllergy(PatientAllergy $allergy, array $data, int $lockVersion, bool $confirm): PatientAllergy
    {
        $this->assertWritable(self::patientOf($allergy));
        $allergy->fill($this->allergyFields($data));
        $this->applyStatus($allergy, $data);
        if ($allergy->status === 'active') {
            $this->assertNotDuplicated($allergy->patient_id, $allergy->category, $allergy->substance_key, $allergy->id);
        }
        $this->reviewConfirmation($allergy, self::ALLERGY_CONTENT, $confirm);
        $allergy->saveWithVersion($lockVersion, $data);

        return $allergy->refresh()->load(['confirmer', 'creator']);
    }

    public function confirmAllergy(PatientAllergy $allergy, int $lockVersion): PatientAllergy
    {
        return $this->confirm($allergy, $lockVersion);
    }

    /** Nombre normalizado de una sustancia: sin tildes, en minúsculas y con espacios simples. */
    public static function substanceKey(string $substance): string
    {
        return Str::of($substance)->ascii()->lower()->squish()->toString();
    }

    /**
     * @template TModel of PatientHistoryItem|PatientAllergy
     *
     * @param  TModel  $record
     * @return TModel
     */
    private function confirm(PatientHistoryItem|PatientAllergy $record, int $lockVersion): PatientHistoryItem|PatientAllergy
    {
        $this->assertWritable(self::patientOf($record));
        if ($record->status === 'entered_in_error') {
            throw new ApiProblem(409, 'Un registro marcado como error no se confirma.', 'record_entered_in_error');
        }
        $this->stampConfirmation($record, true);
        $record->saveWithVersion($lockVersion);

        return $record->refresh()->load(['confirmer', 'creator']);
    }

    private function assertWritable(Patient $patient): void
    {
        if ($patient->isDeceased()) {
            throw new ApiProblem(409, 'El paciente está registrado como fallecido.', 'patient_deceased');
        }
    }

    private static function patientOf(Model $record): Patient
    {
        return Patient::query()->whereKey($record->getAttribute('patient_id'))->firstOrFail();
    }

    /** Solo quien puede confirmar deja algo confirmado desde el alta o la edición. */
    private function stampConfirmation(PatientHistoryItem|PatientAllergy $record, bool $confirm): void
    {
        if (! $confirm) {
            return;
        }
        if (Auth::user()?->can('patients.background.confirm') !== true) {
            throw new ApiProblem(403, 'No tienes permiso para confirmar antecedentes o alergias.', 'confirm_forbidden');
        }
        $record->confirmed_at = CarbonImmutable::now('UTC');
        $record->confirmed_by = Auth::id();
    }

    /**
     * Si cambió el contenido y la persona no lo reconfirma, la confirmación anterior deja de valer.
     *
     * @param  list<string>  $contentFields
     */
    private function reviewConfirmation(PatientHistoryItem|PatientAllergy $record, array $contentFields, bool $confirm): void
    {
        if ($confirm) {
            $this->stampConfirmation($record, true);
        } elseif ($record->isDirty($contentFields)) {
            $record->confirmed_at = null;
            $record->confirmed_by = null;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyStatus(PatientHistoryItem|PatientAllergy $record, array $data): void
    {
        if (! array_key_exists('status', $data)) {
            return;
        }
        $record->status = (string) $data['status'];
        $record->status_reason = $record->status === 'entered_in_error' ? trim((string) ($data['status_reason'] ?? '')) : null;
    }

    private function assertNotDuplicated(string $patientId, string $category, string $key, ?string $exceptId): void
    {
        $exists = PatientAllergy::query()
            ->where('patient_id', $patientId)->where('category', $category)->where('substance_key', $key)->where('status', 'active')
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['substance' => ['Esta alergia ya está registrada para el paciente.']]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function historyFields(array $data): array
    {
        return [
            'kind' => $data['kind'],
            'title' => trim((string) $data['title']),
            'detail' => self::text($data['detail'] ?? null),
            'occurred_on' => $data['occurred_on'] ?? null,
            'source' => $data['source'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function allergyFields(array $data): array
    {
        $substance = Str::of((string) $data['substance'])->squish()->toString();

        return [
            'category' => $data['category'],
            'substance' => $substance,
            'substance_key' => self::substanceKey($substance),
            'severity' => $data['severity'],
            'reaction' => self::text($data['reaction'] ?? null),
            'source' => $data['source'],
        ];
    }

    private static function text(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }
}
