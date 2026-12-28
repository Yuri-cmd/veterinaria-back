<?php

namespace App\Modules\Pharmacy\Http\Requests;

use App\Core\Catalogs\InCatalog;
use App\Modules\Pharmacy\Domain\Dosage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Alta y edición del borrador de una receta: la posología va estructurada, con unidades y vías del catálogo. */
class PrescriptionRequest extends FormRequest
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
        $creating = $this->isMethod('POST');

        return [
            'patient_id' => [$creating ? 'required' : 'prohibited', 'string'],
            'encounter_id' => [$creating ? 'nullable' : 'prohibited', 'string'],
            'lock_version' => [$creating ? 'prohibited' : 'required', 'integer', 'min:0'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'items' => [$creating ? 'required' : 'sometimes', 'array', 'min:1', 'max:15'],
            'items.*.medication_id' => ['required', 'string'],
            'items.*.dose_amount' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'items.*.dose_unit' => ['required', 'string', Rule::in(Dosage::units())],
            'items.*.route' => ['required', 'string', new InCatalog('administration_route')],
            'items.*.frequency_hours' => ['nullable', 'integer', 'min:1', 'max:168'],
            'items.*.duration_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'items.*.quantity' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'items.*.quantity_unit' => ['nullable', 'string', new InCatalog('unit')],
            'items.*.instructions' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Agrega al menos un medicamento.',
            'items.min' => 'Agrega al menos un medicamento.',
            'items.*.dose_amount.gt' => 'La dosis debe ser mayor que cero.',
            'items.*.dose_unit.in' => 'Elige una unidad de dosis de la lista.',
        ];
    }
}
