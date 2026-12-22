<?php

namespace App\Modules\Organization\Http\Requests;

use App\Modules\Organization\Domain\ResourceType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveResourceRequest extends FormRequest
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
            'name' => [$required, 'string', 'min:2', 'max:100'],
            'code' => [$required, 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/'],
            'type' => [$required, Rule::enum(ResourceType::class)],
            'area_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'capacity' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'is_exclusive' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
