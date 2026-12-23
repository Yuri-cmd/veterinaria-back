<?php

namespace App\Modules\Staff\Application\Actions;

use App\Core\Catalogs\Catalogs;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Staff\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Alta y edición de la ficha de personal, con sus especialidades. */
final class SaveStaff
{
    public function __construct(private readonly Catalogs $catalogs) {}

    /**
     * @param  array{full_name: string, document_type: string, document_number: string, job_title?: string|null, hired_at?: string|null, user_id?: string|null, specialties?: list<string>}  $data
     */
    public function create(array $data): Staff
    {
        $this->assertDocument($data['document_type'], $data['document_number']);
        $this->assertUser($data['user_id'] ?? null, null);

        return DB::transaction(function () use ($data): Staff {
            $staff = Staff::query()->create($data);
            $this->syncSpecialties($staff, $data['specialties'] ?? []);

            return $staff;
        });
    }

    /**
     * @param  array{full_name?: string, document_type?: string, document_number?: string, job_title?: string|null, hired_at?: string|null, user_id?: string|null, specialties?: list<string>}  $data
     */
    public function update(Staff $staff, array $data, int $expectedVersion): Staff
    {
        $this->assertDocument($data['document_type'] ?? $staff->document_type, $data['document_number'] ?? $staff->document_number);
        if (array_key_exists('user_id', $data) && $data['user_id'] !== $staff->user_id) {
            if (! $staff->isActive()) {
                throw ValidationException::withMessages(['user_id' => ['Una persona dada de baja no puede cambiar su acceso.']]);
            }
            $this->assertUser($data['user_id'], $staff->id);
        }

        return DB::transaction(function () use ($staff, $data, $expectedVersion): Staff {
            $fields = array_diff_key($data, ['specialties' => true]);
            $staff->fill($fields);
            $staff->saveWithVersion($expectedVersion, $fields);
            if (array_key_exists('specialties', $data)) {
                $this->syncSpecialties($staff, $data['specialties']);
            }

            return $staff->refresh();
        });
    }

    /**
     * @param  list<string>  $codes
     */
    private function syncSpecialties(Staff $staff, array $codes): void
    {
        $codes = array_values(array_unique($codes));
        foreach ($codes as $code) {
            if (! $this->catalogs->isValid('specialty', $code)) {
                throw ValidationException::withMessages(['specialties' => ["La especialidad {$code} no existe."]]);
            }
        }

        DB::table('staff_specialties')->where('staff_id', $staff->id)->delete();
        DB::table('staff_specialties')->insert(array_map(
            fn (string $code): array => ['staff_id' => $staff->id, 'organization_id' => $staff->organization_id, 'specialty_code' => $code],
            $codes,
        ));
    }

    private function assertDocument(string $type, string $number): void
    {
        $item = $this->catalogs->find('document_type', $type);
        if ($item === null || ! $item->is_active) {
            throw ValidationException::withMessages(['document_type' => ['Elige un tipo de documento de la lista.']]);
        }
        $pattern = $item->attributes_json['pattern'] ?? null;
        if (is_string($pattern) && preg_match('/'.$pattern.'/', $number) !== 1) {
            throw ValidationException::withMessages(['document_number' => ["El número no tiene el formato de {$item->name}."]]);
        }
    }

    /** El usuario de acceso debe ser de la misma clínica y no estar ya vinculado a otra ficha. */
    private function assertUser(?string $userId, ?string $staffId): void
    {
        if ($userId === null) {
            return;
        }
        $user = User::query()->whereKey($userId)->first();
        $organizationId = app(TenantContext::class)->organizationId();
        if ($user === null || $user->organization_id !== $organizationId) {
            throw ValidationException::withMessages(['user_id' => ['El usuario no existe en esta clínica.']]);
        }
        if (! $user->isActive()) {
            throw ValidationException::withMessages(['user_id' => ['Ese usuario está suspendido. Reactívalo antes de vincularlo.']]);
        }
        $taken = Staff::query()->where('user_id', $userId)->when($staffId !== null, fn ($query) => $query->whereKeyNot($staffId))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['user_id' => ['Ese usuario ya está vinculado a otra ficha.']]);
        }
    }
}
