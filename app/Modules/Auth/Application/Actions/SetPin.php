<?php

namespace App\Modules\Auth\Application\Actions;

use App\Core\Audit\SecurityEventLogger;
use App\Models\User;
use App\Modules\Auth\Application\Pin\PinThrottle;
use Illuminate\Support\Facades\Hash;

/**
 * Define o cambia el PIN del usuario. Se guarda solo su hash; el PIN nunca llega a la bitácora.
 */
final class SetPin
{
    public function __construct(
        private readonly PinThrottle $throttle,
        private readonly SecurityEventLogger $security,
    ) {}

    public function handle(User $user, string $pin): void
    {
        $changed = $user->hasPin();

        $user->forceFill(['pin_hash' => Hash::make($pin), 'pin_set_at' => now()])->save();
        $this->throttle->clear($user->id);

        $this->security->record($changed ? 'pin_changed' : 'pin_set', userId: $user->id, organizationId: $user->organization_id);
    }
}
