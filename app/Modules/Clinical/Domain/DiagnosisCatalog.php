<?php

namespace App\Modules\Clinical\Domain;

/** Clasificaciones y riesgos del catálogo de diagnósticos, con su texto en español. */
final class DiagnosisCatalog
{
    /** @var array<string, string> */
    public const CLASSIFICATIONS = [
        'infectious' => 'Infeccioso', 'parasitic' => 'Parasitario', 'digestive' => 'Digestivo', 'respiratory' => 'Respiratorio',
        'urinary' => 'Urinario', 'skin' => 'Piel', 'musculoskeletal' => 'Músculo-esquelético', 'cardiovascular' => 'Cardiovascular',
        'neurologic' => 'Neurológico', 'eye_ear' => 'Ojos y oídos', 'dental' => 'Dental', 'metabolic' => 'Metabólico y endocrino',
        'trauma' => 'Trauma y lesiones', 'neoplastic' => 'Oncológico', 'reproductive' => 'Reproductivo', 'other' => 'Otro',
    ];

    /** @var array<string, string> */
    public const RISKS = ['low' => 'Bajo', 'medium' => 'Medio', 'high' => 'Alto'];

    /**
     * @return array<string, mixed>
     */
    public static function describe(): array
    {
        return [
            'classifications' => collect(self::CLASSIFICATIONS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
            'risks' => collect(self::RISKS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
            'types' => collect(DiagnosisType::cases())->map(fn (DiagnosisType $type): array => ['value' => $type->value, 'label' => $type->label()])->all(),
        ];
    }
}
