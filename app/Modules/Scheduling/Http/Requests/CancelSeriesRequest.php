<?php

namespace App\Modules\Scheduling\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CancelSeriesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason_code' => ['required', 'string', 'max:40'],
            'reason_note' => ['nullable', 'string', 'max:240'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ];
    }
}
