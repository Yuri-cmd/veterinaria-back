<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Horario semanal de trabajo de cada persona, por sede (puede trabajar en varias). Las horas son locales de la
        // clínica. Sin tramos en una sede = sin restricción propia: rige el horario de la sede.
        Schema::create('staff_schedule_blocks', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('staff_id');
            $table->ulid('branch_id');
            $table->unsignedTinyInteger('weekday');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->foreign('staff_id')->references('id')->on('staff')->cascadeOnDelete();
            $table->foreign(['organization_id', 'branch_id'])->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
            $table->unique(['staff_id', 'branch_id', 'weekday', 'starts_at'], 'staff_blocks_unique');
        });

        // Vacaciones, licencias, permisos y capacitaciones: bloquean la agenda de esa persona. Con horas = un permiso
        // de unas horas en un solo día. No se borran: se cancelan.
        Schema::create('staff_absences', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('staff_id');
            $table->string('kind', 20);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->time('starts_time')->nullable();
            $table->time('ends_time')->nullable();
            $table->string('note', 200)->nullable();
            $table->string('status', 10)->default('active');
            $table->string('cancel_reason', 200)->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->index(['staff_id', 'starts_on', 'ends_on']);
            $table->foreign('staff_id')->references('id')->on('staff')->cascadeOnDelete();
        });

        // Guardias: turnos de un día concreto que suman disponibilidad fuera del horario semanal.
        Schema::create('staff_on_call', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->ulid('staff_id');
            $table->ulid('branch_id');
            $table->date('on_date');
            $table->time('starts_time');
            $table->time('ends_time');
            $table->string('note', 200)->nullable();
            $table->string('status', 10)->default('active');
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsUtc();
            $table->index(['staff_id', 'on_date']);
            $table->foreign('staff_id')->references('id')->on('staff')->cascadeOnDelete();
            $table->foreign(['organization_id', 'branch_id'])->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_on_call');
        Schema::dropIfExists('staff_absences');
        Schema::dropIfExists('staff_schedule_blocks');
    }
};
