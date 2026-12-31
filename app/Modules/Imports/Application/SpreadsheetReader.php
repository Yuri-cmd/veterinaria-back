<?php

namespace App\Modules\Imports\Application;

use App\Core\Http\ApiProblem;
use App\Modules\Imports\Domain\ImportType;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Str;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use ZipArchive;

/**
 * Lee un Excel (.xlsx) o un CSV tal como lo guarda Excel en español. Devuelve las filas con los nombres de columna de la
 * plantilla, aunque el archivo use otros habituales («DNI», «Mascota»…).
 */
final class SpreadsheetReader
{
    public const MAX_ROWS = 1000;

    /** Un .xlsx es un zip: se limita lo que pesa descomprimido. */
    private const MAX_UNZIPPED_BYTES = 20 * 1024 * 1024;

    private const MAX_SCANNED_ROWS = 10000;

    /**
     * @return array<int, array<string, string>> filas indexadas por su número en la hoja (la cabecera es la 1)
     */
    public function read(string $path, ImportType $type): array
    {
        $signature = (string) file_get_contents($path, false, null, 0, 4);
        if ($signature === "\xD0\xCF\x11\xE0") {
            throw $this->problem('Es un Excel antiguo (.xls) o protegido con clave. Guárdalo como «Libro de Excel (.xlsx)» sin clave.');
        }

        return $this->table(str_starts_with($signature, "PK\x03\x04") ? $this->excel($path, $type) : $this->csv($path), $type);
    }

    /**
     * @return iterable<int, list<string>>
     */
    private function excel(string $path, ImportType $type): iterable
    {
        $this->assertReasonableSize($path);
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));
        try {
            $reader->open($path);
            $wanted = $this->sheetIndex($reader, $type);
            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheet->getIndex() !== $wanted) {
                    continue;
                }
                $number = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    if (++$number > self::MAX_SCANNED_ROWS) {
                        throw $this->tooManyRows();
                    }
                    yield $number => array_values(array_map(fn (mixed $value): string => $this->text($value), $row->toArray()));
                }
            }
        } catch (OpenSpoutException) {
            throw $this->problem('No se pudo abrir el Excel. Ábrelo, guárdalo de nuevo como .xlsx e inténtalo otra vez.');
        } finally {
            $reader->close();
        }
    }

    /** La hoja que se llama como lo que se importa («Pacientes»); si no hay, la primera. */
    private function sheetIndex(Reader $reader, ImportType $type): int
    {
        foreach ($reader->getSheetIterator() as $sheet) {
            if (str_contains($this->key($sheet->getName()), $type->sheetName())) {
                return $sheet->getIndex();
            }
        }

        return 0;
    }

    private function assertReasonableSize(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw $this->problem('El archivo está dañado.');
        }
        $total = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $total += $zip->statIndex($index)['size'] ?? 0;
        }
        $zip->close();
        if ($total > self::MAX_UNZIPPED_BYTES) {
            throw $this->problem('El Excel es demasiado grande. Copia solo los datos a un libro nuevo.');
        }
    }

    /**
     * @return iterable<int, list<string>>
     */
    private function csv(string $path): iterable
    {
        $content = (string) file_get_contents($path);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        if (str_contains($content, "\0")) {
            throw $this->problem('El archivo no es un Excel ni un CSV.');
        }
        $content = (string) preg_replace('/^\x{FEFF}/u', '', $content);
        $stream = fopen('php://temp', 'r+') ?: throw $this->problem('No se pudo leer el archivo.');
        fwrite($stream, $content);
        rewind($stream);

        $firstLine = strtok($content, "\r\n") ?: '';
        $separator = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $number = 0;
        while (($line = fgetcsv($stream, null, $separator, '"', '')) !== false) {
            if (++$number > self::MAX_SCANNED_ROWS) {
                throw $this->tooManyRows();
            }
            yield $number => array_map(fn (?string $value): string => (string) $value, $line);
        }
        fclose($stream);
    }

    /**
     * @param  iterable<int, list<string>>  $lines
     * @return array<int, array<string, string>>
     */
    private function table(iterable $lines, ImportType $type): array
    {
        $keys = null;
        $rows = [];
        foreach ($lines as $number => $line) {
            $values = array_map(fn (string $value): string => trim($value), $line);
            if (implode('', $values) === '') {
                continue;
            }
            if ($keys === null) {
                $keys = $this->header($values, $type);

                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw $this->tooManyRows();
            }
            $row = [];
            foreach ($keys as $index => $key) {
                $row[$key] = $values[$index] ?? '';
            }
            // Muchas clínicas llevan «Nombres» y «Apellidos» por separado.
            if ($type === ImportType::Clients && ($row['nombre'] ?? '') === '') {
                $row['nombre'] = trim(($row['nombres'] ?? '').' '.($row['apellidos'] ?? ''));
            }
            $rows[$number] = $row;
        }
        if ($rows === []) {
            throw $this->problem('El archivo no tiene filas con datos.');
        }

        return $rows;
    }

    /**
     * @param  list<string>  $header
     * @return list<string>
     */
    private function header(array $header, ImportType $type): array
    {
        $aliases = $type->aliases();
        $known = array_column($type->columns(), 'key');
        $keys = [];
        foreach ($header as $name) {
            $key = $this->key($name);
            // La columna con el nombre de la plantilla manda; un alias no la pisa.
            $key = in_array($key, $known, true) ? $key : ($aliases[$key] ?? $key);
            $keys[] = in_array($key, $keys, true) ? $key.'_repetida' : $key;
        }

        $present = $keys;
        if ($type === ImportType::Clients && in_array('nombres', $keys, true)) {
            $present[] = 'nombre';
        }
        $missing = array_diff(array_column(array_filter($type->columns(), fn (array $column): bool => $column['required']), 'key'), $present);
        if ($missing !== []) {
            throw $this->problem('Faltan columnas en el archivo: '.implode(', ', $missing).'. Descarga la plantilla y copia tus datos en ella.');
        }

        return $keys;
    }

    private function key(string $name): string
    {
        return Str::of($name)->ascii()->lower()->trim()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->value();
    }

    /** Excel guarda fechas, horas y números con su tipo: se pasan a texto como se escriben. */
    private function text(mixed $value): string
    {
        return match (true) {
            // Una hora sola viene como una fecha del año 1899.
            $value instanceof DateTimeInterface => (int) $value->format('Y') < 1901 ? $value->format('H:i') : $value->format('Y-m-d'),
            $value instanceof DateInterval => sprintf('%02d:%02d', $value->h, $value->i),
            is_float($value) && floor($value) === $value => number_format($value, 0, '', ''),
            is_scalar($value) => (string) $value,
            default => '',
        };
    }

    private function tooManyRows(): ApiProblem
    {
        return $this->problem('El archivo tiene más de '.self::MAX_ROWS.' filas. Divídelo en varios archivos.');
    }

    private function problem(string $detail): ApiProblem
    {
        return new ApiProblem(422, $detail, 'invalid_file');
    }
}
