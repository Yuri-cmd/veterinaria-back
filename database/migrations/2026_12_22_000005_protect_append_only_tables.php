<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Las bitácoras son solo de inserción: MySQL rechaza UPDATE y DELETE sin importar qué usuario de BD los ejecute
 * (en producción, además, el usuario de la app no recibe esos permisos; ver R6).
 * TRUNCATE no activa triggers: lo cubre el permiso DROP/TRUNCATE de la BD y la verificación de la cadena contra
 * audit_chain_heads.
 */
return new class extends Migration
{
    private const TABLES = ['audit_logs', 'security_events', 'access_logs'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_no_update BEFORE UPDATE ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Registro de solo inserción: no se puede modificar'");
            DB::unprepared("CREATE TRIGGER {$table}_no_delete BEFORE DELETE ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Registro de solo inserción: no se puede borrar'");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_update");
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_delete");
        }
    }
};
