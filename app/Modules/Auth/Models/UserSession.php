<?php

namespace App\Modules\Auth\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Una sesión abierta de un usuario (índice de las sesiones de Redis). Se consulta siempre acotada a `user_id`.
 */
#[Fillable(['user_id', 'session_hash', 'session_token', 'ip_address', 'user_agent', 'created_at', 'last_seen_at'])]
class UserSession extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $table = 'user_sessions';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'session_token' => 'encrypted',
            'created_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function sessionId(): string
    {
        $value = $this->getAttribute('session_token');

        return is_string($value) ? $value : '';
    }

    public function startedAt(): CarbonInterface
    {
        $value = $this->getAttribute('created_at');

        return $value instanceof CarbonInterface ? $value : now();
    }

    public function lastSeenAt(): CarbonInterface
    {
        $value = $this->getAttribute('last_seen_at');

        return $value instanceof CarbonInterface ? $value : now();
    }
}
