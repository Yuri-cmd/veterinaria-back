<?php

namespace App\Modules\Preventive\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $branch_id
 * @property string $patient_id
 * @property string $product_id
 * @property string|null $protocol_id
 * @property string $product_name
 * @property string $kind
 * @property CarbonImmutable $applied_on
 * @property int $dose_number
 * @property string|null $dose
 * @property string|null $route
 * @property string|null $site
 * @property string|null $lot
 * @property CarbonImmutable|null $expires_on
 * @property string|null $weight_kg
 * @property bool $is_external
 * @property string|null $applied_by
 * @property string|null $notes
 * @property CarbonImmutable|null $voided_at
 * @property string|null $void_reason
 */
#[Fillable(['branch_id', 'patient_id', 'product_id', 'protocol_id', 'product_name', 'kind', 'applied_on', 'dose_number', 'dose', 'route', 'site', 'lot', 'expires_on', 'weight_kg', 'is_external', 'applied_by', 'notes', 'voided_at', 'voided_by', 'void_reason'])]
class PreventiveApplication extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['notes', 'void_reason'];

    protected function casts(): array
    {
        return ['applied_on' => 'immutable_date', 'expires_on' => 'immutable_date', 'is_external' => 'boolean', 'voided_at' => 'immutable_datetime', 'weight_kg' => 'decimal:3'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }
}
