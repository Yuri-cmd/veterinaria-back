<?php

namespace App\Core\Audit\Models;

use App\Core\Audit\ReadOnlyRecord;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use BelongsToOrganization, ReadOnlyRecord;

    public $timestamps = false;

    protected $table = 'audit_logs';

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }
}
