<?php

namespace App\Modules\Patients\Http\Requests;

use App\Core\Catalogs\InCatalog;
use Illuminate\Foundation\Http\FormRequest;

class StoreProvisionalPatientRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'species' => ['required', 'string', 'max:60', new InCatalog('species')],
            'sex' => ['nullable', 'string', 'max:30', new InCatalog('sex')],
            'color' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['species.required' => 'Elige la especie.'];
    }
}
