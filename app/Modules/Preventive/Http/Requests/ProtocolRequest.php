<?php

namespace App\Modules\Preventive\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProtocolRequest extends FormRequest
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
            'product_id' => [$this->isMethod('post') ? 'required' : 'prohibited', 'string'],
            'name' => [$required, 'string', 'min:2', 'max:120'],
            'species' => [$required, 'string', 'max:20'],
            'min_age_weeks' => ['nullable', 'integer', 'between:0,1000'],
            'series_doses' => [$required, 'integer', 'between:1,10'],
            'dose_interval_days' => ['nullable', 'integer', 'between:1,3650', 'required_if:series_doses,2,3,4,5,6,7,8,9,10'],
            'booster_interval_days' => ['nullable', 'integer', 'between:1,3650'],
            'condition_note' => ['nullable', 'string', 'max:200'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.required' => 'Ponle un nombre al protocolo.', 'dose_interval_days.required_if' => 'Indica cada cuántos días van las dosis de la serie.'];
    }
}
