<?php

namespace App\Modules\Imports\Domain;

/** Qué se importa y con qué columnas. La plantilla que se descarga y la validación salen de aquí. */
enum ImportType: string
{
    case Clients = 'clients';
    case Patients = 'patients';
    case Vaccinations = 'vaccinations';
    case Appointments = 'appointments';

    public function label(): string
    {
        return match ($this) {
            self::Clients => 'Clientes',
            self::Patients => 'Pacientes',
            self::Vaccinations => 'Vacunas y desparasitaciones',
            self::Appointments => 'Citas futuras',
        };
    }

    /** Las vacunas y las citas quedan en la sede activa. */
    public function needsBranch(): bool
    {
        return $this === self::Vaccinations || $this === self::Appointments;
    }

    /**
     * @return list<array{key: string, required: bool, hint: string}>
     */
    public function columns(): array
    {
        $owner = ['key' => 'documento_titular', 'required' => true, 'hint' => 'Número de documento del titular, que ya debe estar registrado.'];
        $patient = ['key' => 'paciente', 'required' => true, 'hint' => 'Nombre del paciente tal como quedó registrado.'];
        $column = fn (string $key, bool $required, string $hint): array => ['key' => $key, 'required' => $required, 'hint' => $hint];

        return match ($this) {
            self::Clients => [
                $column('tipo_documento', true, 'DNI, RUC, CE o Pasaporte.'),
                $column('numero_documento', true, 'En Excel, da formato de texto a la columna para no perder los ceros.'),
                $column('nombre', true, 'Nombre completo o razón social.'),
                $column('tipo', false, 'persona o empresa. Si se deja vacío, es persona.'),
                $column('celular', false, '9 dígitos.'),
                $column('telefono', false, 'Fijo, con código de ciudad.'),
                $column('correo', false, 'Correo electrónico.'),
                $column('direccion', false, 'Calle y número.'),
            ],
            self::Patients => [
                $owner,
                $column('nombre', true, 'Nombre del paciente.'),
                $column('especie', true, 'Perro, Gato, Conejo, Ave… como en el sistema.'),
                $column('raza', false, 'Como aparece en el sistema.'),
                $column('sexo', false, 'Macho, Hembra o Por determinar.'),
                $column('fecha_nacimiento', false, 'DD/MM/AAAA.'),
                $column('color', false, 'Color o señas.'),
                $column('microchip', false, 'Número de microchip.'),
                $column('notas', false, 'Observaciones.'),
            ],
            self::Vaccinations => [
                $owner,
                $patient,
                $column('producto', true, 'Nombre igual al del catálogo de vacunas de la clínica.'),
                $column('fecha_aplicacion', true, 'DD/MM/AAAA.'),
                $column('proxima_fecha', false, 'DD/MM/AAAA. Si está, queda como refuerzo pendiente.'),
                $column('lote', false, 'Lote aplicado.'),
                $column('notas', false, 'Observaciones.'),
            ],
            self::Appointments => [
                $owner,
                $patient,
                $column('servicio', true, 'Nombre igual al de la agenda.'),
                $column('fecha', true, 'DD/MM/AAAA. Solo citas que aún no han pasado.'),
                $column('hora', true, 'HH:MM en 24 horas.'),
                $column('profesional', false, 'Nombre completo del personal.'),
                $column('motivo', false, 'Motivo de la cita.'),
            ],
        };
    }
}
