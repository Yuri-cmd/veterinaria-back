<?php

namespace App\Modules\Audit\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ListAuditRequest extends FormRequest
{
    /**
     * La autorización la resuelve el permiso `can:audit.log.view` de la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['sometimes', 'string', 'size:26'],
            'action' => ['sometimes', 'string', 'max:100'],
            'type' => ['sometimes', 'string', 'max:100'],
            'auditable_type' => ['sometimes', 'string', 'max:150'],
            'auditable_id' => ['sometimes', 'string', 'max:64'],
            'severity' => ['sometimes', 'string', 'in:info,warning,critical'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
