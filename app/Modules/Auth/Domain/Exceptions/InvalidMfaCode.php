<?php

namespace App\Modules\Auth\Domain\Exceptions;

use RuntimeException;

/** El código de verificación (o de recuperación) no es válido, venció o ya se usó. */
final class InvalidMfaCode extends RuntimeException {}
