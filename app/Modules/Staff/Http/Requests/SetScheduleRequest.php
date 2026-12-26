<?php

namespace App\Modules\Staff\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SetScheduleRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ranges' => ['present', 'array', 'max:42'],
            'ranges.*.weekday' => ['required', 'integer', 'between:1,7'],
            'ranges.*.opens_at' => ['required', 'date_format:H:i'],
            'ranges.*.closes_at' => ['required', 'date_format:H:i'],
        ];
    }
}
