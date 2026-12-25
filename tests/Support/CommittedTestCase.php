<?php

namespace Tests\Support;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\TestCase;

/**
 * Base de las pruebas que necesitan datos confirmados (FULLTEXT de InnoDB, concurrencia): vacía las tablas antes y
 * después de cada prueba, salvo las que las migraciones siembran con datos del sistema.
 */
abstract class CommittedTestCase extends TestCase
{
    use DatabaseTruncation;

    /** @var list<string> */
    protected array $exceptTables = ['migrations', 'catalog_items', 'ubigeos', 'reason_codes'];

    public function truncateAfterTest(): void
    {
        $this->truncateTablesForAllConnections();
    }
}
