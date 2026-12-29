<?php

namespace App\Modules\Pharmacy\Http\Requests;

use App\Core\Catalogs\InCatalog;
use App\Modules\Pharmacy\Domain\AdministrationStatus;
use App\Modules\Pharmacy\Domain\Dosage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Una toma: administrada (con dosis y vía), omitida o rechazada (con motivo). */
class AdministerRequest extends FormRequest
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
            'prescription_item_id' => ['required', 'string'],
            'status' => ['required', 'string', Rule::in(array_column(AdministrationStatus::cases(), 'value'))],
            'administered_at' => ['nullable', 'date'],
            'dose_amount' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'dose_unit' => ['nullable', 'string', Rule::in(Dosage::ABSOLUTE)],
            'route' => ['nullable', 'string', new InCatalog('administration_route')],
            'reason' => ['nullable', 'string', 'max:300'],
            'note' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('status') === AdministrationStatus::Given->value) {
                foreach (['dose_amount' => 'Indica la dosis que se dio.', 'dose_unit' => 'Indica la unidad de la dosis.'] as $field => $message) {
                    if ($this->input($field) === null || $this->input($field) === '') {
                        $validator->errors()->add($field, $message);
                    }
                }
            } elseif (mb_strlen(trim((string) $this->input('reason'))) < 5) {
                $validator->errors()->add('reason', 'Explica por qué no se administró (mínimo 5 caracteres).');
            }
        });
    }
}
