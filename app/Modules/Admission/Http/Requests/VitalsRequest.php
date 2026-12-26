<?php

namespace App\Modules\Admission\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VitalsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::vitalRules('');
    }

    /**
     * Rangos que descartan errores de digitación (un 380 en temperatura), no diagnósticos.
     *
     * @return array<string, mixed>
     */
    public static function vitalRules(string $prefix): array
    {
        return [
            $prefix.'weight_kg' => ['nullable', 'numeric', 'min:0.01', 'max:500'],
            $prefix.'temperature_c' => ['nullable', 'numeric', 'min:25', 'max:45'],
            $prefix.'heart_rate' => ['nullable', 'integer', 'min:10', 'max:400'],
            $prefix.'respiratory_rate' => ['nullable', 'integer', 'min:1', 'max:200'],
            $prefix.'bp_systolic' => ['nullable', 'integer', 'min:30', 'max:300'],
            $prefix.'bp_diastolic' => ['nullable', 'integer', 'min:10', 'max:250', 'lt:'.$prefix.'bp_systolic'],
            $prefix.'spo2' => ['nullable', 'integer', 'min:30', 'max:100'],
            $prefix.'note' => ['nullable', 'string', 'max:300'],
        ];
    }
}
