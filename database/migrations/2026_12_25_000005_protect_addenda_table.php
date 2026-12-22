<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Las adendas son solo de inserción, igual que las bitácoras: MySQL rechaza modificarlas o borrarlas. */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared("CREATE TRIGGER addenda_no_update BEFORE UPDATE ON addenda FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Una adenda no se puede modificar'");
        DB::unprepared("CREATE TRIGGER addenda_no_delete BEFORE DELETE ON addenda FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Una adenda no se puede borrar'");
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS addenda_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS addenda_no_delete');
    }
};
