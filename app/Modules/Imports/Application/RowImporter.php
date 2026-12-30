<?php

namespace App\Modules\Imports\Application;

use App\Core\Catalogs\Catalogs;
use App\Modules\Clients\Application\Actions\SaveClient;
use App\Modules\Clients\Application\ClientNormalizer;
use App\Modules\Clients\Http\Requests\StoreClientRequest;
use App\Modules\Clients\Models\Client;
use App\Modules\Imports\Domain\ImportType;
use App\Modules\Imports\Domain\RowRejected;
use App\Modules\Imports\Domain\RowSkipped;
use App\Modules\Patients\Application\Actions\SavePatient;
use App\Modules\Patients\Http\Requests\StorePatientRequest;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use App\Modules\Preventive\Application\PreventiveFlow;
use App\Modules\Preventive\Models\PreventiveApplication;
use App\Modules\Preventive\Models\PreventiveProduct;
use App\Modules\Scheduling\Application\Actions\BookAppointment;
use App\Modules\Scheduling\Application\ClinicTime;
use App\Modules\Scheduling\Models\Appointment;
use App\Modules\Scheduling\Models\AppointmentService;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Convierte una fila en los datos que espera cada pantalla y la guarda con la misma acción que usa la pantalla, así
 * las reglas y la detección de duplicados son las mismas.
 */
final class RowImporter
{
    public function __construct(
        private readonly Catalogs $catalogs,
        private readonly SaveClient $clients,
        private readonly SavePatient $patients,
        private readonly PreventiveFlow $preventive,
        private readonly BookAppointment $appointments,
        private readonly ClinicTime $clock,
    ) {}

    /**
     * @param  array<string, string>  $row
     * @return array{entity_type: string, entity_id: string}
     */
    public function import(ImportType $type, array $row, string $userId): array
    {
        foreach ($type->columns() as $column) {
            if ($column['required'] && ($row[$column['key']] ?? '') === '') {
                throw new RowRejected("Falta «{$column['key']}».");
            }
        }

        [$entity, $model] = match ($type) {
            ImportType::Clients => ['client', $this->client($row)],
            ImportType::Patients => ['patient', $this->patient($row)],
            ImportType::Vaccinations => ['preventive_application', $this->vaccination($row, $userId)],
            ImportType::Appointments => ['appointment', $this->appointment($row)],
        };

        return ['entity_type' => $entity, 'entity_id' => (string) $model->getKey()];
    }

    /**
     * @param  array<string, string>  $row
     */
    private function client(array $row): Client
    {
        $documentType = $this->catalogCode('document_type', $row['tipo_documento'], 'tipo de documento');
        $number = ClientNormalizer::document($row['numero_documento']);
        $existing = Client::query()->where('document_type', $documentType)->where('document_number', $number)->first();
        if ($existing !== null) {
            throw new RowSkipped("Ya está registrado: {$existing->full_name}.");
        }

        $contacts = [];
        foreach (['celular' => 'phone', 'telefono' => 'phone', 'correo' => 'email'] as $column => $contactType) {
            if (($row[$column] ?? '') !== '') {
                $contacts[] = ['type' => $contactType, 'value' => $row[$column]];
            }
        }
        $data = [
            'kind' => match (Str::lower($row['tipo'] ?? '')) {
                '', 'persona' => Client::KIND_PERSON,
                'empresa' => Client::KIND_COMPANY,
                default => throw new RowRejected('En «tipo» escribe persona o empresa.'),
            },
            'full_name' => $row['nombre'],
            'document_type' => $documentType,
            'document_number' => $number,
            'contacts' => $contacts,
            'addresses' => ($row['direccion'] ?? '') === '' ? [] : [['line' => $row['direccion']]],
        ];
        $request = new StoreClientRequest;
        Validator::make($data, $request->rules(), $request->messages())->validate();

        return $this->clients->create($data, false);
    }

