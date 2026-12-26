<?php

namespace App\Modules\Merging\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MergeRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'source_id' => ['required', 'string', 'size:26'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'source_id.required' => 'Elige el registro que se fusiona.',
            'reason.required' => 'Cuéntanos por qué se fusionan.',
            'reason.min' => 'Escribe al menos 5 letras en el motivo.',
        ];
    }
}
