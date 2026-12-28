<?php

namespace App\Modules\Pharmacy\Application;

use App\Modules\Patients\Application\Actions\SavePatientBackground;
use App\Modules\Pharmacy\Models\Medication;

/** Medicamentos frecuentes con los que arranca cada clínica; luego los ajusta (agrega o desactiva). */
final class DefaultMedications
{
    /**
     * Nombre, principio activo, forma, concentración y si es controlado.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string|null, 4: bool}>
     */
    public const ITEMS = [
        ['Amoxicilina', 'Amoxicilina', 'tablet', '250 mg', false],
        ['Amoxicilina con ácido clavulánico', 'Amoxicilina', 'tablet', '500 mg', false],
        ['Cefalexina', 'Cefalexina', 'capsule', '500 mg', false],
        ['Enrofloxacina', 'Enrofloxacina', 'tablet', '50 mg', false],
        ['Doxiciclina', 'Doxiciclina', 'tablet', '100 mg', false],
        ['Metronidazol', 'Metronidazol', 'tablet', '250 mg', false],
        ['Clindamicina', 'Clindamicina', 'capsule', '150 mg', false],
        ['Penicilina G benzatínica', 'Penicilina', 'injectable', '1 200 000 UI', false],
        ['Meloxicam', 'Meloxicam', 'oral_suspension', '1,5 mg/ml', false],
        ['Carprofeno', 'Carprofeno', 'tablet', '75 mg', false],
        ['Prednisolona', 'Prednisolona', 'tablet', '5 mg', false],
        ['Dexametasona', 'Dexametasona', 'injectable', '4 mg/ml', false],
        ['Maropitant', 'Maropitant', 'injectable', '10 mg/ml', false],
        ['Ondansetrón', 'Ondansetrón', 'injectable', '2 mg/ml', false],
        ['Omeprazol', 'Omeprazol', 'capsule', '20 mg', false],
        ['Furosemida', 'Furosemida', 'tablet', '40 mg', false],
        ['Ivermectina', 'Ivermectina', 'injectable', '1 %', false],
        ['Praziquantel con pirantel', 'Praziquantel', 'tablet', '50 mg', false],
        ['Fenbendazol', 'Fenbendazol', 'oral_suspension', '10 %', false],
        ['Fipronil', 'Fipronil', 'topical', '10 %', false],
        ['Tramadol', 'Tramadol', 'tablet', '50 mg', true],
        ['Ketamina', 'Ketamina', 'injectable', '10 %', true],
        ['Diazepam', 'Diazepam', 'injectable', '5 mg/ml', true],
        ['Fenobarbital', 'Fenobarbital', 'tablet', '100 mg', true],
        ['Gotas oftálmicas de cloranfenicol', 'Cloranfenicol', 'ophthalmic', '0,5 %', false],
    ];

    /** Crea los que falten; no pisa los que la clínica ya ajustó. */
    public function seed(): void
    {
        foreach (self::ITEMS as [$name, $ingredient, $form, $concentration, $controlled]) {
            if (! Medication::query()->where('name', $name)->where('form', $form)->exists()) {
                (new Medication([
                    'name' => $name, 'active_ingredient' => $ingredient, 'active_ingredient_key' => SavePatientBackground::substanceKey($ingredient),
                    'form' => $form, 'concentration' => $concentration, 'is_controlled' => $controlled, 'is_active' => true,
                ]))->save();
            }
        }
    }
}
