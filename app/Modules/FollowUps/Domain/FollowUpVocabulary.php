<?php

namespace App\Modules\FollowUps\Domain;

final class FollowUpVocabulary
{
    public const PRIORITIES = ['normal', 'high', 'urgent'];

    /** `message` no prueba que el control se hizo; `assessment` es la evaluación de un profesional. */
    public const EVENT_KINDS = ['contact', 'message', 'assessment', 'note'];

    public const CHANNELS = ['phone', 'whatsapp', 'email', 'in_person'];

    public const RESULTS = ['resolved' => 'Control completado', 'new_appointment' => 'Se agendó una nueva cita', 'needs_review' => 'Pasa a revisión médica', 'lost' => 'No se logró contactar', 'cancelled' => 'Ya no corresponde'];

    /** Resultados que dan el control por hecho: exigen haber hablado con alguien o una evaluación. */
    public const NEEDS_EVIDENCE = ['resolved', 'new_appointment', 'needs_review'];

    public const ASSIGNEES = ['me', 'veterinarian', 'receptionist'];
}
