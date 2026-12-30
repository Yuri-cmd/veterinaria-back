<?php

namespace App\Modules\Clinical\Http\Requests;

use App\Core\Catalogs\InCatalog;
use App\Modules\Clinical\Domain\EncounterKind;
use App\Modules\Clinical\Domain\FormField;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ClinicalFormRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:3', 'max:80'],
            'species' => ['present', 'array', 'max:20'],
            'species.*' => ['string', 'distinct', new InCatalog('species')],
            'kinds' => ['present', 'array'],
            'kinds.*' => ['string', 'distinct', Rule::enum(EncounterKind::class)],
            'specialty_code' => ['nullable', 'string', new InCatalog('specialty')],
            'is_active' => ['sometimes', 'boolean'],
            'fields' => ['required', 'array', 'min:1', 'max:20'],
            'fields.*.key' => ['nullable', 'string', 'alpha_num', 'max:40', 'distinct'],
            'fields.*.label' => ['required', 'string', 'min:2', 'max:80'],
            'fields.*.type' => ['required', Rule::in(FormField::TYPES)],
            'fields.*.unit' => ['nullable', 'string', 'max:20'],
            'fields.*.options' => ['nullable', 'array', 'max:20'],
            'fields.*.options.*' => ['string', 'distinct', 'max:80'],
            'fields.*.required' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['fields.required' => 'Agrega al menos un campo.', 'fields.*.label.required' => 'Ponle nombre a cada campo.'];
    }
}
