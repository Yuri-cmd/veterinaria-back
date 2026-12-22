<?php

namespace App\Modules\Organization\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SetBranchHoursRequest extends FormRequest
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
            'ranges' => ['present', 'array', 'max:42'],
            'ranges.*.weekday' => ['required', 'integer', 'between:1,7'],
            'ranges.*.opens_at' => ['required', 'date_format:H:i'],
            'ranges.*.closes_at' => ['required', 'date_format:H:i'],
        ];
    }
}
