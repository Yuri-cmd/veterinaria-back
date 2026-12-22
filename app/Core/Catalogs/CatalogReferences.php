<?php

namespace App\Core\Catalogs;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dónde se usa cada catálogo. Cada módulo registra sus columnas al arrancar (p. ej. `patients.species_code`) y así
 * ningún elemento en uso puede eliminarse (§29). Si la tabla tiene `organization_id`, solo cuentan los registros de
 * la organización dueña del elemento.
 */
final class CatalogReferences
{
    /** @var array<string, list<array{table: string, column: string}>> */
    private array $references = [];

    public function register(string $catalog, string $table, string $column): void
    {
        $this->references[$catalog][] = ['table' => $table, 'column' => $column];
    }

    /**
     * @return list<array{table: string, column: string}>
     */
    public function for(string $catalog): array
    {
        return $this->references[$catalog] ?? [];
    }

    public function isInUse(string $catalog, string $code, string $organizationId): bool
    {
        foreach ($this->for($catalog) as $reference) {
            $query = DB::table($reference['table'])->where($reference['column'], $code);
            if (Schema::hasColumn($reference['table'], 'organization_id')) {
                $query->where('organization_id', $organizationId);
            }
            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }
}
