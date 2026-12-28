<?php

namespace App\Modules\Patients\Application;

use App\Core\Tenancy\TenantContext;
use App\Modules\Patients\Domain\GuardianScope;
use App\Modules\Patients\Models\PatientOwner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Regla única de «¿esta persona puede…?» para un paciente (C08). El vínculo tiene que existir, estar vigente ese día y tener
 * el alcance pedido: el titular principal puede todo; un responsable alterno solo lo que se le concedió.
 */
final class GuardianAccess
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function allows(string $patientId, string $clientId, GuardianScope $scope, ?CarbonImmutable $on = null): bool
    {
        $link = PatientOwner::query()->where('patient_id', $patientId)->where('client_id', $clientId)->first();

        return $link !== null && $link->isActiveOn($this->day($on)) && ($link->is_primary || (bool) $link->getAttribute($scope->column()));
    }

    /**
     * @return list<string> Los alcances que esa persona tiene hoy sobre el paciente.
     */
    public function scopesOf(string $patientId, string $clientId, ?CarbonImmutable $on = null): array
    {
        $link = PatientOwner::query()->where('patient_id', $patientId)->where('client_id', $clientId)->first();
        if ($link === null || ! $link->isActiveOn($this->day($on))) {
            return [];
        }

        return array_values(array_map(
            fn (GuardianScope $scope): string => $scope->value,
            array_filter(GuardianScope::cases(), fn (GuardianScope $scope): bool => $link->is_primary || (bool) $link->getAttribute($scope->column())),
        ));
    }

    /** «Hoy» según la zona horaria de la clínica (los vínculos se guardan por día, no por hora). */
    public function today(): CarbonImmutable
    {
        $timezone = DB::table('organizations')->where('id', $this->tenant->organizationId())->value('timezone');

        return CarbonImmutable::now(is_string($timezone) ? $timezone : 'UTC')->startOfDay();
    }

    private function day(?CarbonImmutable $on): CarbonImmutable
    {
        return ($on ?? $this->today())->startOfDay();
    }
}
