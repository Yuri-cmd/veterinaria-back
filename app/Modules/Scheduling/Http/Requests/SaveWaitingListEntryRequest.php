<?php

namespace App\Modules\Scheduling\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveWaitingListEntryRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'string', 'size:26'],
            'service_id' => ['required', 'string', 'size:26'],
            'staff_id' => ['nullable', 'string', 'size:26'],
            'preferred_from' => ['required', 'date_format:Y-m-d'],
            'preferred_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:preferred_from'],
            'time_of_day' => ['nullable', Rule::in(['any', 'morning', 'afternoon'])],
            'priority' => ['nullable', Rule::in(['normal', 'urgent'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['preferred_to.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.'];
    }
}
