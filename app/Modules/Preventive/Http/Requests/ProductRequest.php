<?php

namespace App\Modules\Preventive\Http\Requests;

use App\Modules\Preventive\Domain\PreventiveKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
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
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'min:2', 'max:120'],
            'kind' => [$required, Rule::in(array_keys(PreventiveKind::LABELS))],
            'species' => ['present_if:kind,vaccine', 'array'],
            'species.*' => ['string', 'max:20'],
            'manufacturer' => ['nullable', 'string', 'max:120'],
            'route' => ['nullable', 'string', 'max:40'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.required' => 'Escribe el nombre del producto.', 'kind.required' => 'Elige el tipo.'];
    }
}
