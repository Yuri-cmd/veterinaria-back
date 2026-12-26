<?php

namespace App\Modules\Clients\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cliente (§4): persona natural o jurídica responsable de uno o más pacientes. El documento se guarda normalizado y es
 * único por clínica. `search_text` y `name_key` son derivados para la búsqueda y la detección de duplicados (R9).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $kind
 * @property string $full_name
 * @property string|null $trade_name
 * @property string $document_type
 * @property string $document_number
 * @property string $name_key
 * @property string $search_text
 * @property string $status
 * @property string|null $preferred_channel
 * @property string|null $preferred_schedule
 * @property bool $operational_opt_in
 * @property bool $marketing_opt_in
 * @property CarbonImmutable|null $marketing_opt_in_at
 * @property int $lock_version
 */
#[Fillable([
    'kind', 'full_name', 'trade_name', 'document_type', 'document_number', 'name_key', 'search_text', 'status',
    'preferred_channel', 'preferred_schedule', 'operational_opt_in', 'marketing_opt_in', 'marketing_opt_in_at',
])]
class Client extends Model
{
    use Auditable, BelongsToOrganization, HasLockVersion, HasUlids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    /** Fusionado con otro registro (R9): se conserva, pero ya no se usa. */
    public const STATUS_MERGED = 'merged';

    public const KIND_PERSON = 'person';

    public const KIND_COMPANY = 'company';

    /**
     * Derivados de otros campos: no aportan nada en la bitácora.
     *
     * @var list<string>
     */
    protected array $auditExclude = ['search_text', 'name_key'];

    protected function casts(): array
    {
        return [
            'operational_opt_in' => 'boolean',
            'marketing_opt_in' => 'boolean',
            'marketing_opt_in_at' => 'immutable_datetime',
            'lock_version' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<ClientContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class)->orderByDesc('is_primary')->orderBy('created_at');
    }

    /**
     * @return HasMany<ClientAddress, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(ClientAddress::class)->orderByDesc('is_primary')->orderBy('created_at');
    }
}