    /**
     * @param  array<string, string>  $row
     */
    private function patient(array $row): Patient
    {
        $owner = $this->owner($row['documento_titular']);
        $species = $this->catalogCode('species', $row['especie'], 'especie');
        $microchip = $row['microchip'] ?? '';
        if ($this->patientsOf($owner, $row['nombre'])->contains('species', $species)) {
            throw new RowSkipped('El titular ya tiene un paciente con ese nombre y especie.');
        }
        if ($microchip !== '' && Patient::query()->where('microchip', $microchip)->exists()) {
            throw new RowSkipped('Ese microchip ya está registrado.');
        }

        $birth = $this->date($row['fecha_nacimiento'] ?? '', 'fecha_nacimiento');
        if ($birth !== null && $birth->isFuture()) {
            throw new RowRejected('La fecha de nacimiento está en el futuro.');
        }
        $data = [
            'name' => $row['nombre'],
            'species' => $species,
            'breed' => ($row['raza'] ?? '') === '' ? null : $this->catalogCode('breed', $row['raza'], 'raza', $species),
            'sex' => ($row['sexo'] ?? '') === '' ? null : $this->catalogCode('sex', $row['sexo'], 'sexo'),
            'birth_date' => $birth?->toDateString(),
            'birth_precision' => $birth === null ? 'unknown' : 'day',
            'color' => ($row['color'] ?? '') ?: null,
            'microchip' => $microchip ?: null,
            'notes' => ($row['notas'] ?? '') ?: null,
            'owners' => [['client_id' => $owner->id, 'is_primary' => true]],
        ];
        $request = new StorePatientRequest;
        Validator::make($data, $request->rules(), $request->messages())->validate();

        return $this->patients->create($data);
    }

    /**
     * @param  array<string, string>  $row
     */
    private function vaccination(array $row, string $userId): PreventiveApplication
    {
        $patient = $this->findPatient($row);
        $product = $this->named(PreventiveProduct::query()->get(), 'name', $row['producto'])
            ?? throw new RowRejected("«{$row['producto']}» no está en el catálogo de vacunas. Créalo primero con ese nombre.");
        $applied = $this->date($row['fecha_aplicacion'], 'fecha_aplicacion');
        if ($applied === null || $applied->isAfter($this->today())) {
            throw new RowRejected('La fecha de aplicación no puede ser futura.');
        }
        $next = $this->date($row['proxima_fecha'] ?? '', 'proxima_fecha');
        if ($next !== null && ! $next->isAfter($applied)) {
            throw new RowRejected('La próxima fecha debe ser posterior a la aplicación.');
        }
        if (mb_strlen($row['lote'] ?? '') > 60 || mb_strlen($row['notas'] ?? '') > 500) {
            throw new RowRejected('El lote admite 60 caracteres y las notas 500.');
        }
        if (PreventiveApplication::query()->where('patient_id', $patient->id)->where('product_id', $product->id)
            ->whereNull('voided_at')->whereDate('applied_on', $applied->toDateString())->exists()) {
            throw new RowSkipped('Esa aplicación ya está registrada en esa fecha.');
        }

        return $this->preventive->apply([
            'patient_id' => $patient->id,
            'product_id' => $product->id,
            'applied_on' => $applied->toDateString(),
            'next_due_on' => $next?->toDateString(),
            'lot' => ($row['lote'] ?? '') ?: null,
            'notes' => ($row['notas'] ?? '') ?: null,
            'is_external' => true,
        ], $userId);
    }

    /**
     * @param  array<string, string>  $row
     */
    private function appointment(array $row): Appointment
    {
        $patient = $this->findPatient($row);
        $service = $this->named(AppointmentService::query()->where('is_active', true)->get(), 'name', $row['servicio'])
            ?? throw new RowRejected("No hay un servicio activo llamado «{$row['servicio']}».");
        $staff = null;
        if (($row['profesional'] ?? '') !== '') {
            $staff = $this->named(Staff::query()->get(), 'full_name', $row['profesional'])
                ?? throw new RowRejected("No encontramos en el personal a «{$row['profesional']}».");
        }
        $date = $this->date($row['fecha'], 'fecha') ?? throw new RowRejected('Falta la fecha.');
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(:00)?$/', $row['hora'], $time) !== 1) {
            throw new RowRejected('La hora va como HH:MM, en 24 horas.');
        }
        $startTime = sprintf('%02d:%s', (int) $time[1], $time[2]);
        if (mb_strlen($row['motivo'] ?? '') > 500) {
            throw new RowRejected('El motivo admite 500 caracteres.');
        }
        $start = $this->clock->at($date->toDateString(), $startTime);
        if (Appointment::query()->where('patient_id', $patient->id)->where('service_id', $service->getKey())->where('starts_at', $start->utc())->exists()) {
            throw new RowSkipped('Esa cita ya está en la agenda.');
        }

