<?php

namespace App\Core\Sequences;

/**
 * Número correlativo emitido. `year` es 0 cuando la serie no se reinicia cada año.
 */
final readonly class SequenceNumber
{
    public function __construct(
        public string $type,
        public int $year,
        public int $value,
    ) {}

    /** Código legible: "RX-2026-000123", o "APT-000123" si la serie no es anual. */
    public function formatted(?string $prefix = null, int $digits = 6): string
    {
        $number = str_pad((string) $this->value, $digits, '0', STR_PAD_LEFT);
        $prefix ??= $this->type;

        return $this->year === 0 ? "{$prefix}-{$number}" : "{$prefix}-{$this->year}-{$number}";
    }
}
