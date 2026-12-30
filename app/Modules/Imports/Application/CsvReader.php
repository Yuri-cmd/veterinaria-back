<?php

namespace App\Modules\Imports\Application;

use App\Core\Http\ApiProblem;
use App\Modules\Imports\Domain\ImportType;
use Illuminate\Support\Str;

/** Lee el CSV tal como lo guarda Excel en español: con `;` o `,`, en UTF-8 (con o sin BOM) o en Windows-1252. */
final class CsvReader
{
    public const MAX_ROWS = 1000;

    /**
     * @return array<int, array<string, string>> filas indexadas por su número en la hoja (la cabecera es la 1)
     */
    public function read(string $content, ImportType $type): array
    {
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        if (str_contains($content, "\0")) {
            throw $this->problem('El archivo no es un CSV. En Excel usa «Guardar como» → «CSV UTF-8».');
        }
        $content = (string) preg_replace('/^\x{FEFF}/u', '', $content);
        $stream = fopen('php://temp', 'r+') ?: throw $this->problem('No se pudo leer el archivo.');
        fwrite($stream, $content);
        rewind($stream);

        $firstLine = strtok($content, "\r\n") ?: '';
        $separator = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $header = fgetcsv($stream, null, $separator, '"', '');
        if ($header === false || $header === [null]) {
            throw $this->problem('El archivo está vacío.');
        }
        $keys = array_map(fn (?string $name): string => Str::of((string) $name)->ascii()->lower()->trim()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->value(), $header);
        $missing = array_diff(array_column(array_filter($type->columns(), fn (array $column): bool => $column['required']), 'key'), $keys);
        if ($missing !== []) {
            throw $this->problem('Faltan columnas en el archivo: '.implode(', ', $missing).'. Descarga la plantilla y copia tus datos en ella.');
        }

        $rows = [];
        $number = 1;
        while (($line = fgetcsv($stream, null, $separator, '"', '')) !== false) {
            $number++;
            $values = array_map(fn (?string $value): string => trim((string) $value), $line);
            if (implode('', $values) === '') {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw $this->problem('El archivo tiene más de '.self::MAX_ROWS.' filas. Divídelo en varios archivos.');
            }
            $row = [];
            foreach ($keys as $index => $key) {
                $row[$key] = $values[$index] ?? '';
            }
            $rows[$number] = $row;
        }
        fclose($stream);
        if ($rows === []) {
            throw $this->problem('El archivo no tiene filas con datos.');
        }

        return $rows;
    }

    private function problem(string $detail): ApiProblem
    {
        return new ApiProblem(422, $detail, 'invalid_file');
    }
}
