<?php

namespace App\Modules\Clinical\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Clinical\Domain\DiagnosisType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Diagnóstico anotado en una consulta. Seleccionarlo nunca genera una receta ni una orden.
 *
 * @property string $id
 * @property string $encounter_id
 * @property string $diagnosis_id
 * @property DiagnosisType $type
 * @property bool $is_primary
 * @property string|null $note
 * @property string|null $created_by
 */
#[Fillable(['encounter_id', 'diagnosis_id', 'type', 'is_primary', 'note', 'created_by'])]
class EncounterDiagnosis extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['note'];

    protected function casts(): array
    {
        return ['type' => DiagnosisType::class, 'is_primary' => 'boolean'];
    }

    /**
     * @return BelongsTo<Diagnosis, $this>
     */
    public function diagnosis(): BelongsTo
    {
        return $this->belongsTo(Diagnosis::class);
    }
}
