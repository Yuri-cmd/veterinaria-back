<?php

namespace App\Modules\Clinical\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Para acciones que solo necesitan la versión que la persona tenía a la vista. */
class LockedRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['lock_version' => ['required', 'integer', 'min:0']];
    }
}
