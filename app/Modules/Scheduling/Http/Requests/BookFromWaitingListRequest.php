<?php

namespace App\Modules\Scheduling\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BookFromWaitingListRequest extends FormRequest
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
            'confirm' => ['nullable', 'boolean'],
            'freed_from' => ['nullable', 'string', 'size:26'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ];
    }
}
