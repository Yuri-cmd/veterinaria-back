<?php

namespace App\Modules\Scheduling\Application\Actions;

use App\Core\Http\ApiProblem;
use App\Modules\Scheduling\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Recurrencia simple (controles periódicos): agenda la primera cita y las siguientes cada semana, cada 2 semanas o
 * cada mes. La primera debe poder agendarse, si no, no se crea nada. Una fecha posterior que no se pueda (feriado,
 * sede cerrada, el profesional ocupado) se salta y se informa, para que recepción la agende aparte con el tutor.
 */
final class BookAppointmentSeries
{
    public const MAX_COUNT = 12;

    /** @var array<string, string> */
    public const FREQUENCIES = ['weekly' => 'Cada semana', 'biweekly' => 'Cada 2 semanas', 'monthly' => 'Cada mes'];

    public function __construct(private readonly BookAppointment $book) {}

    /**
     * @param  array<string, mixed>  $data  Datos de la primera cita.
     * @param  array{frequency: string, count: int}  $recurrence
     * @return array{first: Appointment, created: int, requested: int, skipped: list<array{date: string, message: string}>}
     */
    public function create(array $data, array $recurrence): array
    {
        $count = max(2, min(self::MAX_COUNT, (int) $recurrence['count']));
        $seriesId = (string) Str::ulid();
        $first = CarbonImmutable::parse((string) $data['date']);

        return DB::transaction(function () use ($data, $recurrence, $count, $seriesId, $first): array {
            $created = [];
            $skipped = [];
            for ($i = 0; $i < $count; $i++) {
                $date = $this->occurrence($first, (string) $recurrence['frequency'], $i)->toDateString();
                $one = [...$data, 'date' => $date, 'series_id' => $seriesId, 'series_position' => $i + 1, 'series_total' => $count];
                if ($i === 0) {
                    $created[] = $this->book->create($one);

                    continue;
                }
                try {
                    // El sub-bloque de transacción de `create` se deshace solo si esta fecha falla.
                    $created[] = $this->book->create($one);
                } catch (ValidationException $error) {
                    $skipped[] = ['date' => $date, 'message' => (string) collect($error->errors())->flatten()->first()];
                } catch (ApiProblem $error) {
                    $skipped[] = ['date' => $date, 'message' => $error->getMessage()];
                }
            }

            return ['first' => $created[0], 'created' => count($created), 'requested' => $count, 'skipped' => $skipped];
        });
    }

    private function occurrence(CarbonImmutable $first, string $frequency, int $index): CarbonImmutable
    {
        return match ($frequency) {
            'weekly' => $first->addWeeks($index),
            'biweekly' => $first->addWeeks(2 * $index),
            // Cada mes, sin desbordar: el 31 de enero sigue con el 28 de febrero, no con marzo.
            default => $first->addMonthsNoOverflow($index),
        };
    }
}
