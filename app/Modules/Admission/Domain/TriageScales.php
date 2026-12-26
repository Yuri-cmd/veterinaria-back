<?php

namespace App\Modules\Admission\Domain;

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

    /**
     * @return array<string, mixed>
     */
    public static function describe(): array
    {
        $scales = [];
        foreach (self::SCALES as $key => $options) {
            $scales[$key] = array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($options), $options);
        }

        return [
            'scales' => $scales,
            'flags' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(self::FLAGS), self::FLAGS),
            'priorities' => array_map(fn (AdmissionPriority $priority): array => ['value' => $priority->value, 'label' => $priority->label()], AdmissionPriority::cases()),
            'destinations' => array_map(fn (Destination $destination): array => ['value' => $destination->value, 'label' => $destination->label()], Destination::cases()),
            'vital_units' => ['weight_kg' => 'kg', 'temperature_c' => '°C', 'heart_rate' => 'lpm', 'respiratory_rate' => 'rpm', 'blood_pressure' => 'mmHg', 'spo2' => '%'],
        ];
    }
}
