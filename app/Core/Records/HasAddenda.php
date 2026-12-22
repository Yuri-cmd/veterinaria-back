<?php

namespace App\Core\Records;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Registro que admite adendas (consultas cerradas, informes firmados...).
 *
 * @mixin Model
 */
trait HasAddenda
{
    /** @return MorphMany<Addendum, $this> */
    public function addenda(): MorphMany
    {
        return $this->morphMany(Addendum::class, 'addendable')->orderBy('created_at')->orderBy('id');
    }
}
