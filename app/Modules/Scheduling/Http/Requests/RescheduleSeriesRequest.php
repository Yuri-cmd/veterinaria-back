<?php

namespace App\Modules\Scheduling\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RescheduleSeriesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'reason_code' => ['required', 'string', 'max:40'],
            'reason_note' => ['nullable', 'string', 'max:240'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ];
    }
}
