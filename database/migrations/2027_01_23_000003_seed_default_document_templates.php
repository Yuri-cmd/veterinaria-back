<?php

use App\Core\Tenancy\TenantContext;
use App\Modules\Documents\Application\DefaultTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Las clínicas que ya existían reciben las plantillas mínimas (las nuevas las reciben al darse de alta). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('organizations')->pluck('id') as $organizationId) {
            app(TenantContext::class)->runAs((string) $organizationId, fn () => app(DefaultTemplates::class)->seed());
        }
    }

    public function down(): void {}
};
