<?php

namespace App\Modules\Access\Http\Requests;

use App\Modules\Auth\Domain\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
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
            'permissions' => ['present', 'array', 'max:300'],
            'permissions.*' => ['string', Rule::in(PermissionCatalog::permissions())],
        ];
    }
}
