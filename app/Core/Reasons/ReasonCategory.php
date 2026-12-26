<?php

namespace App\Core\Reasons;

/** Categorías de motivos. Cada flujo que exige un motivo usa la suya. */
final class ReasonCategory
{
    public const APPOINTMENT_CANCELLATION = 'appointment_cancellation';

    public const APPOINTMENT_NO_SHOW = 'appointment_no_show';

    public const DOCUMENT_ANNULMENT = 'document_annulment';

    public const CLINICAL_OVERRIDE = 'clinical_override';

    public const LATE_ENTRY = 'late_entry';

    public const ADDENDUM = 'addendum';

    public const ADMISSION_CANCELLATION = 'admission_cancellation';
}
