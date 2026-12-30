<?php

namespace App\Modules\Preventive\Application;

use App\Modules\Preventive\Models\PreventiveApplication;
use App\Modules\Preventive\Models\PreventiveProduct;

/**
 * Lo que la clínica puede certificar: las vacunas que ella misma aplicó y siguen vigentes. Lo declarado por el tutor
 * (incluido lo traído de otro sistema) queda en el carné, pero no se certifica.
 */
final class VaccinationStatement
{
    /** Una línea por aplicación, de la más antigua a la más reciente. Vacío si no hay nada que certificar. */
    public function lines(string $patientId): string
    {
        return PreventiveApplication::query()->with('professional')->where('patient_id', $patientId)
            ->where('kind', 'vaccine')->where('is_external', false)->whereNull('voided_at')
            ->orderBy('applied_on')->orderBy('id')->get()
            ->map(function (PreventiveApplication $row): string {
                $manufacturer = (string) PreventiveProduct::query()->find($row->product_id)?->manufacturer;

                return '- '.implode(' · ', array_filter([
                    $row->applied_on->format('d/m/Y'),
                    $row->product_name.($manufacturer === '' ? '' : " ({$manufacturer})"),
                    $row->lot === null ? null : 'lote '.$row->lot.($row->expires_on === null ? '' : ', vence '.$row->expires_on->format('d/m/Y')),
                    $row->professional === null ? null : 'aplicó '.$row->professional->name,
                ]));
            })->implode("\n");
    }
}
