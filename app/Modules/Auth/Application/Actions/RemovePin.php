<?php

namespace App\Modules\Auth\Application\Actions;

use App\Core\Audit\SecurityEventLogger;
use App\Models\User;
use App\Modules\Auth\Application\Pin\PinThrottle;

final class RemovePin
{
    public function __construct(
        private readonly PinThrottle $throttle,
        private readonly SecurityEventLogger $security,
    ) {}

    public function handle(User $user): void
    {
        $user->forceFill(['pin_hash' => null, 'pin_set_at' => null])->save();
        $this->throttle->clear($user->id);

        $this->security->record('pin_removed', SecurityEventLogger::WARNING, $user->id, $user->organization_id);
    }
}
