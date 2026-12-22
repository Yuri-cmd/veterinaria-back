<?php

namespace App\Core\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Permiso temporal de soporte. No pertenece a una clínica por el scope normal: lo crea y consulta el personal de la
 * plataforma, y la clínica solo ve y revoca los suyos (siempre filtrando por `organization_id`).
 *
 * @property string $id
 * @property string $user_id
 * @property string $organization_id
 * @property string $reason
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $revoked_by
 */
#[Fillable(['user_id', 'organization_id', 'reason', 'expires_at'])]
class SupportAccessGrant extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
