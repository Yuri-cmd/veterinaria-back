<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_owners', function (Blueprint $table): void {
            // Con qué se respalda la autorización («firmó el formato el 12/01», «lo confirmó el titular por teléfono»).
            $table->string('evidence', 200)->nullable()->after('can_authorize_procedures');
            $table->ulid('granted_by')->nullable()->after('evidence');
            // Cuándo se terminó a mano: corta la autorización de inmediato (ends_at es la vigencia pactada, por días).
            $table->dateTime('ended_at', 6)->nullable()->after('ends_at');
        });
    }

    public function down(): void
    {
        Schema::table('patient_owners', function (Blueprint $table): void {
            $table->dropColumn(['evidence', 'granted_by', 'ended_at']);
        });
    }
};
