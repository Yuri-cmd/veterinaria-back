<?php

namespace App\Modules\Scheduling\Application\Events;

/** Se bloqueó un recurso: se revisa si tenía citas en ese tramo para que alguien las reubique. */
final readonly class ResourceBlocked
{
    public function __construct(
        public string $organizationId,
        public string $blockId,
        public string $resourceId,
        public string $startsAt,
        public string $endsAt,
        public string $startsOn,
        public string $endsOn,
    ) {}
}
