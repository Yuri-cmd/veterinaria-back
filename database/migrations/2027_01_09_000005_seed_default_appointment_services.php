<?php

use App\Core\Tenancy\TenantContext;
use App\Modules\Scheduling\Application\DefaultServices;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Las clínicas que ya existían reciben los servicios iniciales de la agenda (las nuevas los reciben al darse de alta). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('organizations')->pluck('id') as $organizationId) {
            app(TenantContext::class)->runAs((string) $organizationId, fn () => app(DefaultServices::class)->seed());
        }
    }

    public function down(): void {}
};
