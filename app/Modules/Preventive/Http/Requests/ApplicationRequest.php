<?php

namespace App\Modules\Preventive\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ApplicationRequest extends FormRequest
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
        $today = now('America/Lima')->toDateString();

        return [
            'patient_id' => ['required', 'string'],
            'product_id' => ['required', 'string'],
            'protocol_id' => ['nullable', 'string'],
            'applied_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'dose_number' => ['nullable', 'integer', 'between:1,50'],
            'dose' => ['nullable', 'string', 'max:40'],
            'route' => ['nullable', 'string', 'max:40'],
            'site' => ['nullable', 'string', 'max:80'],
            'lot' => ['nullable', 'string', 'max:60'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
            'weight_kg' => ['nullable', 'numeric', 'between:0.001,2000'],
            'is_external' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
            'next_due_on' => ['nullable', 'date_format:Y-m-d', 'after:applied_on'],
            'acknowledge_reaction' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required' => 'Elige el producto.',
            'applied_on.before_or_equal' => 'La fecha de aplicación no puede ser futura.',
            'next_due_on.after' => 'El próximo refuerzo debe ser posterior a la aplicación.',
        ];
    }
}
