<?php

namespace App\Modules\Clinical\Http\Requests;

use App\Modules\Admission\Http\Requests\VitalsRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/** Signos vitales tomados durante la consulta: mismos rangos que en el triaje. */
class EncounterVitalsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return VitalsRequest::vitalRules('');
    }

    protected function passedValidation(): void
    {
        $measured = array_filter($this->validated(), fn (mixed $value, string $key): bool => $key !== 'note' && $value !== null && $value !== '', ARRAY_FILTER_USE_BOTH);
        if ($measured === []) {
            throw ValidationException::withMessages(['weight_kg' => ['Anota al menos un signo vital.']]);
        }
    }
}
