<?php

namespace App\Modules\Admission\Http\Requests;

use App\Core\Catalogs\InCatalog;
use App\Modules\Admission\Domain\AdmissionPriority;
use App\Modules\Admission\Domain\TriageScales;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TriageRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'pain' => ['nullable', 'integer', 'min:0', 'max:10'],
            'flags' => ['nullable', 'array', 'max:10'],
            'flags.*' => ['string', new InCatalog(TriageScales::FLAG_CATALOG)],
            'observation' => ['nullable', 'string', 'max:1000'],
            'priority' => ['nullable', Rule::enum(AdmissionPriority::class)],
            'priority_note' => ['nullable', 'string', 'max:300'],
            'vitals' => ['nullable', 'array'],
        ];
        foreach (array_keys(TriageScales::SCALES) as $scale) {
            $rules[$scale] = ['nullable', 'string', new InCatalog(TriageScales::catalogOf($scale))];
        }

        return $rules + VitalsRequest::vitalRules('vitals.');
    }
}
