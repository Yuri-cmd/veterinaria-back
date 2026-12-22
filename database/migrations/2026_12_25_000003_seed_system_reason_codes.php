<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Motivos del sistema: son datos que el producto necesita para funcionar, por eso van en una migración y no en
 * un seeder de desarrollo. Cada organización puede agregar los suyos o desactivar estos.
 */
return new class extends Migration
{
    /** @var array<string, list<array{0: string, 1: string, 2?: bool}>> */
    private const REASONS = [
        'appointment_cancellation' => [
            ['client_request', 'A pedido del tutor'],
            ['client_no_contact', 'No se pudo contactar al tutor'],
            ['patient_condition', 'Cambio en el estado del paciente'],
            ['patient_deceased', 'Fallecimiento del paciente'],
            ['clinic_rescheduled', 'Reprogramada por la clínica'],
            ['professional_unavailable', 'Profesional no disponible'],
            ['duplicate', 'Cita duplicada'],
            ['other', 'Otro motivo', true],
        ],
        'document_annulment' => [
            ['data_error', 'Error en los datos'],
            ['wrong_patient', 'Emitido al paciente equivocado'],
            ['wrong_client', 'Emitido al tutor equivocado'],
            ['duplicate', 'Documento duplicado'],
            ['replaced', 'Reemplazado por otro documento'],
            ['other', 'Otro motivo', true],
        ],
        'clinical_override' => [
            ['documented_tolerance', 'Tolerancia previa documentada'],
            ['no_alternative', 'Sin alternativa terapéutica'],
            ['specialist_indication', 'Indicación del especialista'],
            ['benefit_outweighs_risk', 'El beneficio supera el riesgo (evaluado)'],
            ['other', 'Otro motivo', true],
        ],
        'late_entry' => [
            ['connectivity_outage', 'Caída de internet o del sistema'],
            ['emergency_care', 'Atención de emergencia en curso'],
            ['paper_transcription', 'Transcripción desde formulario en papel'],
            ['other', 'Otro motivo', true],
        ],
        'addendum' => [
            ['correction', 'Corrección de un dato registrado'],
            ['additional_finding', 'Hallazgo o información adicional'],
            ['result_received', 'Resultado recibido después del cierre'],
            ['other', 'Otro motivo', true],
        ],
    ];

    public function up(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s.u');
        $rows = [];
        foreach (self::REASONS as $category => $reasons) {
            foreach ($reasons as $order => $reason) {
                $rows[] = [
                    'id' => (string) Str::ulid(),
                    'organization_id' => null,
                    'category' => $category,
                    'code' => $reason[0],
                    'label' => $reason[1],
                    'requires_note' => $reason[2] ?? false,
                    'is_active' => true,
                    'sort_order' => ($order + 1) * 10,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        DB::table('reason_codes')->insert($rows);
    }

    public function down(): void
    {
        DB::table('reason_codes')->whereNull('organization_id')->delete();
    }
};
