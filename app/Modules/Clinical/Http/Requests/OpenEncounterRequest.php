<?php

namespace App\Modules\Clinical\Http\Requests;

use App\Modules\Clinical\Domain\EncounterKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OpenEncounterRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'admission_id' => ['nullable', 'string', 'required_without:patient_id'],
            'patient_id' => ['nullable', 'string', 'required_without:admission_id'],
            'kind' => ['nullable', Rule::enum(EncounterKind::class)],
            'reason' => ['nullable', 'string', 'max:500'],
            'occurred_at' => ['nullable', 'date'],
            'late_reason' => ['nullable', 'string', 'max:300'],
        ];
    }
}
