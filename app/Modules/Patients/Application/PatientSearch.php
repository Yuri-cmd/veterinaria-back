<?php

namespace App\Modules\Patients\Application;

use App\Modules\Clients\Models\Client;
use App\Modules\Patients\Models\Patient;
use Illuminate\Database\Eloquent\Builder;

/**
 * Búsqueda de pacientes: cada palabra debe aparecer en el nombre, el código, el microchip o el nombre/documento/contacto
 * de alguno de sus titulares. Las columnas de texto son insensibles a tildes y mayúsculas.
 */
final class PatientSearch
{
    /**
     * @return Builder<Patient>
     */
    public function query(string $text, string $status): Builder
    {
        $query = Patient::query()->with('owners.client')->orderBy('name')->orderBy('id');
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        foreach (preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
            if (mb_strlen($token) < 2) {
                continue;
            }
            $like = '%'.addcslashes($token, '%_\\').'%';
            $query->where(function (Builder $inner) use ($like): void {
                $inner->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('microchip', 'like', $like)
                    ->orWhereHas('owners', fn (Builder $owners) => $owners->whereIn(
                        'client_id',
                        Client::query()->where('search_text', 'like', $like)->select('id'),
                    ));
            });
        }

        return $query;
    }
}
