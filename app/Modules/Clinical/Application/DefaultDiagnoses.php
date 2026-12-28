<?php

namespace App\Modules\Clinical\Application;

use App\Modules\Clinical\Models\Diagnosis;

/** Diagnósticos frecuentes con los que arranca cada clínica; luego los ajusta (agrega, desactiva o sustituye). */
final class DefaultDiagnoses
{
    /**
     * Nombre, clasificación, especies (null = todas), zoonosis, riesgo y sinónimos.
     *
     * @var list<array{0: string, 1: string, 2: list<string>|null, 3: bool, 4: string, 5: list<string>}>
     */
    public const ITEMS = [
        ['Gastroenteritis', 'digestive', null, false, 'medium', ['Diarrea', 'Enteritis']],
        ['Vómito agudo', 'digestive', null, false, 'low', ['Emesis']],
        ['Gastritis', 'digestive', null, false, 'low', []],
        ['Pancreatitis', 'digestive', null, false, 'high', []],
        ['Cuerpo extraño gastrointestinal', 'digestive', null, false, 'high', ['Obstrucción intestinal']],
        ['Parvovirosis', 'infectious', ['dog'], false, 'high', ['Parvovirus']],
        ['Moquillo canino', 'infectious', ['dog'], false, 'high', ['Distemper']],
        ['Tos de las perreras', 'respiratory', ['dog'], false, 'medium', ['Traqueobronquitis infecciosa']],
        ['Rinotraqueítis felina', 'respiratory', ['cat'], false, 'medium', ['Herpesvirus felino']],
        ['Leucemia felina', 'infectious', ['cat'], false, 'high', ['FeLV']],
        ['Inmunodeficiencia felina', 'infectious', ['cat'], false, 'high', ['FIV']],
        ['Leptospirosis', 'infectious', null, true, 'high', []],
        ['Rabia', 'infectious', null, true, 'high', []],
        ['Dermatofitosis', 'skin', null, true, 'low', ['Tiña']],
        ['Sarna sarcóptica', 'skin', ['dog'], true, 'medium', ['Escabiosis']],
        ['Dermatitis alérgica por pulgas', 'skin', null, false, 'low', ['DAPP']],
        ['Dermatitis atópica', 'skin', null, false, 'low', []],
        ['Otitis externa', 'eye_ear', null, false, 'low', []],
        ['Conjuntivitis', 'eye_ear', null, false, 'low', []],
        ['Úlcera corneal', 'eye_ear', null, false, 'medium', []],
        ['Parasitosis intestinal', 'parasitic', null, true, 'low', ['Giardiasis', 'Ascaridiasis']],
        ['Infestación por pulgas', 'parasitic', null, false, 'low', []],
        ['Infestación por garrapatas', 'parasitic', null, false, 'medium', []],
        ['Erliquiosis', 'parasitic', ['dog'], false, 'high', ['Ehrlichiosis']],
        ['Enfermedad renal crónica', 'urinary', null, false, 'high', ['ERC', 'Insuficiencia renal crónica']],
        ['Infección del tracto urinario', 'urinary', null, false, 'medium', ['Cistitis']],
        ['Urolitiasis', 'urinary', null, false, 'high', ['Cálculos urinarios']],
        ['Enfermedad periodontal', 'dental', null, false, 'low', ['Sarro', 'Gingivitis']],
        ['Fractura', 'trauma', null, false, 'high', []],
        ['Herida por mordedura', 'trauma', null, false, 'medium', []],
        ['Atropello', 'trauma', null, false, 'high', ['Politraumatismo']],
        ['Displasia de cadera', 'musculoskeletal', ['dog'], false, 'medium', []],
        ['Artrosis', 'musculoskeletal', null, false, 'low', ['Osteoartritis']],
        ['Cardiopatía', 'cardiovascular', null, false, 'high', ['Insuficiencia cardiaca']],
        ['Diabetes mellitus', 'metabolic', null, false, 'high', []],
        ['Hipotiroidismo', 'metabolic', ['dog'], false, 'medium', []],
        ['Obesidad', 'metabolic', null, false, 'low', ['Sobrepeso']],
        ['Convulsiones', 'neurologic', null, false, 'high', ['Epilepsia']],
        ['Neoplasia', 'neoplastic', null, false, 'high', ['Tumor', 'Masa']],
        ['Piómetra', 'reproductive', null, false, 'high', []],
        ['Control sano', 'other', null, false, 'low', ['Chequeo preventivo']],
    ];

    /** Crea los que falten; no pisa los que la clínica ya ajustó. */
    public function seed(): void
    {
        foreach (self::ITEMS as [$name, $classification, $species, $zoonotic, $risk, $synonyms]) {
            if (! Diagnosis::query()->where('name', $name)->exists()) {
                (new Diagnosis([
                    'name' => $name, 'classification' => $classification, 'species' => $species, 'is_zoonotic' => $zoonotic,
                    'risk' => $risk, 'synonyms' => $synonyms === [] ? null : $synonyms, 'is_active' => true,
                ]))->save();
            }
        }
    }
}
