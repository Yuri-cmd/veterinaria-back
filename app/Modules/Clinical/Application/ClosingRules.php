<?php

namespace App\Modules\Clinical\Application;

use App\Modules\Clinical\Domain\EncounterForm;
use App\Modules\Clinical\Models\Encounter;

/** Qué debe estar completo para cerrar una consulta. Cada regla devuelve una frase que la pantalla muestra tal cual. */
final class ClosingRules
{
    /** @return list<string> */
    public function missing(Encounter $encounter): array
    {
        $missing = [];

        if ($this->blank($encounter->reason)) {
            $missing[] = 'Escribe el motivo de la consulta.';
        }
        if (! $this->anamnesisFilled($encounter)) {
            $missing[] = 'Registra al menos un dato de la anamnesis (por ejemplo, los síntomas).';
        }

        $items = $encounter->examItems()->get();
        if (! $items->contains(fn ($item): bool => $item->status !== EncounterForm::NOT_EVALUATED)) {
            $missing[] = 'Marca al menos un ítem del examen como normal o anormal.';
        }
        foreach ($items as $item) {
            if ($item->status === EncounterForm::ABNORMAL && $this->blank($item->finding)) {
                $labels = EncounterForm::items($item->section);
                $missing[] = 'Describe el hallazgo anormal en «'.($labels[$item->item] ?? $item->item).'».';
            }
        }

        if ($this->blank($encounter->assessment)) {
            $missing[] = 'Escribe la evaluación o impresión clínica.';
        }

        return [...$missing, ...app(EncounterForms::class)->missing($encounter)];
    }

    private function anamnesisFilled(Encounter $encounter): bool
    {
        foreach (array_keys(EncounterForm::ANAMNESIS) as $field) {
            if (! $this->blank($encounter->getAttribute($field))) {
                return true;
            }
        }

        return false;
    }

    private function blank(mixed $value): bool
    {
        return ! is_string($value) || trim($value) === '';
    }
}
