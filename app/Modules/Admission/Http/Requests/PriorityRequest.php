<?php

namespace App\Modules\Admission\Http\Requests;

use App\Modules\Admission\Domain\AdmissionPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PriorityRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['priority' => ['required', Rule::enum(AdmissionPriority::class)], 'note' => ['nullable', 'string', 'max:300']];
    }
}
