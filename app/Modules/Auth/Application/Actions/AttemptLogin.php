<?php

namespace App\Modules\Auth\Application\Actions;

use App\Core\Audit\SecurityEventLogger;
use App\Models\User;
use App\Modules\Auth\Domain\Exceptions\AccountLocked;
use App\Modules\Auth\Domain\Exceptions\InvalidCredentials;
use App\Modules\Auth\Infrastructure\Throttling\LoginThrottle;
use Illuminate\Support\Facades\Hash;

/**
 * Verifica las credenciales aplicando bloqueo progresivo y sin revelar si la cuenta existe.
 */
final class AttemptLogin
{
    private static ?string $dummyHash = null;

    public function __construct(
        private readonly LoginThrottle $throttle,
        private readonly SecurityEventLogger $security,
    ) {}

    /**
     * @throws AccountLocked
     * @throws InvalidCredentials
     */
    public function handle(string $email, string $password, string $ip): User
    {
        $email = mb_strtolower(trim($email));

        $locked = $this->throttle->secondsLocked($email, $ip);
        if ($locked > 0) {
            $this->security->record('login_locked', SecurityEventLogger::WARNING, metadata: ['email_hash' => self::emailHash($email), 'seconds_remaining' => $locked]);

            throw new AccountLocked($locked);
        }

        $user = User::query()->where('email', $email)->first();

        // Se compara siempre contra un hash (el real o uno de relleno) para que el tiempo
        // de respuesta no delate si el correo existe.
        $passwordMatches = Hash::check($password, $user->password ?? self::dummyHash());

        if ($user === null || ! $passwordMatches || ! $user->isActive()) {
            $this->throttle->hit($email, $ip);
            // El correo no se guarda en claro: solo su huella, para poder agrupar intentos sin exponer datos.
            $this->security->record('login_failed', SecurityEventLogger::WARNING, $user?->id, $user?->organization_id, ['email_hash' => self::emailHash($email)]);

            throw new InvalidCredentials;
        }

        $this->throttle->clear($email, $ip);

        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $password])->save();
        }

        return $user;
    }

    private static function emailHash(string $email): string
    {
        return substr(hash('sha256', $email), 0, 16);
    }

    private static function dummyHash(): string
    {
        return self::$dummyHash ??= Hash::make('relleno-sin-uso');
    }
}
