<?php

namespace App\Modules\Clients\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Dirección de un cliente, con ubigeo INEI cuando se conoce.
 *
 * @property string $id
 * @property string $client_id
 * @property string|null $label
 * @property string $line
 * @property string|null $ubigeo_code
 * @property string|null $reference
 * @property bool $is_primary
 */
#[Fillable(['client_id', 'label', 'line', 'ubigeo_code', 'reference', 'is_primary'])]
class ClientAddress extends Model
{
    use BelongsToOrganization, HasUlids;

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }
}
