<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tareas de la bandeja de trabajo (R7). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUlid('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('subject_type', 100)->nullable();
            $table->char('subject_id', 26)->nullable();
            $table->string('type', 60);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('priority', 10)->default('normal');
            $table->string('status', 20)->default('open');
            $table->foreignUlid('assignee_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('assignee_role', 60)->nullable();
            $table->dateTime('due_at', 6)->nullable();
            $table->dateTime('completed_at', 6)->nullable();
            $table->foreignUlid('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('dedupe_key', 150)->nullable();
            $table->lockVersion();
            $table->timestampsUtc();
            $table->index(['organization_id', 'status', 'assignee_user_id']);
            $table->index(['organization_id', 'status', 'assignee_role']);
            $table->index(['organization_id', 'dedupe_key']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
