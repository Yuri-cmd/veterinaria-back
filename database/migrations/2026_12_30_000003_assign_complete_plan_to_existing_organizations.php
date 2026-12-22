<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Las clínicas que ya existían reciben la edición Integral, para que nada de lo que usaban quede bloqueado. El área
 * comercial ajusta luego cada una desde la plataforma.
 */
return new class extends Migration
{
    private const FEATURES = ['laboratory', 'imaging', 'surgery', 'hospitalization', 'pharmacy', 'billing', 'grooming', 'boarding', 'client_portal', 'notifications', 'reports', 'ai_assistant'];

    public function up(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s.u');
        foreach (DB::table('organizations')->whereNull('plan')->pluck('id') as $organizationId) {
            DB::table('organizations')->where('id', $organizationId)->update(['plan' => 'complete']);
            DB::table('organization_features')->insertOrIgnore(array_map(fn (string $feature): array => [
                'organization_id' => $organizationId, 'feature' => $feature, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now,
            ], self::FEATURES));
        }
    }

    public function down(): void
    {
        DB::table('organization_features')->delete();
        DB::table('organizations')->update(['plan' => null]);
    }
};
