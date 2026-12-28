<?php

namespace App\Modules\Privacy\Http\Requests;

use App\Modules\Privacy\Domain\PrivacyRequestType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePrivacyRequestRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['required', 'string', 'size:26'],
            'type' => ['required', Rule::enum(PrivacyRequestType::class)],
            'channel' => ['required', Rule::in(['in_person', 'email', 'letter', 'web', 'other'])],
            'received_on' => ['required', 'date_format:Y-m-d'],
            'requester_name' => ['nullable', 'string', 'max:200'],
            'detail' => ['required', 'string', 'min:10', 'max:2000'],
            'identity_check' => ['required', Rule::in(['document_seen', 'callback', 'other'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'detail.min' => 'Cuenta con un poco más de detalle qué pide la persona (al menos 10 letras).',
            'detail.required' => 'Cuenta qué pide la persona.',
        ];
    }
}
