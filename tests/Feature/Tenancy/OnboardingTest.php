<?php

use App\Core\Rules\ValidRuc;
use App\Models\User;
use App\Modules\Organization\Models\Organization;

it('valida el dígito verificador del RUC', function (string $ruc, bool $valido): void {
    expect(ValidRuc::passes($ruc))->toBe($valido);
})->with([
    'persona jurídica válida' => ['20123456786', true],
    'otra válida' => ['20100070970', true],
    'dígito verificador errado' => ['20123456785', false],
    'prefijo inexistente' => ['30123456786', false],
    'muy corto' => ['2012345678', false],
    'con letras' => ['2012345678A', false],
]);

it('el comando crea organización, sede, administrador y roles', function (): void {
    putenv('VMS_TEST_PASSWORD=clave-de-prueba-123');

    $this->artisan('vms:onboard', [
        '--legal-name' => 'Veterinaria Norte S.A.C.',
        '--ruc' => '20123456786',
        '--branch-name' => 'Miraflores',
        '--branch-code' => 'MIRA',
        '--admin-name' => 'Ana Torres',
        '--admin-email' => 'Ana@Norte.test',
        '--password-env' => 'VMS_TEST_PASSWORD',
    ])->assertSuccessful();

    $admin = User::query()->where('email', 'ana@norte.test')->firstOrFail();

    expect(Organization::query()->count())->toBe(1)
        ->and($admin->organization_id)->not->toBeNull()
        ->and($admin->password)->not->toBe('clave-de-prueba-123');

    putenv('VMS_TEST_PASSWORD');
});

it('el comando rechaza un RUC inválido y un correo repetido sin crear nada', function (): void {
    putenv('VMS_TEST_PASSWORD=clave-de-prueba-123');
    User::factory()->create(['email' => 'ana@norte.test']);

    $this->artisan('vms:onboard', [
        '--legal-name' => 'Veterinaria Norte S.A.C.',
        '--ruc' => '20123456780',
        '--admin-name' => 'Ana',
        '--admin-email' => 'ana@norte.test',
        '--password-env' => 'VMS_TEST_PASSWORD',
    ])->assertFailed();

    expect(Organization::query()->count())->toBe(0);

    putenv('VMS_TEST_PASSWORD');
});
