<?php

namespace App\Modules\Staff\Http\Requests;

use App\Modules\Staff\Models\StaffAbsence;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAbsenceRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(StaffAbsence::KINDS))],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'starts_time' => ['nullable', 'date_format:H:i', 'required_with:ends_time'],
            'ends_time' => ['nullable', 'date_format:H:i', 'required_with:starts_time', 'after:starts_time'],
            'note' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->filled('starts_time') && $this->input('starts_on') !== $this->input('ends_on')) {
                $validator->errors()->add('ends_on', 'Un permiso por horas es de un solo día.');
            }
            if ($this->filled('starts_on') && $this->filled('ends_on') && strtotime((string) $this->input('ends_on')) - strtotime((string) $this->input('starts_on')) > 366 * 86400) {
                $validator->errors()->add('ends_on', 'La ausencia no puede pasar de un año.');
            }
        }];
    }
}
