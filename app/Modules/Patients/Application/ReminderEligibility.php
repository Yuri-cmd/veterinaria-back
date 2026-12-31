<?php

namespace App\Modules\Patients\Application;

use App\Modules\Clients\Models\Client;
use App\Modules\Patients\Models\Patient;

/** A quién se le puede escribir un recordatorio. Vale igual para citas y para refuerzos (C09, C13). */
final class ReminderEligibility
{
    /** Motivo para no avisar, o null si se puede. */
    public static function refusal(?Patient $patient, ?Client $client, bool $hasEmail): ?string
    {
        return match (true) {
            $patient === null || $patient->isDeceased() => 'patient_deceased',
            $patient->status !== Patient::STATUS_ACTIVE => 'patient_inactive',
            $client === null || $client->status !== Client::STATUS_ACTIVE => 'client_inactive',
            ! $client->operational_opt_in => 'client_opt_out',
            ! $hasEmail => 'no_email',
            default => null,
        };
    }
}
