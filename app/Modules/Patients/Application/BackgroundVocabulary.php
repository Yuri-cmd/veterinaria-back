<?php

namespace App\Modules\Patients\Application;

/** Valores permitidos de los antecedentes y las alergias del paciente. Los nombres en español viven en el frontend. */
final class BackgroundVocabulary
{
    /** Tipo de antecedente. */
    public const KINDS = ['medical', 'surgical', 'chronic', 'behavior', 'nutrition', 'other'];

    /** De dónde viene el dato: quien lo dijo o dónde se vio. */
    public const SOURCES = ['owner', 'previous_vet', 'document', 'own_clinic'];

    /** Estado: lo registrado por error no se borra, se marca. */
    public const STATUSES = ['active', 'resolved', 'entered_in_error'];

    /** Categoría de alergia: solo `drug` (principio activo) alimentará el bloqueo de recetas de R4. */
    public const ALLERGY_CATEGORIES = ['drug', 'food', 'environmental', 'other'];

    public const SEVERITIES = ['mild', 'moderate', 'severe', 'life_threatening'];

    /** Alertas manuales: riesgo al manejar al animal o restricción de lo que se le puede hacer o entregar. */
    public const ALERT_KINDS = ['handling_risk', 'restriction'];

    /** Importancia de una alerta; las críticas se muestran primero y más destacadas. */
    public const ALERT_SEVERITIES = ['info', 'warning', 'critical'];
}
