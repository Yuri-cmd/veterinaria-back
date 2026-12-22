<?php

use App\Core\Catalogs\CatalogItem;
use App\Core\Catalogs\CatalogReferences;
use App\Core\Catalogs\Catalogs;
use App\Core\Catalogs\Ubigeo;
use App\Core\Catalogs\Units;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Clínica con administración y recepción. */
function clinicaConCatalogos(string $ruc = '20123456786', string $prefijo = 'alfa'): array
{
    $clinica = app(OnboardOrganization::class)->handle([
        'legal_name' => "Clínica {$prefijo} S.A.C.", 'ruc' => $ruc,
        'branch_name' => 'Sede principal', 'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador', 'admin_email' => "admin@{$prefijo}.test", 'admin_password' => 'secreto-123',
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($clinica['organization']->id);
    $recepcion = User::query()->create([
        'name' => 'Recepción', 'email' => "recepcion@{$prefijo}.test", 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'organization_id' => $clinica['organization']->id,
    ]);
    $recepcion->assignRole('receptionist');

    return [...$clinica, 'recepcion' => $recepcion];
}

/** Códigos visibles para una clínica, consultados en su contexto (sin cambiar de sesión dentro de la prueba). */
function codigosDe(array $clinica, string $catalog, ?string $parent = null): array
{
    return app(TenantContext::class)->runAs($clinica['organization']->id, fn () => app(Catalogs::class)->items($catalog, $parent)->pluck('code')->all());
}

function codigos($response): array
{
    return collect($response->json('data'))->pluck('code')->all();
}

it('trae los catálogos del sistema a cualquier rol, con razas filtradas por especie', function (): void {
    $clinica = clinicaConCatalogos();
    $this->actingAs($clinica['recepcion']);

    $especies = $this->getJson('/api/v1/catalogs/species')->assertOk();
    expect(codigos($especies))->toContain('dog', 'cat');

    $razas = codigos($this->getJson('/api/v1/catalogs/breed?parent=cat')->assertOk());
    expect($razas)->toContain('cat_mestizo', 'cat_persa')->not->toContain('dog_mestizo');

    $this->getJson('/api/v1/catalogs')->assertOk()->assertJsonFragment(['key' => 'unit', 'label' => 'Unidades']);
    $this->getJson('/api/v1/catalogs/no_existe')->assertNotFound()->assertJsonPath('code', 'catalog_not_found');
});

it('recepción no administra catálogos', function (): void {
    $clinica = clinicaConCatalogos();
    $this->actingAs($clinica['recepcion']);

    $this->postJson('/api/v1/catalogs/species', ['code' => 'alpaca', 'name' => 'Alpaca'])->assertForbidden();
    $this->postJson('/api/v1/catalogs/species/dog/deactivate')->assertForbidden();
});

it('una clínica agrega razas propias que otra clínica no ve', function (): void {
    $alfa = clinicaConCatalogos();
    $beta = clinicaConCatalogos('20987654321', 'beta');

    $this->actingAs($alfa['admin'])
        ->postJson('/api/v1/catalogs/breed', ['code' => 'dog_chusco', 'name' => 'Chusco andino', 'parent_code' => 'dog'])
        ->assertCreated()->assertJsonPath('data.is_system', false);

    expect(codigos($this->getJson('/api/v1/catalogs/breed?parent=dog')))->toContain('dog_chusco');

    expect(codigosDe($beta, 'breed', 'dog'))->toContain('dog_mestizo')->not->toContain('dog_chusco');
});

it('valida el padre y no deja agregar en catálogos del sistema ni duplicar códigos', function (): void {
    $clinica = clinicaConCatalogos();
    $this->actingAs($clinica['admin']);

    $this->postJson('/api/v1/catalogs/breed', ['code' => 'x_raza', 'name' => 'Sin especie', 'parent_code' => 'dragon'])
        ->assertUnprocessable()->assertJsonValidationErrors('parent_code');
    $this->postJson('/api/v1/catalogs/species', ['code' => 'dog', 'name' => 'Perro otra vez'])
        ->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->postJson('/api/v1/catalogs/unit', ['code' => 'cucharada', 'name' => 'Cucharada'])
        ->assertStatus(409)->assertJsonPath('code', 'catalog_not_editable');
});

it('desactivar uno del sistema crea la copia de la clínica y no afecta a las demás', function (): void {
    $alfa = clinicaConCatalogos();
    $beta = clinicaConCatalogos('20987654321', 'beta');

    $this->actingAs($alfa['admin'])->postJson('/api/v1/catalogs/species/ferret/deactivate')
        ->assertOk()->assertJsonPath('data.is_active', false)->assertJsonPath('data.is_system', false);

    expect(codigos($this->getJson('/api/v1/catalogs/species')))->not->toContain('ferret');
    expect(codigos($this->getJson('/api/v1/catalogs/species?include_inactive=1')))->toContain('ferret');
    expect(DB::table('catalog_items')->whereNull('organization_id')->where('code', 'ferret')->value('is_active'))->toBe(1);

    expect(codigosDe($beta, 'species'))->toContain('ferret');
});

it('renombrar usa bloqueo optimista: una versión vieja da 409', function (): void {
    $clinica = clinicaConCatalogos();
    $this->actingAs($clinica['admin']);

    $this->putJson('/api/v1/catalogs/species/guinea_pig', ['name' => 'Cuy'])->assertOk()->assertJsonPath('data.lock_version', 0);
    $this->putJson('/api/v1/catalogs/species/guinea_pig', ['name' => 'Cuy doméstico', 'lock_version' => 0])
        ->assertOk()->assertJsonPath('data.lock_version', 1);

    $this->putJson('/api/v1/catalogs/species/guinea_pig', ['name' => 'Cobayo', 'lock_version' => 0])
        ->assertStatus(409)->assertJsonPath('code', 'stale_record');
});

it('no se elimina un elemento en uso ni uno del sistema: solo se desactiva', function (): void {
    $clinica = clinicaConCatalogos();
    $this->actingAs($clinica['admin']);
    app(CatalogReferences::class)->register('species', 'test_documents', 'title');

    $this->postJson('/api/v1/catalogs/species', ['code' => 'alpaca', 'name' => 'Alpaca'])->assertCreated();
    $this->postJson('/api/v1/catalogs/species', ['code' => 'llama', 'name' => 'Llama'])->assertCreated();
    DB::table('test_documents')->insert([
        'id' => (string) str()->ulid(), 'organization_id' => $clinica['organization']->id, 'title' => 'alpaca',
        'status' => 'draft', 'lock_version' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->deleteJson('/api/v1/catalogs/species/alpaca')->assertStatus(409)->assertJsonPath('code', 'catalog_item_in_use');
    $this->deleteJson('/api/v1/catalogs/species/dog')->assertStatus(409)->assertJsonPath('code', 'catalog_item_system');
    $this->deleteJson('/api/v1/catalogs/species/llama')->assertNoContent();

    expect(codigos($this->getJson('/api/v1/catalogs/species')))->toContain('alpaca')->not->toContain('llama');
});

it('un elemento del sistema no se puede modificar directamente', function (): void {
    $item = CatalogItem::query()->withoutGlobalScopes()->whereNull('organization_id')->where('code', 'dog')->firstOrFail();
    $item->name = 'Can';

    expect(fn () => $item->save())->toThrow(LogicException::class);
});

it('la regla InCatalog acepta solo códigos activos', function (): void {
    $clinica = clinicaConCatalogos();

    app(TenantContext::class)->runAs($clinica['organization']->id, function (): void {
        $catalogs = app(Catalogs::class);
        expect($catalogs->isValid('sex', 'female'))->toBeTrue()
            ->and($catalogs->isValid('sex', 'hermafrodita'))->toBeFalse()
            ->and($catalogs->isValid('breed', 'cat_persa', 'cat'))->toBeTrue()
            ->and($catalogs->isValid('breed', 'cat_persa', 'dog'))->toBeFalse();

        $catalogs->setActive('sex', 'unknown', false);
        expect($catalogs->isValid('sex', 'unknown'))->toBeFalse();
    });
});

it('convierte unidades de la misma dimensión y rechaza las incompatibles', function (): void {
    $clinica = clinicaConCatalogos();

    app(TenantContext::class)->runAs($clinica['organization']->id, function (): void {
        $units = app(Units::class);
        expect($units->convert(1.5, 'g', 'mg'))->toBe(1500.0)
            ->and($units->convert(250, 'mcg', 'mg'))->toBe(0.25)
            ->and($units->convert(2, 'percent', 'mg_ml'))->toBe(20.0)
            ->and(fn () => $units->convert(1, 'mg', 'ml'))->toThrow(InvalidArgumentException::class);
    });
});

it('lista los 25 departamentos y luego los hijos que se importen del CSV del INEI', function (): void {
    $clinica = clinicaConCatalogos();
    $this->actingAs($clinica['recepcion']);

    $departamentos = $this->getJson('/api/v1/ubigeo')->assertOk()->json('data');
    expect($departamentos)->toHaveCount(25)->and(collect($departamentos)->pluck('name'))->toContain('Lima', 'Áncash');

    $csv = tempnam(sys_get_temp_dir(), 'ubigeo');
    file_put_contents($csv, "\u{FEFF}ubigeo;departamento;provincia;distrito\n150101;LIMA;LIMA;LIMA\n150122;LIMA;LIMA;MIRAFLORES\n070101;CALLAO;CALLAO;CALLAO\n");
    $this->artisan('vms:ubigeo:import', ['path' => $csv])->assertSuccessful();
    $this->artisan('vms:ubigeo:import', ['path' => $csv])->assertSuccessful();
    unlink($csv);

    expect(Ubigeo::query()->where('level', 'department')->count())->toBe(25);
    expect(collect($this->getJson('/api/v1/ubigeo?parent=150100')->json('data'))->pluck('code')->all())->toBe(['150101', '150122']);
    expect($this->getJson('/api/v1/ubigeo?parent=150000')->json('data.0.code'))->toBe('150100');
});

it('los cambios de catálogo quedan en la bitácora', function (): void {
    $clinica = clinicaConCatalogos();
    $this->actingAs($clinica['admin'])->postJson('/api/v1/catalogs/species', ['code' => 'alpaca', 'name' => 'Alpaca'])->assertCreated();

    expect(DB::table('audit_logs')->where('auditable_type', CatalogItem::class)->where('action', 'created')->exists())->toBeTrue();
});
