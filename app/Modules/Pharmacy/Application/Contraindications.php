<?php

namespace App\Modules\Pharmacy\Application;

use App\Modules\Clinical\Models\PatientDiagnosis;
use App\Modules\Patients\Application\Actions\SavePatientBackground;
use App\Modules\Patients\Models\PatientHistoryItem;
use App\Modules\Pharmacy\Domain\ConditionMatch;
use App\Modules\Pharmacy\Domain\Substance;
use App\Modules\Pharmacy\Models\Contraindication;
use App\Modules\Pharmacy\Models\Medication;

/** Cruza los medicamentos con las condiciones crónicas y los problemas activos del paciente. */
final class Contraindications
{
    /**
     * Una fila por medicamento y regla que aplica a este paciente.
     *
     * @param  iterable<Medication>  $medications
     * @return list<array{medication_id: string, medication: string, contraindication_id: string, condition: string, matched: string, note: string|null}>
     */
    public function conflicts(string $patientId, iterable $medications): array
    {
        $rules = Contraindication::query()->orderBy('condition')->get();
        if ($rules->isEmpty()) {
            return [];
        }
        $conditions = $this->conditionsOf($patientId);
        $found = [];
        $seen = [];
        foreach ($medications as $medication) {
            foreach ($rules as $rule) {
                $key = $medication->id.'|'.$rule->id;
                if (isset($seen[$key]) || ! Substance::matches($medication->active_ingredient_key, $rule->active_ingredient_key)) {
                    continue;
                }
                $matched = $this->firstMention($rule, $conditions);
                if ($matched !== null) {
                    $seen[$key] = true;
                    $found[] = [
                        'medication_id' => $medication->id, 'medication' => $medication->name, 'contraindication_id' => $rule->id,
                        'condition' => $rule->condition, 'matched' => $matched, 'note' => $rule->note,
                    ];
                }
            }
        }

        return $found;
    }

    /**
     * Cómo se llama cada condición vigente del paciente y los textos con los que se puede reconocer.
     *
     * @return list<array{label: string, texts: list<string>}>
     */
    private function conditionsOf(string $patientId): array
    {
        $conditions = [];
        $chronic = PatientHistoryItem::query()->where('patient_id', $patientId)->where('kind', 'chronic')->where('status', 'active')->pluck('title');
        foreach ($chronic as $title) {
            $conditions[] = ['label' => (string) $title, 'texts' => [SavePatientBackground::substanceKey((string) $title)]];
        }
        $problems = PatientDiagnosis::query()->where('patient_id', $patientId)->where('status', PatientDiagnosis::ACTIVE)->with('diagnosis')->get();
        foreach ($problems as $problem) {
            $diagnosis = $problem->diagnosis;
            if ($diagnosis !== null) {
                $names = [$diagnosis->name, ...($diagnosis->synonyms ?? [])];
                $conditions[] = ['label' => $diagnosis->name, 'texts' => array_map(SavePatientBackground::substanceKey(...), $names)];
            }
        }

        return $conditions;
    }

    /**
     * @param  list<array{label: string, texts: list<string>}>  $conditions
     */
    private function firstMention(Contraindication $rule, array $conditions): ?string
    {
        $terms = array_map(SavePatientBackground::substanceKey(...), [$rule->condition, ...($rule->aliases ?? [])]);
        foreach ($conditions as $condition) {
            foreach ($condition['texts'] as $text) {
                foreach ($terms as $term) {
                    if (ConditionMatch::mentions($text, $term)) {
                        return $condition['label'];
                    }
                }
            }
        }

        return null;
    }
}
