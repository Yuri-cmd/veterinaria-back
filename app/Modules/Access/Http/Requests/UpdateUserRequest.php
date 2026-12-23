<?php

namespace App\Modules\Access\Http\Requests;

use App\Core\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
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
        $organizationId = (string) app(TenantContext::class)->organizationId();

        return [
            'name' => ['sometimes', 'string', 'min:3', 'max:150'],
            'roles' => ['sometimes', 'array', 'min:1', 'max:5'],
            'roles.*' => ['string', Rule::exists('roles', 'name')->where('organization_id', $organizationId)],
            'branch_ids' => ['sometimes', 'array', 'max:50'],
            'branch_ids.*' => ['string', 'size:26', Rule::exists('branches', 'id')->where('organization_id', $organizationId)],
        ];
    }
}
