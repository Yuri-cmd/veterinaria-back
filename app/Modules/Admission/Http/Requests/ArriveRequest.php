<?php

namespace App\Modules\Admission\Http\Requests;

use App\Modules\Admission\Domain\AdmissionPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ArriveRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'appointment_id' => ['nullable', 'string', 'size:26'],
            'patient_id' => ['required_without:appointment_id', 'nullable', 'string', 'size:26'],
            'client_id' => ['nullable', 'string', 'size:26'],
            'priority' => ['nullable', Rule::enum(AdmissionPriority::class)],
            'visit_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
