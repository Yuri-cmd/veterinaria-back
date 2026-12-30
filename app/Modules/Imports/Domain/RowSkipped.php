<?php

namespace App\Modules\Imports\Domain;

use RuntimeException;

/** La fila no se importa porque el dato ya está en el sistema. No es un error del archivo. */
final class RowSkipped extends RuntimeException {}
