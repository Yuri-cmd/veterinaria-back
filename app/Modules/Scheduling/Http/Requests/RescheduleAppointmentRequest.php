<?php

namespace App\Modules\Scheduling\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RescheduleAppointmentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'staff_id' => ['nullable', 'string', 'size:26'],
            'resource_id' => ['nullable', 'string', 'size:26'],
            'reason_code' => ['required', 'string', 'max:40'],
            'reason_note' => ['nullable', 'string', 'max:240'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ];
    }
}
