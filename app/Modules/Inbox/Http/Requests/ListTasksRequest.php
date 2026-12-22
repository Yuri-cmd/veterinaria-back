<?php

namespace App\Modules\Inbox\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ListTasksRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['status' => ['sometimes', 'string', 'in:pending,closed']];
    }
}
