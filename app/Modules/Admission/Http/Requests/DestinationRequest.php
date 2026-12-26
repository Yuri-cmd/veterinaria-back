<?php

namespace App\Modules\Admission\Http\Requests;

use App\Modules\Admission\Domain\Destination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DestinationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['destination' => ['required', Rule::enum(Destination::class)], 'note' => ['nullable', 'string', 'max:300']];
    }
}
