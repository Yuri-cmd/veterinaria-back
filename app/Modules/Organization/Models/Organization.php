<?php

namespace App\Modules\Organization\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Clínica o grupo veterinario (el tenant). Es la raíz del aislamiento, por eso no usa BelongsToOrganization.
 */
#[Fillable(['legal_name', 'trade_name', 'ruc', 'timezone', 'currency', 'locale', 'status'])]
class Organization extends Model
{
    use HasUlids;

    public const STATUS_ACTIVE = 'active';

    /**
     * @return HasMany<Branch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }
}
