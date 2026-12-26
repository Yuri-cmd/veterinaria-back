<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Motivos para cancelar una admisión (R15): el sistema los trae y cada clínica puede agregar los suyos. */
return new class extends Migration
{
    private const REASONS = [
        ['left_before_care', 'Se retiró antes de ser atendido'],
        ['registered_by_mistake', 'Se registró por error'],
        ['duplicate', 'Admisión duplicada'],
        ['other', 'Otro motivo', true],
    ];

    public function up(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s.u');
        $rows = [];
        foreach (self::REASONS as $order => $reason) {
            $rows[] = [
                'id' => (string) Str::ulid(), 'organization_id' => null, 'category' => 'admission_cancellation',
                'code' => $reason[0], 'label' => $reason[1], 'requires_note' => $reason[2] ?? false,
                'is_active' => true, 'sort_order' => ($order + 1) * 10, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('reason_codes')->insert($rows);
    }

    public function down(): void
    {
        DB::table('reason_codes')->whereNull('organization_id')->where('category', 'admission_cancellation')->delete();
    }
};
