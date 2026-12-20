<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lecturas, descargas y exportaciones de información sensible (§31).
        Schema::create('access_logs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->char('organization_id', 26);
            $table->char('branch_id', 26)->nullable();
            $table->char('user_id', 26)->nullable();
            $table->string('action', 40);
            $table->string('resource_type', 100);
            $table->string('resource_id', 64);
            $table->string('reason', 500)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->dateTime('occurred_at', 6);

            $table->index(['organization_id', 'occurred_at']);
            $table->index(['organization_id', 'resource_type', 'resource_id']);
            $table->index(['organization_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_logs');
    }
};
