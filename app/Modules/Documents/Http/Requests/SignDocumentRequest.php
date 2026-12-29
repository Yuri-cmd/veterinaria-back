<?php

namespace App\Modules\Documents\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SignDocumentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['required', 'string', 'max:26'],
            'image' => ['required', 'string', 'max:300000', 'regex:/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['image.required' => 'Falta la firma.', 'image.regex' => 'La firma no tiene un formato válido.'];
    }
}
