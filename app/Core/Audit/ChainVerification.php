<?php

namespace App\Core\Audit;

final readonly class ChainVerification
{
    private function __construct(
        public bool $ok,
        public int $checked,
        public ?int $brokenAtSeq,
        public ?string $reason,
    ) {}

    public static function valid(int $checked): self
    {
        return new self(true, $checked, null, null);
    }

    public static function broken(int $checked, int $atSeq, string $reason): self
    {
        return new self(false, $checked, $atSeq, $reason);
    }
}
