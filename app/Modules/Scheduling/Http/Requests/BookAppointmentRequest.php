<?php

namespace App\Modules\Scheduling\Http\Requests;

use App\Modules\Scheduling\Application\Actions\BookAppointmentSeries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BookAppointmentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'string', 'size:26'],
            'client_id' => ['nullable', 'string', 'size:26'],
            'service_id' => ['required', 'string', 'size:26'],
            'staff_id' => ['nullable', 'string', 'size:26'],
            'resource_id' => ['nullable', 'string', 'size:26'],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'visit_reason' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'priority' => ['nullable', Rule::in(['normal', 'urgent'])],
            'channel' => ['nullable', Rule::in(['phone', 'walk_in', 'whatsapp', 'web', 'other'])],
            'confirm' => ['nullable', 'boolean'],
            'recurrence' => ['nullable', 'array'],
            'recurrence.frequency' => ['required_with:recurrence', Rule::in(array_keys(BookAppointmentSeries::FREQUENCIES))],
            'recurrence.count' => ['required_with:recurrence', 'integer', 'min:2', 'max:'.BookAppointmentSeries::MAX_COUNT],
        ];
    }
}
