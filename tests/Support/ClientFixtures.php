<?php

use App\Models\User;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use Spatie\Permission\PermissionRegistrar;

/**
 * Clínica con su administrador y una recepcionista.
 *
 * @return array<string, mixed>
 */
function clinicaDeClientes(string $ruc = '20123456786', string $prefijo = 'alfa'): array
{
    $clinica = app(OnboardOrganization::class)->handle([
        'legal_name' => "Clínica {$prefijo} S.A.C.", 'ruc' => $ruc,
        'branch_name' => 'Sede principal', 'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador', 'admin_email' => "admin@{$prefijo}.test", 'admin_password' => 'secreto-123',
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($clinica['organization']->id);
    $persona = function (string $email, string $rol) use ($clinica): User {
        $user = User::query()->create([
            'name' => ucfirst($rol), 'email' => $email, 'password' => 'secreto-123',
            'status' => User::STATUS_ACTIVE, 'organization_id' => $clinica['organization']->id,
        ]);
        $user->assignRole($rol);

        return $user;
    };

    return [...$clinica, 'recepcion' => $persona("recepcion@{$prefijo}.test", 'receptionist'), 'tecnico' => $persona("lab@{$prefijo}.test", 'imaging_technician')];
}

/**
 * @param  array<string, mixed>  $override
 * @return array<string, mixed>
 */
function clienteValido(array $override = []): array
{
    return [
        'kind' => 'person', 'full_name' => 'José Pérez Quispe', 'document_type' => 'dni', 'document_number' => '45678912',
        'contacts' => [
            ['type' => 'phone', 'value' => '987 654 321'],
            ['type' => 'email', 'value' => 'Jose.Perez@Correo.test'],
        ],
        'addresses' => [['line' => 'Av. Larco 123, Miraflores', 'ubigeo_code' => '150101']],
        ...$override,
    ];
}
