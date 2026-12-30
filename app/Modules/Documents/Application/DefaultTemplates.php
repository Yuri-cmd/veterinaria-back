<?php

namespace App\Modules\Documents\Application;

use App\Modules\Documents\Domain\TemplateCategory;
use App\Modules\Documents\Models\DocumentTemplate;

/** Plantillas mínimas con las que nace cada clínica. Cada una puede editarse (crea una versión nueva). */
final class DefaultTemplates
{
    public function seed(): void
    {
        foreach (self::templates() as [$name, $category, $signature, $credential, $body]) {
            $template = DocumentTemplate::query()->firstOrCreate(['name' => $name], [
                'category' => $category, 'requires_signature' => $signature, 'requires_credential' => $credential, 'is_active' => true, 'current_version' => 1,
            ]);
            if ($template->wasRecentlyCreated) {
                $template->versions()->create(['version' => 1, 'body' => $body]);
            }
        }
    }

    /**
     * @return list<array{0: string, 1: TemplateCategory, 2: bool, 3: bool, 4: string}>
     */
    private static function templates(): array
    {
        $data = "Paciente: {{paciente}} ({{especie}})\nTutor: {{tutor}}, {{tutor_documento}}\nClínica: {{clinica}}, sede {{sede}}\nFecha: {{fecha}}";

        return [
            ['Consentimiento de atención', TemplateCategory::Consent, true, false, "{$data}\n\nAutorizo la evaluación clínica de {{paciente}} y los procedimientos básicos que se expliquen durante la consulta. Declaro haber entendido que podré hacer preguntas y retirar mi autorización.\n\n{{detalle}}"],
            ['Consentimiento de eutanasia', TemplateCategory::Consent, true, true, "{$data}\n\nAutorizo, de forma libre e informada, la eutanasia de {{paciente}}. He sido informado de las razones, del procedimiento, de las alternativas y de que es irreversible.\n\nMotivo y observaciones: {{detalle}}\n\nProfesional: {{profesional}}"],
            ['Informe clínico', TemplateCategory::Report, false, true, "{$data}\n\nInforme:\n{{detalle}}\n\nProfesional: {{profesional}}"],
            ['Constancia de atención', TemplateCategory::Certificate, false, false, "{$data}\n\nSe deja constancia de que {{paciente}} fue atendido en {{clinica}}.\n\n{{detalle}}"],
            ['Certificado de vacunación', TemplateCategory::Vaccination, false, true, "{$data}\n{{identificacion}}\n\nCertifico que el paciente indicado recibió en esta clínica las siguientes vacunas:\n\n{{vacunas}}\n\n{{detalle}}\n\nProfesional: {{profesional}}"],
            ['Certificado de defunción', TemplateCategory::Certificate, false, true, "{$data}\n\nCertifico el fallecimiento del paciente indicado.\n\nCausa y circunstancias: {{detalle}}\n\nProfesional: {{profesional}}"],
        ];
    }
}
