<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->char('organization_id', 26)->nullable();
            $table->char('user_id', 26)->nullable();
            $table->string('type', 60);
            $table->string('severity', 10)->default('info');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->text('metadata')->nullable();
            $table->dateTime('occurred_at', 6);

            $table->index(['organization_id', 'occurred_at']);
            $table->index(['organization_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
    }
};
