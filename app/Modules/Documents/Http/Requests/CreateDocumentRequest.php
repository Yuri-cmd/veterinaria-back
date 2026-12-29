<?php

namespace App\Modules\Documents\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateDocumentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'template_id' => ['required', 'string', 'max:26'],
            'patient_id' => ['required', 'string', 'max:26'],
            'detail' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
