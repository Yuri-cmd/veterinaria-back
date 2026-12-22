<?php

namespace App\Modules\Auth\Http\Resources;

use App\Modules\Auth\Application\Sessions\DeviceLabel;
use App\Modules\Auth\Models\UserSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UserSession
 */
final class UserSessionResource extends JsonResource
{
    public function __construct(UserSession $resource, private readonly bool $current)
    {
        parent::__construct($resource);
    }

    /**
     * @return array{id: string, current: bool, device: string, ip: string|null, started_at: string, last_seen_at: string}
     */
    public function toArray(Request $request): array
    {
        /** @var UserSession $session */
        $session = $this->resource;

        return [
            'id' => (string) $session->getKey(),
            'current' => $this->current,
            'device' => DeviceLabel::from($session->getAttribute('user_agent') === null ? null : (string) $session->getAttribute('user_agent')),
            'ip' => $session->getAttribute('ip_address') === null ? null : (string) $session->getAttribute('ip_address'),
            'started_at' => $session->startedAt()->toIso8601String(),
            'last_seen_at' => $session->lastSeenAt()->toIso8601String(),
        ];
    }
}
