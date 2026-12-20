<?php

namespace App\Core\Audit\Models;

use App\Core\Audit\ReadOnlyRecord;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class AccessLog extends Model
{
    use BelongsToOrganization, ReadOnlyRecord;

    public $timestamps = false;

    protected $table = 'access_logs';

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
        ];
    }
}
