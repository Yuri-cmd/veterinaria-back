<?php

use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use App\Modules\Organization\Application\BranchCalendar;
use App\Modules\Organization\Domain\PeruHolidays;
use App\Modules\Organization\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Clínica con dos sedes y una recepcionista limitada a la principal. */
function clinicaConSedes(string $ruc = '20123456786', string $prefijo = 'alfa'): array
{
    $clinica = app(OnboardOrganization::class)->handle([
        'legal_name' => "Clínica {$prefijo} S.A.C.", 'ruc' => $ruc,
        'branch_name' => 'Sede principal', 'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador', 'admin_email' => "admin@{$prefijo}.test", 'admin_password' => 'secreto-123',
    ]);
    $organizationId = $clinica['organization']->id;
    app(PermissionRegistrar::class)->setPermissionsTeamId($organizationId);
    $norte = app(TenantContext::class)->runAs($organizationId, fn () => Branch::query()->create(['name' => 'Sede Norte', 'code' => 'NORTE', 'status' => 'active']));
    $vet = User::query()->create([
        'name' => 'Vet', 'email' => "vet@{$prefijo}.test", 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'organization_id' => $organizationId,
    ]);
    $vet->assignRole('veterinarian');
    DB::table('user_branch_scopes')->insert(['user_id' => $vet->id, 'organization_id' => $organizationId, 'branch_id' => $clinica['branch']->id]);

    return [...$clinica, 'norte' => $norte, 'vet' => $vet];
}

it('administración crea áreas y recursos de una sede y los lista con su nombre en español', function (): void {
    $clinica = clinicaConSedes();
    $sede = $clinica['branch']->id;
    $this->actingAs($clinica['admin']);

    $area = $this->postJson("/api/v1/branches/{$sede}/areas", ['name' => 'Cirugía', 'code' => 'CIR', 'kind' => 'surgery'])
        ->assertCreated()->assertJsonPath('data.kind_label', 'Cirugía')->json('data.id');
    $this->postJson("/api/v1/branches/{$sede}/resources", ['name' => 'Quirófano 1', 'code' => 'QX-1', 'type' => 'operating_room', 'area_id' => $area])
        ->assertCreated()->assertJsonPath('data.type_label', 'Quirófano')->assertJsonPath('data.is_exclusive', true);
    $this->postJson("/api/v1/branches/{$sede}/resources", ['name' => 'Consultorio 1', 'code' => 'C-1', 'type' => 'consulting_room'])->assertCreated();

    expect($this->getJson("/api/v1/branches/{$sede}/resources?type=operating_room")->json('data'))->toHaveCount(1);
    expect($this->getJson("/api/v1/branches/{$sede}/resources")->json('data'))->toHaveCount(2);
    $this->getJson('/api/v1/facility-types')->assertOk()->assertJsonFragment(['value' => 'kennel', 'label' => 'Canil']);
});

it('rechaza códigos repetidos, tipos desconocidos y áreas de otra sede', function (): void {
    $clinica = clinicaConSedes();
    $sede = $clinica['branch']->id;
    $this->actingAs($clinica['admin']);
    $areaNorte = $this->postJson("/api/v1/branches/{$clinica['norte']->id}/areas", ['name' => 'Consulta', 'code' => 'CON', 'kind' => 'consultation'])->json('data.id');

    $this->postJson("/api/v1/branches/{$sede}/areas", ['name' => 'Consulta', 'code' => 'CON', 'kind' => 'consultation'])->assertCreated();
    $this->postJson("/api/v1/branches/{$sede}/areas", ['name' => 'Otra', 'code' => 'CON', 'kind' => 'consultation'])
        ->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->postJson("/api/v1/branches/{$sede}/resources", ['name' => 'Nave', 'code' => 'X-1', 'type' => 'spaceship'])
        ->assertUnprocessable()->assertJsonValidationErrors('type');
    $this->postJson("/api/v1/branches/{$sede}/resources", ['name' => 'Cama', 'code' => 'B-1', 'type' => 'bed', 'area_id' => $areaNorte])
        ->assertUnprocessable()->assertJsonValidationErrors('area_id');
});

it('editar un recurso usa bloqueo optimista y desactivarlo lo saca de la lista', function (): void {
    $clinica = clinicaConSedes();
    $sede = $clinica['branch']->id;
    $this->actingAs($clinica['admin']);
    $id = $this->postJson("/api/v1/branches/{$sede}/resources", ['name' => 'Cama 1', 'code' => 'B-1', 'type' => 'bed'])->json('data.id');

    $this->putJson("/api/v1/resources/{$id}", ['is_active' => false, 'lock_version' => 0])->assertOk()->assertJsonPath('data.lock_version', 1);
    $this->putJson("/api/v1/resources/{$id}", ['name' => 'Cama A', 'lock_version' => 0])->assertStatus(409)->assertJsonPath('code', 'stale_record');

    expect($this->getJson("/api/v1/branches/{$sede}/resources")->json('data'))->toBeEmpty();
    expect($this->getJson("/api/v1/branches/{$sede}/resources?include_inactive=1")->json('data'))->toHaveCount(1);
});

it('una sede sin acceso o de otra clínica no existe para el usuario', function (): void {
    $alfa = clinicaConSedes();
    $beta = clinicaConSedes('20987654321', 'beta');
    app(PermissionRegistrar::class)->setPermissionsTeamId($alfa['organization']->id);
    $alfa['vet']->givePermissionTo('admin.branches.view');

    $this->actingAs($alfa['vet'])->getJson("/api/v1/branches/{$alfa['norte']->id}/hours")->assertNotFound();
    $this->getJson("/api/v1/branches/{$alfa['branch']->id}/hours")->assertOk();
    $this->getJson("/api/v1/branches/{$beta['branch']->id}/areas")->assertNotFound();
});

