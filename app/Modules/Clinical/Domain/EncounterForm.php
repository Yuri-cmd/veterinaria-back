<?php

namespace App\Modules\Clinical\Domain;

/**
 * Estructura del formulario de consulta: qué se examina y con qué valores. Vive en código porque es parte del
 * contrato clínico; las plantillas por especie o motivo (R18) se montan encima, sin cambiar estos ítems.
 */
final class EncounterForm
{
    public const SECTION_GENERAL = 'general';

    public const SECTION_SYSTEM = 'system';

    public const NOT_EVALUATED = 'not_evaluated';

    public const NORMAL = 'normal';

    public const ABNORMAL = 'abnormal';

    /** @var array<string, string> */
    public const STATUSES = [self::NORMAL => 'Normal', self::ABNORMAL => 'Anormal', self::NOT_EVALUATED => 'No evaluado'];

    /** @var array<string, string> Dato que cuenta quien trae al paciente, o que el profesional comprueba. */
    public const SOURCES = ['reported' => 'Reportado', 'observed' => 'Observado'];

    /** @var array<string, string> */
    public const GENERAL = [
        'attitude' => 'Actitud', 'body_condition' => 'Condición corporal', 'hydration' => 'Hidratación', 'mucous' => 'Mucosas',
        'pain' => 'Dolor', 'mobility' => 'Movilidad', 'general_state' => 'Estado general',
    ];

    /** @var array<string, string> */
    public const SYSTEMS = [
        'cardiovascular' => 'Cardiovascular', 'respiratory' => 'Respiratorio', 'digestive' => 'Digestivo', 'neurological' => 'Neurológico',
        'integumentary' => 'Piel y pelaje', 'musculoskeletal' => 'Musculoesquelético', 'ophthalmic' => 'Ojos', 'auditory' => 'Oídos',
        'genitourinary' => 'Genitourinario', 'lymphatic' => 'Ganglios linfáticos', 'oral' => 'Boca y dientes',
    ];

    /** @var array<string, string> */
    public const ANAMNESIS = [
        'an_onset' => 'Inicio', 'an_evolution' => 'Evolución', 'an_symptoms' => 'Síntomas', 'an_diet' => 'Alimentación', 'an_water' => 'Agua',
        'an_elimination' => 'Eliminación', 'an_behavior' => 'Comportamiento', 'an_exposure' => 'Exposición', 'an_previous_meds' => 'Medicamentos previos',
    ];

    /** @var array<string, string> */
    public const SEVERITIES = ['mild' => 'Leve', 'moderate' => 'Moderada', 'severe' => 'Grave', 'critical' => 'Crítica'];

    /** @var array<string, string> */
    public const PROGNOSES = ['good' => 'Bueno', 'reserved' => 'Reservado', 'guarded' => 'Cuidado', 'poor' => 'Malo'];

    /** @var array<string, string> */
    public const REPORTERS = ['owner' => 'El titular', 'caretaker' => 'Un cuidador', 'other' => 'Otra persona'];

    /** @return array<string, string> */
    public static function items(string $section): array
    {
        return $section === self::SECTION_SYSTEM ? self::SYSTEMS : self::GENERAL;
    }

    /** @return list<array{section: string, item: string}> */
    public static function allItems(): array
    {
        $all = [];
        foreach ([self::SECTION_GENERAL, self::SECTION_SYSTEM] as $section) {
            foreach (array_keys(self::items($section)) as $item) {
                $all[] = ['section' => $section, 'item' => $item];
            }
        }

        return $all;
    }

    /** @return array<string, mixed> Lo que necesita la pantalla para dibujar el formulario sin repetir textos. */
    public static function describe(): array
    {
        return [
            'kinds' => EncounterKind::options(),
            'general' => self::GENERAL, 'systems' => self::SYSTEMS, 'anamnesis' => self::ANAMNESIS,
            'statuses' => self::STATUSES, 'sources' => self::SOURCES,
            'severities' => self::SEVERITIES, 'prognoses' => self::PROGNOSES, 'reporters' => self::REPORTERS,
        ];
    }
}
