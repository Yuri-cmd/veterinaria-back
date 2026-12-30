<?php

namespace App\Modules\Clinical\Application;

use App\Modules\Clinical\Domain\FormField;
use App\Modules\Clinical\Models\ClinicalForm;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\EncounterFormValue;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Qué campos adicionales lleva una consulta y lo que se respondió en ellos. */
final class EncounterForms
{
    private const MAX_TEXT = 2000;

    /**
     * Borrador: los formularios que aplican hoy, con sus respuestas. Cerrada: solo lo que se respondió, tal como estaba.
     *
     * @return list<array{id: string, name: string, fields: list<array<string, mixed>>}>
     */
    public function sheet(Encounter $encounter): array
    {
        $values = $this->valuesOf($encounter);
        $sheet = [];
        if (! $encounter->isClosed()) {
            foreach ($this->applicable($encounter) as $form) {
                $fields = [];
                foreach ($form->fields as $field) {
                    $key = $form->id.'.'.$field['key'];
                    $fields[] = $field + ['value' => $values->get($key)?->value];
                    $values->forget($key);
                }
                $sheet[$form->id] = ['id' => $form->id, 'name' => $form->name, 'fields' => $fields];
            }
        }
        // Lo respondido en un campo que ya no está en el formulario no desaparece.
        foreach ($values as $value) {
            $sheet[$value->form_id] ??= ['id' => $value->form_id, 'name' => $value->form_name, 'fields' => []];
            $sheet[$value->form_id]['fields'][] = [
                'key' => $value->field_key, 'label' => $value->label, 'type' => $value->type, 'unit' => $value->unit,
                'options' => [], 'required' => false, 'value' => $value->value,
            ];
        }

        return array_values($sheet);
    }

    /**
     * @param  array<string, mixed>  $answers  por «formulario.campo»; vacío borra la respuesta
     */
    public function save(Encounter $encounter, array $answers): void
    {
        if ($answers === []) {
            return;
        }
        $forms = $this->applicable($encounter)->keyBy('id');
        $values = $this->valuesOf($encounter);
        foreach ($answers as $key => $answer) {
            $text = trim((string) $answer);
            $current = $values->get((string) $key);
            if ($text === '') {
                $current?->delete();

                continue;
            }
            [$formId, $fieldKey] = array_pad(explode('.', (string) $key, 2), 2, '');
            $form = $forms->get($formId);
            $field = $form === null ? null : collect($form->fields)->firstWhere('key', $fieldKey);
            if ($form === null || $field === null) {
                throw ValidationException::withMessages(['fields' => ['Ese campo ya no forma parte de la consulta. Recarga la página.']]);
            }
            $value = FormField::normalize($field['type'], $text, $field['options']);
            if ($value === null || mb_strlen($value) > self::MAX_TEXT) {
                throw ValidationException::withMessages(['fields' => ["Revisa el valor de «{$field['label']}»."]]);
            }
            $row = $current ?? new EncounterFormValue(['encounter_id' => $encounter->id, 'form_id' => $form->id, 'field_key' => $fieldKey]);
            $row->fill(['form_name' => $form->name, 'label' => $field['label'], 'type' => $field['type'], 'unit' => $field['unit'], 'value' => $value])->save();
        }
    }

    /**
     * @return list<string> Lo obligatorio que falta para cerrar.
     */
    public function missing(Encounter $encounter): array
    {
        $values = $this->valuesOf($encounter);
        $missing = [];
        foreach ($this->applicable($encounter) as $form) {
            foreach ($form->fields as $field) {
                if ($field['required'] && ! $values->has($form->id.'.'.$field['key'])) {
                    $missing[] = "Completa «{$field['label']}» en «{$form->name}».";
                }
            }
        }

        return $missing;
    }

    /**
     * @return Collection<int, ClinicalForm>
     */
    private function applicable(Encounter $encounter): Collection
    {
        $species = $encounter->patient?->species;
        $specialties = $encounter->staff?->specialtyCodes() ?? [];

        return ClinicalForm::query()->where('is_active', true)->orderBy('name')->get()->toBase()
            ->filter(fn (ClinicalForm $form): bool => ($form->species === null || in_array($species, $form->species, true))
                && ($form->kinds === null || in_array($encounter->kind->value, $form->kinds, true))
                && ($form->specialty_code === null || in_array($form->specialty_code, $specialties, true)))
            ->values();
    }

    /**
     * @return Collection<string, EncounterFormValue>
     */
    private function valuesOf(Encounter $encounter): Collection
    {
        return EncounterFormValue::query()->where('encounter_id', $encounter->id)->orderBy('created_at')->orderBy('id')->get()->toBase()
            ->keyBy(fn (EncounterFormValue $value): string => $value->form_id.'.'.$value->field_key);
    }
}
