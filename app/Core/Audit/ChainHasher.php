<?php

namespace App\Core\Audit;

/**
 * Cadena de hash de la bitácora (R6, C17): hash = sha256(prev_hash . '|' . carga canónica).
 * Cambiar, quitar o reordenar cualquier fila rompe el hash de esa fila y de todas las siguientes.
 */
final class ChainHasher
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Campos que entran al hash, en este orden exacto. No reordenar ni quitar: invalidaría la bitácora existente. */
    public const FIELDS = [
        'chain', 'seq', 'organization_id', 'branch_id', 'user_id', 'action', 'auditable_type', 'auditable_id',
        'old_values', 'new_values', 'reason', 'ip', 'user_agent', 'request_id', 'occurred_at',
    ];

    /**
     * @param  array<string, mixed>  $row
     */
    public static function hash(string $previousHash, array $row): string
    {
        $payload = [];
        foreach (self::FIELDS as $field) {
            $value = $row[$field] ?? null;
            $payload[$field] = $value === null ? null : (string) $value;
        }

        return hash('sha256', $previousHash.'|'.json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /**
     * Verifica una cadena completa, en orden de `seq`.
     *
     * @param  iterable<array<string, mixed>>  $rows
     * @param  array{last_seq: int, last_hash: string}|null  $head  Cabeza registrada: detecta que se recortó el final.
     */
    public static function verify(iterable $rows, ?array $head = null): ChainVerification
    {
        $previousHash = self::GENESIS;
        $expectedSeq = 1;
        $checked = 0;

        foreach ($rows as $row) {
            $seq = (int) $row['seq'];

            if ($seq !== $expectedSeq) {
                return ChainVerification::broken($checked, $expectedSeq, "Falta el registro {$expectedSeq} (se encontró {$seq}).");
            }

            if (($row['prev_hash'] ?? null) !== $previousHash) {
                return ChainVerification::broken($checked, $seq, 'El enlace con el registro anterior no coincide.');
            }

            if (self::hash($previousHash, $row) !== ($row['hash'] ?? null)) {
                return ChainVerification::broken($checked, $seq, 'El contenido del registro fue alterado.');
            }

            $previousHash = (string) $row['hash'];
            $expectedSeq++;
            $checked++;
        }

        if ($head !== null && ((int) $head['last_seq'] !== $checked || ($checked > 0 && $head['last_hash'] !== $previousHash))) {
            return ChainVerification::broken($checked, $checked + 1, 'La cadena es más corta que la cabeza registrada: faltan registros al final.');
        }

        return ChainVerification::valid($checked);
    }
}
