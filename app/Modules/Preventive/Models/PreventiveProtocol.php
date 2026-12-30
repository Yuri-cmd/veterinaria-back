<?php

namespace App\Modules\Preventive\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $product_id
 * @property string $name
 * @property string $species
 * @property int|null $min_age_weeks
 * @property int $series_doses
 * @property int|null $dose_interval_days
 * @property int|null $booster_interval_days
 * @property string|null $condition_note
 * @property bool $is_active
 */
#[Fillable(['product_id', 'name', 'species', 'min_age_weeks', 'series_doses', 'dose_interval_days', 'booster_interval_days', 'condition_note', 'is_active'])]
class PreventiveProtocol extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<PreventiveProduct, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(PreventiveProduct::class, 'product_id');
    }
}
