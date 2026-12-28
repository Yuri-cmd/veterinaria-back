<?php

use App\Core\Tenancy\TenantContext;
use App\Modules\Pharmacy\Application\DefaultMedications;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Las clínicas que ya existían reciben los medicamentos frecuentes (las nuevas los reciben al darse de alta). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('organizations')->pluck('id') as $organizationId) {
            app(TenantContext::class)->runAs((string) $organizationId, fn () => app(DefaultMedications::class)->seed());
        }
    }

    public function down(): void {}
};
