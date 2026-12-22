<?php

namespace App\Modules\Organization\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateOrganizationSecurityRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'idle_lock_minutes' => ['required', 'integer', 'min:0', 'max:480'],
        ];
    }
}
