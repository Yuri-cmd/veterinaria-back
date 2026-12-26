<?php

namespace App\Modules\Merging\Application;

use Illuminate\Support\Facades\DB;

/**
 * Mueve filas de una tabla a otro dueño y lo anota para poder revertirlo. Las filas que chocarían con una restricción
 * única se quitan (guardando su contenido) y los cambios de banderas se anotan con su valor anterior.
 */
final class MergeRecorder
{
    /** @var list<array{table: string, column: string, ids: list<string>}> */
    private array $moved = [];

    /** @var list<array{table: string, id: string, before: array<string, mixed>}> */
    private array $adjusted = [];

    /** @var list<array{table: string, rows: list<array<string, mixed>>}> */
    private array $removed = [];

    public function __construct(private readonly string $organizationId) {}

    /** Todas las filas de `$table` cuyo `$column` es `$from` pasan a `$to`. */
    public function move(string $table, string $column, string $from, string $to): int
    {
        $ids = DB::table($table)->where('organization_id', $this->organizationId)->where($column, $from)->pluck('id')->map(fn ($id): string => (string) $id)->all();
        if ($ids === []) {
            return 0;
        }
        DB::table($table)->whereIn('id', $ids)->update([$column => $to]);
        $this->moved[] = ['table' => $table, 'column' => $column, 'ids' => $ids];

        return count($ids);
    }

    /**
     * Mueve solo las filas indicadas.
     *
     * @param  list<string>  $ids
     */
    public function moveRows(string $table, string $column, array $ids, string $to): void
    {
        if ($ids === []) {
            return;
        }
        DB::table($table)->whereIn('id', $ids)->update([$column => $to]);
        $this->moved[] = ['table' => $table, 'column' => $column, 'ids' => $ids];
    }

    /**
     * Cambia valores de una fila anotando los anteriores.
     *
     * @param  array<string, mixed>  $values
     */
    public function adjust(string $table, string $id, array $values): void
    {
        $before = (array) DB::table($table)->where('id', $id)->first(array_keys($values));
        DB::table($table)->where('id', $id)->update($values);
        $this->adjusted[] = ['table' => $table, 'id' => $id, 'before' => $before];
    }

    /**
     * Quita filas (por chocar con otra igual) guardando su contenido completo.
     *
     * @param  list<string>  $ids
     */
    public function remove(string $table, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $rows = DB::table($table)->whereIn('id', $ids)->get()->map(fn (object $row): array => (array) $row)->all();
        DB::table($table)->whereIn('id', $ids)->delete();
        $this->removed[] = ['table' => $table, 'rows' => $rows];
    }

    /**
     * @return array{moved: list<array{table: string, column: string, ids: list<string>}>, adjusted: list<array{table: string, id: string, before: array<string, mixed>}>}
     */
    public function changes(): array
    {
        return ['moved' => $this->moved, 'adjusted' => $this->adjusted];
    }

    /**
     * @return list<array{table: string, rows: list<array<string, mixed>>}>
     */
    public function removedRows(): array
    {
        return $this->removed;
    }
}
