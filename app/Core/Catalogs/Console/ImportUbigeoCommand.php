<?php

namespace App\Core\Catalogs\Console;

use App\Core\Catalogs\Ubigeo;
use Illuminate\Console\Command;

/**
 * Carga el ubigeo INEI completo desde un CSV oficial con las columnas: ubigeo, departamento, provincia, distrito
 * (una fila por distrito; separador coma o punto y coma; UTF-8). Es idempotente: se puede volver a ejecutar.
 */
final class ImportUbigeoCommand extends Command
{
    protected $signature = 'vms:ubigeo:import {path : Ruta del CSV con ubigeo, departamento, provincia y distrito}';

    protected $description = 'Importa el ubigeo INEI (departamentos, provincias y distritos) desde un CSV oficial';

    public function handle(): int
    {
        $path = (string) $this->argument('path');
        $handle = is_readable($path) ? fopen($path, 'r') : false;
        if ($handle === false) {
            $this->error("No se puede leer {$path}.");

            return self::FAILURE;
        }

        $first = (string) fgets($handle);
        $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $header = array_map(fn (string $column): string => mb_strtolower(trim($column, " \t\n\r\0\x0B\u{FEFF}\"")), str_getcsv($first, $separator, '"', ''));
        $index = array_flip($header);
        foreach (['ubigeo', 'departamento', 'provincia', 'distrito'] as $required) {
            if (! isset($index[$required])) {
                $this->error("Falta la columna {$required}.");
                fclose($handle);

                return self::FAILURE;
            }
        }

        $rows = [];
        while (($line = fgetcsv($handle, 0, $separator, '"', '')) !== false) {
            $code = str_pad(trim((string) ($line[$index['ubigeo']] ?? '')), 6, '0', STR_PAD_LEFT);
            if (! preg_match('/^\d{6}$/', $code) || str_ends_with($code, '00')) {
                continue;
            }
            $department = substr($code, 0, 2).'0000';
            $province = substr($code, 0, 4).'00';
            $rows[$department] = ['code' => $department, 'name' => trim((string) $line[$index['departamento']]), 'level' => 'department', 'parent_code' => null];
            $rows[$province] = ['code' => $province, 'name' => trim((string) $line[$index['provincia']]), 'level' => 'province', 'parent_code' => $department];
            $rows[$code] = ['code' => $code, 'name' => trim((string) $line[$index['distrito']]), 'level' => 'district', 'parent_code' => $province];
        }
        fclose($handle);

        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            Ubigeo::query()->upsert($chunk, ['code'], ['name', 'level', 'parent_code']);
        }

        $counts = collect($rows)->countBy('level');
        $this->info(sprintf('Ubigeo cargado: %d departamentos, %d provincias, %d distritos.', $counts['department'] ?? 0, $counts['province'] ?? 0, $counts['district'] ?? 0));

        return self::SUCCESS;
    }
}
