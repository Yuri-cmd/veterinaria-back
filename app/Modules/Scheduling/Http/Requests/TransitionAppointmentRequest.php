<?php

namespace App\Modules\Scheduling\Http\Requests;

use App\Modules\Scheduling\Domain\AppointmentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionAppointmentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'to' => ['required', Rule::enum(AppointmentStatus::class)],
            'reason_code' => ['nullable', 'string', 'max:40'],
            'reason_note' => ['nullable', 'string', 'max:240'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ];
    }
}