it('la veterinaria consulta pero no configura', function (): void {
    $clinica = clinicaConSedes();

    $this->actingAs($clinica['vet'])
        ->postJson("/api/v1/branches/{$clinica['branch']->id}/areas", ['name' => 'X', 'code' => 'X', 'kind' => 'other'])
        ->assertForbidden();
});

it('guarda el horario semanal, rechaza tramos cruzados y lo deja en la bitácora', function (): void {
    $clinica = clinicaConSedes();
    $sede = $clinica['branch']->id;
    $this->actingAs($clinica['admin']);

    $this->putJson("/api/v1/branches/{$sede}/hours", ['ranges' => [
        ['weekday' => 1, 'opens_at' => '09:00', 'closes_at' => '13:00'],
        ['weekday' => 1, 'opens_at' => '12:00', 'closes_at' => '18:00'],
    ]])->assertUnprocessable()->assertJsonValidationErrors('ranges.1.opens_at');
    $this->putJson("/api/v1/branches/{$sede}/hours", ['ranges' => [['weekday' => 2, 'opens_at' => '18:00', 'closes_at' => '09:00']]])
        ->assertUnprocessable()->assertJsonValidationErrors('ranges.0.closes_at');

    $semana = [];
    foreach (range(1, 6) as $dia) {
        $semana[] = ['weekday' => $dia, 'opens_at' => '09:00', 'closes_at' => '13:00'];
        $semana[] = ['weekday' => $dia, 'opens_at' => '15:00', 'closes_at' => '20:00'];
    }
    $this->putJson("/api/v1/branches/{$sede}/hours", ['ranges' => $semana])->assertOk()->assertJsonCount(12, 'data');

    expect(DB::table('audit_logs')->where('action', 'branch.hours.updated')->exists())->toBeTrue();
});

it('el calendario combina horario, feriados nacionales y días no laborables propios', function (): void {
    $clinica = clinicaConSedes();
    $sede = $clinica['branch']->id;
    $this->actingAs($clinica['admin']);
    $this->putJson("/api/v1/branches/{$sede}/hours", ['ranges' => [
        ['weekday' => 1, 'opens_at' => '09:00', 'closes_at' => '13:00'],
        ['weekday' => 3, 'opens_at' => '09:00', 'closes_at' => '18:00'],
    ]])->assertOk();

    // Lunes normal: abre. Miércoles 28-07-2027: Fiestas Patrias.
    $this->getJson("/api/v1/branches/{$sede}/calendar?date=2027-03-01")->assertJsonPath('data.open', true)->assertJsonPath('data.ranges.0.opens_at', '09:00');
    $this->getJson("/api/v1/branches/{$sede}/calendar?date=2027-07-28")->assertJsonPath('data.open', false)->assertJsonPath('data.holiday', 'Fiestas Patrias');
    $this->getJson("/api/v1/branches/{$sede}/calendar?date=2027-03-02")->assertJsonPath('data.open', false)->assertJsonPath('data.holiday', null);

    // Día no laborable solo de esta sede.
    $this->postJson('/api/v1/holidays', ['date' => '2027-03-08', 'name' => 'Aniversario de la sede', 'branch_id' => $sede])->assertCreated();
    $this->getJson("/api/v1/branches/{$sede}/calendar?date=2027-03-08")->assertJsonPath('data.holiday', 'Aniversario de la sede');
    $this->getJson("/api/v1/branches/{$clinica['norte']->id}/calendar?date=2027-03-08")->assertJsonPath('data.holiday', null);

    $feriados = collect($this->getJson('/api/v1/holidays?year=2027')->json('data'));
    expect($feriados->where('national', true)->pluck('name'))->toContain('Viernes Santo', 'Batalla de Ayacucho')
        ->and($feriados->where('national', false)->pluck('name')->all())->toBe(['Aniversario de la sede']);
});

it('calcula Jueves y Viernes Santo según la Pascua', function (): void {
    expect(PeruHolidays::easter(2026)->toDateString())->toBe('2026-04-05')
        ->and(PeruHolidays::easter(2027)->toDateString())->toBe('2027-03-28')
        ->and(PeruHolidays::forYear(2026))->toHaveKey('2026-04-02', 'Jueves Santo')->toHaveKey('2026-04-03', 'Viernes Santo')
        ->and(PeruHolidays::forYear(2026))->toHaveCount(16);
});

it('isOpenAt respeta los tramos', function (): void {
    $clinica = clinicaConSedes();
    $sede = $clinica['branch']->id;

    app(TenantContext::class)->runAs($clinica['organization']->id, function () use ($sede): void {
        DB::table('branch_hours')->insert(['id' => (string) str()->ulid(), 'organization_id' => app(TenantContext::class)->organizationId(), 'branch_id' => $sede, 'weekday' => 1, 'opens_at' => '09:00', 'closes_at' => '13:00']);
        $calendario = app(BranchCalendar::class);

        expect($calendario->isOpenAt($sede, CarbonImmutable::parse('2027-03-01 09:00')))->toBeTrue()
            ->and($calendario->isOpenAt($sede, CarbonImmutable::parse('2027-03-01 13:00')))->toBeFalse()
            ->and($calendario->isOpenAt($sede, CarbonImmutable::parse('2027-03-02 10:00')))->toBeFalse();
    });
});
