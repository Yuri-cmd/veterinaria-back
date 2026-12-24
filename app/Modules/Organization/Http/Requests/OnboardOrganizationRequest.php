<?php

namespace App\Modules\Organization\Http\Requests;

use App\Core\Features\FeatureCatalog;
use App\Core\Rules\ValidRuc;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OnboardOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('admin_email'))) {
            $this->merge(['admin_email' => mb_strtolower(trim($this->input('admin_email')))]);
        }
        if (is_string($this->input('ruc'))) {
            $this->merge(['ruc' => preg_replace('/\s+/', '', $this->input('ruc'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'legal_name' => ['required', 'string', 'min:3', 'max:200'],
            'trade_name' => ['nullable', 'string', 'max:200'],
            'ruc' => ['required', new ValidRuc, 'unique:organizations,ruc'],
            'branch_name' => ['required', 'string', 'min:2', 'max:150'],
            'admin_name' => ['required', 'string', 'min:3', 'max:150'],
            'admin_email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'plan' => ['required', 'string', Rule::in(array_keys(FeatureCatalog::PLANS))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ruc.unique' => 'Ya hay una clínica registrada con ese RUC.',
            'admin_email.unique' => 'Ese correo ya tiene una cuenta. Usa otro para el administrador.',
        ];
    }
}
