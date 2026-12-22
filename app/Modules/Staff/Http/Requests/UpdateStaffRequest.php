<?php

namespace App\Modules\Staff\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:0'],
            'full_name' => ['sometimes', 'string', 'min:3', 'max:150'],
            'document_type' => ['sometimes', 'string', 'max:60'],
            'document_number' => ['sometimes', 'string', 'max:20'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:100'],
            'hired_at' => ['sometimes', 'nullable', 'date'],
            'user_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'specialties' => ['sometimes', 'array', 'max:10'],
            'specialties.*' => ['string', 'max:60'],
        ];
    }
}
