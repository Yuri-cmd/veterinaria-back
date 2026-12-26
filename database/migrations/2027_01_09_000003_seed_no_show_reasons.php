<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Motivos de inasistencia a una cita (R15): el sistema los trae y cada clínica puede agregar los suyos. */
return new class extends Migration
{
    private const REASONS = [
        ['client_did_not_come', 'El tutor no se presentó'],
        ['client_late', 'Llegó demasiado tarde para atenderlo'],
        ['no_notice', 'No avisó'],
        ['other', 'Otro motivo', true],
    ];

    public function up(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s.u');
        $rows = [];
        foreach (self::REASONS as $order => $reason) {
            $rows[] = [
                'id' => (string) Str::ulid(), 'organization_id' => null, 'category' => 'appointment_no_show',
                'code' => $reason[0], 'label' => $reason[1], 'requires_note' => $reason[2] ?? false,
                'is_active' => true, 'sort_order' => ($order + 1) * 10, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('reason_codes')->insert($rows);
    }

    public function down(): void
    {
        DB::table('reason_codes')->whereNull('organization_id')->where('category', 'appointment_no_show')->delete();
    }
};
