<?php

namespace App\Modules\Pharmacy\Application;

use App\Modules\Pharmacy\Domain\Substance;
use App\Modules\Pharmacy\Models\AdverseReaction;
use App\Modules\Pharmacy\Models\Medication;

final class AdverseReactions
{
    public const SEVERITY_LABELS = ['mild' => 'leve', 'moderate' => 'moderada', 'severe' => 'grave', 'life_threatening' => 'que puso en riesgo su vida'];

    /**
     * Aviso por cada medicamento que comparte principio activo con uno que ya le hizo daño al paciente.
     *
     * @param  iterable<Medication>  $medications
     * @return array<string, string> por id de medicamento
     */
    public function warningsFor(string $patientId, iterable $medications): array
    {
        $reactions = AdverseReaction::query()->with('medication')->where('patient_id', $patientId)->whereNull('voided_at')->orderByDesc('occurred_on')->get();
        $found = [];
        foreach ($medications as $medication) {
            foreach ($reactions as $reaction) {
                $previous = $reaction->medication;
                if ($previous !== null && Substance::matches($medication->active_ingredient_key, $previous->active_ingredient_key)) {
                    $severity = self::SEVERITY_LABELS[$reaction->severity] ?? $reaction->severity;
                    $found[$medication->id] = "{$medication->name}: este paciente ya tuvo una reacción {$severity} a {$previous->active_ingredient} el {$reaction->occurred_on->format('d/m/Y')}.";
                    break;
                }
            }
        }

        return $found;
    }
}
