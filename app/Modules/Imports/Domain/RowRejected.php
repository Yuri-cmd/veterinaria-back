<?php

namespace App\Modules\Imports\Domain;

use RuntimeException;

/** La fila tiene un dato que no se puede usar; el mensaje dice cuál para que se corrija en el archivo. */
final class RowRejected extends RuntimeException {}
