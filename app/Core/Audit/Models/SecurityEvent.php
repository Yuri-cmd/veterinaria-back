<?php

namespace App\Core\Audit\Models;

use App\Core\Audit\ReadOnlyRecord;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class SecurityEvent extends Model
{
    use BelongsToOrganization, ReadOnlyRecord;

    public $timestamps = false;

    protected $table = 'security_events';

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'metadata' => 'array',
        ];
    }
}
