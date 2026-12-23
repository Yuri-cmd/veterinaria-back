<?php

namespace App\Modules\Organization\Http\Requests;

use App\Modules\Organization\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveBranchRequest extends FormRequest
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
            'lock_version' => [$creating ? 'prohibited' : 'required', 'integer', 'min:0'],
            'name' => [$required, 'string', 'min:2', 'max:150'],
            'code' => [$required, 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', Rule::in([Branch::STATUS_ACTIVE, Branch::STATUS_INACTIVE])],
        ];
    }
}
