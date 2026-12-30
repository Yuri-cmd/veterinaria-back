<?php

namespace App\Modules\Imports\Http\Requests;

use App\Modules\Imports\Domain\ImportType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImportFileRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(ImportType::class)],
            'file' => ['required', 'file', 'max:1024', 'extensions:csv,txt'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Elige el archivo.',
            'file.max' => 'El archivo pesa más de 1 MB.',
            'file.extensions' => 'El archivo debe ser CSV. En Excel usa «Guardar como» → «CSV UTF-8».',
        ];
    }
}
