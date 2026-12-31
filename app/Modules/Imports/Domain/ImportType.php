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

    /** Parte del nombre de la hoja de Excel que se busca para cada tipo. */
    public function sheetName(): string
    {
        return match ($this) {
            self::Clients => 'client',
            self::Patients => 'paciente',
            self::Vaccinations => 'vacuna',
            self::Appointments => 'cita',
        };
    }

    /**
     * Otros nombres de columna habituales en las hojas de las clínicas.
     *
     * @return array<string, string> alias => columna de la plantilla
     */
    public function aliases(): array
    {
        $owner = $this->spread('documento_titular', ['dni', 'ruc', 'documento', 'dni_propietario', 'dni_dueno', 'dni_tutor', 'dni_cliente', 'documento_propietario']);
        $patient = $this->spread('paciente', ['mascota', 'nombre_mascota', 'nombre_paciente']);
        $notes = $this->spread('notas', ['observaciones', 'observacion']);

        return match ($this) {
            self::Clients => [
                ...$this->spread('tipo_documento', ['tipo_doc', 'tipo_de_documento']),
                ...$this->spread('numero_documento', ['dni', 'ruc', 'dni_ruc', 'documento', 'nro_documento', 'n_documento', 'numero_de_documento']),
                ...$this->spread('nombre', ['cliente', 'propietario', 'dueno', 'nombre_completo', 'nombres_y_apellidos', 'apellidos_y_nombres', 'razon_social']),
                ...$this->spread('celular', ['cel', 'movil', 'whatsapp', 'numero_celular']),
                ...$this->spread('telefono', ['fijo', 'telefono_fijo']),
                ...$this->spread('correo', ['email', 'e_mail', 'correo_electronico']),
                ...$this->spread('direccion', ['domicilio']),
            ],
            self::Patients => [
                ...$owner, ...$notes,
                ...$this->spread('nombre', ['mascota', 'nombre_mascota', 'paciente', 'nombre_paciente']),
                ...$this->spread('fecha_nacimiento', ['f_nacimiento', 'fec_nac', 'fecha_de_nacimiento', 'nacimiento']),
                ...$this->spread('color', ['color_y_senas', 'senas']),
                ...$this->spread('microchip', ['chip', 'n_microchip']),
            ],
            self::Vaccinations => [
                ...$owner, ...$patient, ...$notes,
                ...$this->spread('producto', ['vacuna', 'antiparasitario']),
                ...$this->spread('fecha_aplicacion', ['fecha', 'fecha_de_aplicacion', 'fecha_vacuna']),
                ...$this->spread('proxima_fecha', ['proximo_refuerzo', 'proxima_dosis', 'refuerzo']),
            ],
            self::Appointments => [
                ...$owner, ...$patient,
                ...$this->spread('profesional', ['doctor', 'veterinario', 'medico']),
                ...$this->spread('motivo', ['motivo_de_la_cita', 'motivo_consulta']),
            ],
        };
    }

    /**
     * @param  list<string>  $aliases
     * @return array<string, string>
     */
    private function spread(string $column, array $aliases): array
    {
        return array_fill_keys($aliases, $column);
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
                $column('tipo_documento', false, 'DNI, RUC, CE o Pasaporte. Si falta: 8 dígitos es DNI y 11 es RUC.'),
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
