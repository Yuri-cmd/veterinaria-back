<?php

namespace App\Modules\Staff\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreStaffRequest extends FormRequest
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
            'full_name' => ['required', 'string', 'min:3', 'max:150'],
            'document_type' => ['required', 'string', 'max:60'],
            'document_number' => ['required', 'string', 'max:20'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:100'],
            'hired_at' => ['sometimes', 'nullable', 'date'],
            'user_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'specialties' => ['sometimes', 'array', 'max:10'],
            'specialties.*' => ['string', 'max:60'],
        ];
    }
}
