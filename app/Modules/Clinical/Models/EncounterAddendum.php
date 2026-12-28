<?php

namespace App\Modules\Clinical\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Corrección o ampliación de una consulta cerrada. No se edita ni se borra.
 *
 * @property string $id
 * @property string $encounter_id
 * @property string $reason
 * @property string $body
 * @property string|null $created_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['encounter_id', 'reason', 'body', 'created_by'])]
class EncounterAddendum extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    protected $table = 'encounter_addenda';

    /** @var list<string> */
    protected array $auditExclude = ['body'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
