<?php

namespace App\Modules\Organization\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreHolidayRequest extends FormRequest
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
        $creating = $this->isMethod('post');
        $required = $creating ? 'required' : 'sometimes';

        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'branch_id' => ['nullable', 'string', 'size:26'],
        ];
    }
}
