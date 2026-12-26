<?php

namespace App\Modules\Admission\Http\Requests;

use App\Modules\Admission\Domain\AdmissionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionAdmissionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'to' => ['required', Rule::enum(AdmissionStatus::class)],
            'reason_code' => ['nullable', 'string', 'max:40'],
            'reason_note' => ['nullable', 'string', 'max:240'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ];
    }
}
