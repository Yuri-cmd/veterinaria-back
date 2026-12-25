<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // El analizador ngram parte el texto en trozos de 2 letras: sirve para apellidos mal escritos y para teléfonos parciales.
        DB::statement('ALTER TABLE clients ADD FULLTEXT INDEX clients_search_text_ft (search_text) WITH PARSER ngram');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE clients DROP INDEX clients_search_text_ft');
    }
};
