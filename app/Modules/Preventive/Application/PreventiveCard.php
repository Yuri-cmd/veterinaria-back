<?php

namespace App\Modules\Preventive\Application;

use App\Core\Files\PdfRenderer;
use App\Modules\Organization\Models\Organization;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use App\Modules\Preventive\Models\PreventiveApplication;
use App\Modules\Preventive\Models\PreventiveSchedule;

/** Carné de vacunación y desparasitación: se arma al pedirlo, con lo que está vigente. */
final class PreventiveCard
{
    public function __construct(private readonly PdfRenderer $renderer) {}

    public function render(Patient $patient): string
    {
        $organization = Organization::query()->find($patient->getAttribute('organization_id'));
        $clinic = (string) ($organization->trade_name ?? $organization?->legal_name);
        $owner = (string) PatientOwner::query()->with('client')->where('patient_id', $patient->id)->where('is_primary', true)->first()?->client?->full_name;

        $rows = PreventiveApplication::query()->with('professional')->where('patient_id', $patient->id)->whereNull('voided_at')->orderBy('applied_on')->get()
            ->map(fn (PreventiveApplication $row): string => '<tr><td>'.$row->applied_on->format('d/m/Y').'</td><td>'.e($row->product_name).'</td><td>'.e((string) $row->lot).'</td><td>'
                .e($row->is_external ? 'Declarada por el tutor' : (string) $row->professional?->name).'</td></tr>')->implode('');
        $next = PreventiveSchedule::query()->with('product')->where('patient_id', $patient->id)->where('status', 'pending')->orderBy('due_on')->get()
            ->map(fn (PreventiveSchedule $row): string => '<li>'.e((string) $row->product?->name).': '.$row->due_on->format('d/m/Y').($row->confirmed_at === null ? ' (sugerida)' : '').'</li>')->implode('');

        $html = '<!doctype html><html lang="es"><head><meta charset="utf-8"><style>
            @page { margin: 16mm; }
            body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #111; }
            h1 { font-size: 15pt; margin: 8px 0 2px; }
            .clinic { font-weight: bold; border-bottom: 2px solid #005e53; padding-bottom: 6px; }
            table { width: 100%; border-collapse: collapse; margin-top: 12px; }
            th, td { border: 1px solid #999; padding: 4px 6px; text-align: left; vertical-align: top; }
            th { background: #eef4f2; }
        </style></head><body>
            <div class="clinic">'.e($clinic).'</div>
            <h1>Carné de vacunación y desparasitación</h1>
            <p>'.e($patient->name).' · '.e((string) $patient->code).($owner === '' ? '' : ' · Tutor: '.e($owner)).'</p>
            '.($rows === '' ? '<p>Sin aplicaciones registradas.</p>' : '<table><thead><tr><th>Fecha</th><th>Producto</th><th>Lote</th><th>Aplicó</th></tr></thead><tbody>'.$rows.'</tbody></table>')
            .($next === '' ? '' : '<h1>Próximos refuerzos</h1><ul>'.$next.'</ul>').'
        </body></html>';

        return $this->renderer->render($html, ['Title' => 'Carné '.$patient->name, 'Author' => $clinic]);
    }
}
