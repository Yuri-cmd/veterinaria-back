<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attachments', function (Blueprint $table): void {
            $table->ulid('follow_up_id')->nullable()->after('encounter_id');
            $table->foreign(['organization_id', 'follow_up_id'], 'attachment_followup_fk')->references(['organization_id', 'id'])->on('follow_ups')->restrictOnDelete();
        });
        // El mensaje que salió desde el sistema, para mostrar si de verdad llegó a enviarse.
        Schema::table('follow_up_events', function (Blueprint $table): void {
            $table->foreignUlid('outbound_message_id')->nullable()->after('note')->constrained('outbound_messages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('follow_up_events', fn (Blueprint $table) => $table->dropConstrainedForeignId('outbound_message_id'));
        Schema::table('attachments', function (Blueprint $table): void {
            $table->dropForeign('attachment_followup_fk');
            $table->dropColumn('follow_up_id');
        });
    }
};
