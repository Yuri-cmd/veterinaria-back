<?php

namespace App\Modules\Pharmacy\Http\Requests;

use App\Core\Catalogs\InCatalog;
use Illuminate\Foundation\Http\FormRequest;

/** Entrega de un medicamento recetado: cuánto se entregó, en qué unidad. */
class DispenseRequest extends FormRequest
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
            'quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'quantity_unit' => ['required', 'string', new InCatalog('unit')],
            'note' => ['nullable', 'string', 'max:300'],
        ];
    }
}
