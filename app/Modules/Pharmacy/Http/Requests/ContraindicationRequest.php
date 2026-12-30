<?php

namespace App\Modules\Pharmacy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ContraindicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'active_ingredient' => ['required', 'string', 'min:3', 'max:120'],
            'condition' => ['required', 'string', 'min:3', 'max:120'],
            'aliases' => ['nullable', 'array', 'max:10'],
            'aliases.*' => ['string', 'min:3', 'max:120'],
            'note' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['aliases.*.min' => 'Cada nombre alternativo necesita al menos 3 letras.'];
    }
}
