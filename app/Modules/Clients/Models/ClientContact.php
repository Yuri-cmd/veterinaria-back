<?php

namespace App\Modules\Clients\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Teléfono, WhatsApp o correo de un cliente. `normalized_value` es el E.164 (+51987654321) o el correo en minúsculas.
 *
 * @property string $id
 * @property string $client_id
 * @property string $type
 * @property string $value
 * @property string $normalized_value
 * @property string|null $label
 * @property bool $is_primary
 */
#[Fillable(['client_id', 'type', 'value', 'normalized_value', 'label', 'is_primary'])]
class ClientContact extends Model
{
    use BelongsToOrganization, HasUlids;

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }
}