        return $this->appointments->create([
            'patient_id' => $patient->id,
            'service_id' => (string) $service->getKey(),
            'staff_id' => $staff?->getKey(),
            'date' => $date->toDateString(),
            'start_time' => $startTime,
            'visit_reason' => ($row['motivo'] ?? '') ?: null,
            'channel' => 'other',
        ]);
    }

    private function owner(string $document): Client
    {
        $number = ClientNormalizer::document($document);
        $matches = Client::query()->where('document_number', $number)->where('status', Client::STATUS_ACTIVE)->get();
        if ($matches->count() > 1) {
            throw new RowRejected("Hay más de un cliente con el documento {$number}.");
        }

        return $matches->first() ?? throw new RowRejected("No hay un cliente activo con el documento {$number}. Importa primero los clientes.");
    }

    /**
     * @return Collection<int, Patient>
     */
    private function patientsOf(Client $owner, string $name): Collection
    {
        $ids = PatientOwner::query()->where('client_id', $owner->id)->pluck('patient_id');

        return Patient::query()->whereIn('id', $ids)->where('status', Patient::STATUS_ACTIVE)->get()
            ->filter(fn (Patient $patient): bool => $this->key($patient->name) === $this->key($name))->values();
    }

    /**
     * @param  array<string, string>  $row
     */
    private function findPatient(array $row): Patient
    {
        $owner = $this->owner($row['documento_titular']);
        $matches = $this->patientsOf($owner, $row['paciente']);
        if ($matches->count() > 1) {
            throw new RowRejected("El titular tiene más de un paciente llamado «{$row['paciente']}».");
        }

        return $matches->first() ?? throw new RowRejected("{$owner->full_name} no tiene un paciente activo llamado «{$row['paciente']}».");
    }

    /** Acepta el nombre que se ve en pantalla o el código interno, sin importar mayúsculas ni tildes. */
    private function catalogCode(string $catalog, string $value, string $label, ?string $parent = null): string
    {
        $wanted = $this->key($value);
        foreach ($this->catalogs->items($catalog, $parent) as $item) {
            // «Hembra», «Carné de extranjería (CE)»: también vale el código.
            if ($this->key($item->name) === $wanted || $this->key($item->code) === $wanted) {
                return $item->code;
            }
        }

        throw new RowRejected("«{$value}» no es un valor de {$label} del sistema.");
    }

    /**
     * @template TModel of Model
     *
     * @param  Collection<int, TModel>  $models
     * @return TModel|null
     */
    private function named(Collection $models, string $attribute, string $value): ?Model
    {
        $matches = $models->filter(fn (Model $model): bool => $this->key((string) $model->getAttribute($attribute)) === $this->key($value));
        if ($matches->count() > 1) {
            throw new RowRejected("Hay más de un registro llamado «{$value}».");
        }

        return $matches->first();
    }

    private function key(string $value): string
    {
        return Str::of($value)->ascii()->lower()->squish()->value();
    }

    private function date(string $value, string $column): ?CarbonImmutable
    {
        if ($value === '') {
            return null;
        }
        if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $value, $parts) === 1) {
            [$day, $month, $year] = [(int) $parts[1], (int) $parts[2], (int) $parts[3]];
        } elseif (preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $value, $parts) === 1) {
            [$day, $month, $year] = [(int) $parts[3], (int) $parts[2], (int) $parts[1]];
        } else {
            throw new RowRejected("«{$column}» va como DD/MM/AAAA.");
        }
        if (! checkdate($month, $day, $year) || $year < 1900) {
            throw new RowRejected("«{$column}» no es una fecha que exista.");
        }

        return CarbonImmutable::create($year, $month, $day, 0, 0, 0, 'UTC') ?? throw new RowRejected("«{$column}» no es una fecha válida.");
    }

    private function today(): CarbonImmutable
    {
        // Las fechas del archivo no llevan hora: se comparan contra el día de la clínica.
        return CarbonImmutable::parse($this->clock->today()->toDateString(), 'UTC');
    }
}
