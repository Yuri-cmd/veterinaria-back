<?php

namespace App\Modules\Documents\Http\Requests;

use App\Core\Tenancy\TenantContext;
use App\Modules\Documents\Domain\TemplateCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TemplateRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:160', Rule::unique('document_templates', 'name')->where('organization_id', app(TenantContext::class)->organizationId())->ignore($this->route('template'))],
            'category' => [$required, Rule::enum(TemplateCategory::class)],
            'body' => [$required, 'string', 'max:10000'],
            'requires_signature' => ['sometimes', 'boolean'],
            'requires_credential' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.unique' => 'Ya existe una plantilla con ese nombre.'];
    }
}
