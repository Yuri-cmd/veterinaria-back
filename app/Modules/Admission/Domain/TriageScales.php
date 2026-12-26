<?php

namespace App\Modules\Admission\Domain;

use App\Core\Catalogs\CatalogItem;
use App\Core\Catalogs\Catalogs;

/** Escalas del triaje. Describen lo observado; el sistema no diagnostica ni sustituye el criterio del profesional. */
final class TriageScales
{
    /** @var array<string, array<string, string>> */
    public const SCALES = [
        'consciousness' => ['alert' => 'Alerta', 'depressed' => 'Decaído', 'stupor' => 'Estuporoso', 'comatose' => 'Comatoso'],
        'hydration' => ['normal' => 'Normal', 'mild' => 'Deshidratación leve', 'moderate' => 'Deshidratación moderada', 'severe' => 'Deshidratación grave'],
        'mucous' => ['pink' => 'Rosadas', 'pale' => 'Pálidas', 'cyanotic' => 'Cianóticas', 'icteric' => 'Ictéricas', 'injected' => 'Congestivas'],
        'capillary_refill' => ['lt2' => 'Menos de 2 segundos', '2to3' => '2 a 3 segundos', 'gt3' => 'Más de 3 segundos'],
        'mobility' => ['normal' => 'Normal', 'limited' => 'Limitada', 'unable' => 'No se mueve'],
        'breathing' => ['normal' => 'Normal', 'labored' => 'Laboriosa', 'distress' => 'Dificultad respiratoria'],
    ];

    /** Banderas clínicas: alertas para el equipo, sin diagnóstico automático. */
    public const FLAGS = [
        'bleeding' => 'Sangrado', 'seizures' => 'Convulsiones', 'respiratory_distress' => 'Dificultad respiratoria',
        'trauma' => 'Trauma', 'vomiting' => 'Vómitos o diarrea', 'poisoning' => 'Posible intoxicación', 'other' => 'Otro signo relevante',
    ];

    /** Catálogo de cada escala; la clínica renombra o desactiva opciones desde Administración → Catálogos. */
    public static function catalogOf(string $scale): string
    {
        return 'triage_'.$scale;
    }

    public const FLAG_CATALOG = 'triage_flag';

    /**
     * Opciones vigentes de la clínica (con sus nombres) y, aparte, todos los nombres —también de opciones ya
     * desactivadas— para mostrar triajes antiguos sin perder su texto.
     *
     * @return array<string, mixed>
     */
    public static function describe(Catalogs $catalogs): array
    {
        $options = fn (string $catalog): array => $catalogs->items($catalog)
            ->map(fn (CatalogItem $item): array => ['value' => $item->code, 'label' => $item->name])->all();
        $names = fn (string $catalog): array => $catalogs->items($catalog, includeInactive: true)->mapWithKeys(fn (CatalogItem $item): array => [$item->code => $item->name])->all();

        $scales = [];
        $labels = [];
        foreach (array_keys(self::SCALES) as $scale) {
            $scales[$scale] = $options(self::catalogOf($scale));
            $labels[$scale] = $names(self::catalogOf($scale));
        }
        $labels['flags'] = $names(self::FLAG_CATALOG);

        return [
            'scales' => $scales,
            'labels' => $labels,
            'flags' => $options(self::FLAG_CATALOG),
            'priorities' => array_map(fn (AdmissionPriority $priority): array => ['value' => $priority->value, 'label' => $priority->label()], AdmissionPriority::cases()),
            'destinations' => array_map(fn (Destination $destination): array => ['value' => $destination->value, 'label' => $destination->label()], Destination::cases()),
            'vital_units' => ['weight_kg' => 'kg', 'temperature_c' => '°C', 'heart_rate' => 'lpm', 'respiratory_rate' => 'rpm', 'blood_pressure' => 'mmHg', 'spo2' => '%'],
        ];
    }
}
