<?php

namespace App\Modules\Pharmacy\Domain;

/** Si lo anotado del paciente (ya normalizado) menciona la condición de una regla, como palabras completas. */
final class ConditionMatch
{
    public static function mentions(string $patientText, string $term): bool
    {
        if ($term === '') {
            return false;
        }

        return preg_match('/(?<![a-z0-9])'.preg_quote($term, '/').'(?![a-z0-9])/', $patientText) === 1;
    }
}
