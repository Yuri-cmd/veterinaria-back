<?php

namespace App\Modules\Staff\Application\Events;

/** Se registró una ausencia: la agenda revisa si hay citas de esa persona en ese período para que alguien las reasigne. */
final readonly class StaffAbsenceRegistered
{
    public function __construct(
        public string $organizationId,
        public string $staffId,
        public string $absenceId,
        public string $startsOn,
        public string $endsOn,
        public ?string $startsTime,
        public ?string $endsTime,
    ) {}
}
