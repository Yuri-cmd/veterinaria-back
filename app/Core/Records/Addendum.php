<?php

namespace App\Core\Records;

use App\Core\Reasons\ReasonCode;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Adenda: corrección o complemento de un registro ya cerrado. Nunca se edita ni se borra (la base de datos
 * también lo impide): una adenda equivocada se corrige con otra adenda.
 *
 * @property string $id
 * @property string $addendable_type
 * @property string $addendable_id
 * @property string $reason_code_id
 * @property string $body
 * @property string $author_id
 */
#[Fillable(['addendable_type', 'addendable_id', 'reason_code_id', 'body', 'author_id', 'created_at'])]
class Addendum extends Model
{
    use BelongsToOrganization, HasUlids;

    protected $table = 'addenda';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        $deny = static function (): never {
            throw new LogicException('Una adenda no se modifica ni se borra: agrega otra adenda.');
        };
        static::updating($deny);
        static::deleting($deny);
    }

    /** @return MorphTo<Model, $this> */
    public function addendable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<ReasonCode, $this> */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(ReasonCode::class, 'reason_code_id');
    }
}
