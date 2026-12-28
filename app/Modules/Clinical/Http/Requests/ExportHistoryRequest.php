<?php

namespace App\Modules\Clinical\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Exportar la historia: exige un motivo, que queda en el registro de accesos. */
class ExportHistoryRequest extends FormRequest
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
        return [
            'reason' => ['required', 'string', 'min:5', 'max:300'],
            'encounter_ids' => ['nullable', 'array', 'max:100'],
            'encounter_ids.*' => ['string', 'max:26'],
        ];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Indica para qué se exporta la historia.', 'reason.min' => 'Explica el motivo con al menos 5 letras.'];
    }
}
