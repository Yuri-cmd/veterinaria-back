<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Solicitud de un cliente sobre sus datos personales (acceso, rectificación, cancelación u oposición).
        Schema::create('privacy_requests', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('client_id');
            $table->string('code', 20);
            $table->string('type', 20);
            $table->string('channel', 20);
            $table->date('received_on');
            // Plazo de respuesta (días hábiles según el tipo) calculado al registrar: no cambia aunque cambie la configuración.
            $table->date('due_on');
            // Si la pide un representante, quién es (el texto libre no va a la bitácora).
            $table->string('requester_name', 200)->nullable();
            $table->text('detail');
            // Cómo se comprobó que quien pide es el titular de los datos.
            $table->string('identity_check', 20);
            $table->string('status', 12)->default('received');
            $table->text('resolution')->nullable();
            $table->dateTime('resolved_at', 6)->nullable();
            $table->foreignUlid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->lockVersion();
            $table->timestampsUtc();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'status', 'due_on']);
            $table->index(['client_id', 'received_on']);
            $table->foreign(['organization_id', 'client_id'])->references(['organization_id', 'id'])->on('clients')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE privacy_requests ADD CONSTRAINT privacy_requests_type_check CHECK (type IN ('access', 'rectification', 'cancellation', 'opposition'))");
        DB::statement("ALTER TABLE privacy_requests ADD CONSTRAINT privacy_requests_status_check CHECK (status IN ('received', 'in_review', 'fulfilled', 'rejected', 'withdrawn'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('privacy_requests');
    }
};
