<?php

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Application\RoleNames;
use App\Modules\Auth\Domain\PermissionCatalog;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => RoleNames::normalize($this->input('name'))]);
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->has('name') && ! $this->has('permissions')) {
                $validator->errors()->add('permissions', 'Indica el nombre o los permisos que quieres cambiar.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.regex' => 'Usa solo letras, números, espacios y guiones.'];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Cambiar solo el nombre (perfil personalizado) o solo los permisos, o ambos; algo hay que cambiar.
            'name' => ['sometimes', 'string', 'min:3', 'max:60', 'regex:'.RoleNames::PATTERN],
            'permissions' => ['sometimes', 'present', 'array', 'max:300'],
            'permissions.*' => ['string', Rule::in(PermissionCatalog::permissions())],
        ];
    }
}
