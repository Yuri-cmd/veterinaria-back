<?php

use App\Models\User;
use App\Modules\Clients\Application\ClientNormalizer;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

it('normaliza nombres, documentos y teléfonos', function (): void {
    expect(ClientNormalizer::text('  José   PÉREZ-Ñandú '))->toBe('jose perez nandu')
        ->and(ClientNormalizer::nameKey('Pérez, José'))->toBe(ClientNormalizer::nameKey('Jose Perez'))
        ->and(ClientNormalizer::document(' 20-123 456.786 '))->toBe('20123456786')
        ->and(ClientNormalizer::phone('987 654 321'))->toBe('+51987654321')
        ->and(ClientNormalizer::phone('+51 987-654-321'))->toBe('+51987654321')
        ->and(ClientNormalizer::phone('51987654321'))->toBe('+51987654321')
        ->and(ClientNormalizer::phone('0051987654321'))->toBe('+51987654321')
        ->and(ClientNormalizer::phone('01 444 5566'))->toBe('+5114445566')
        ->and(ClientNormalizer::phone('+1 305 555 0100'))->toBe('+13055550100')
        ->and(ClientNormalizer::phone('12345'))->toBeNull()
        ->and(ClientNormalizer::phone('abc'))->toBeNull();
});

it('crea un cliente con sus contactos y direcciones, todo normalizado', function (): void {
    $clinica = clinicaDeClientes();
    $this->actingAs($clinica['recepcion']);

    $respuesta = $this->postJson('/api/v1/clients', clienteValido())->assertCreated()
        ->assertJsonPath('data.full_name', 'José Pérez Quispe')->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.operational_opt_in', true)->assertJsonPath('data.marketing_opt_in', false);

    $contactos = collect($respuesta->json('data.contacts'));
    expect($contactos->firstWhere('type', 'phone')['normalized_value'])->toBe('+51987654321')
        ->and($contactos->firstWhere('type', 'phone')['is_primary'])->toBeTrue()
        ->and($contactos->firstWhere('type', 'email')['normalized_value'])->toBe('jose.perez@correo.test')
        ->and($respuesta->json('data.addresses.0.is_primary'))->toBeTrue();
    expect(DB::table('audit_logs')->where('auditable_type', 'like', '%Client')->where('action', 'created')->exists())->toBeTrue();
});

it('valida el documento: formato, RUC y empresas', function (): void {
    $clinica = clinicaDeClientes();
    $this->actingAs($clinica['recepcion']);

    $this->postJson('/api/v1/clients', clienteValido(['document_number' => '123']))->assertUnprocessable()->assertJsonValidationErrors('document_number');
    $this->postJson('/api/v1/clients', clienteValido(['document_type' => 'inventado']))->assertUnprocessable()->assertJsonValidationErrors('document_type');
    $this->postJson('/api/v1/clients', clienteValido(['kind' => 'company', 'full_name' => 'Pet Shop S.A.C.']))->assertUnprocessable()
        ->assertJsonPath('errors.document_type.0', 'Una empresa se identifica con su RUC.');
    $this->postJson('/api/v1/clients', clienteValido(['kind' => 'company', 'full_name' => 'Pet Shop S.A.C.', 'document_type' => 'ruc', 'document_number' => '20100070971']))
        ->assertUnprocessable()->assertJsonPath('errors.document_number.0', 'El RUC no es válido.');
    $this->postJson('/api/v1/clients', clienteValido(['kind' => 'company', 'full_name' => 'Pet Shop S.A.C.', 'document_type' => 'ruc', 'document_number' => '20-100 070 970', 'contacts' => [], 'addresses' => []]))
        ->assertCreated()->assertJsonPath('data.document_number', '20100070970');
});

it('rechaza teléfonos, correos y ubigeos no válidos bajo su campo', function (): void {
    $clinica = clinicaDeClientes();
    $this->actingAs($clinica['recepcion']);

    $this->postJson('/api/v1/clients', clienteValido(['contacts' => [['type' => 'phone', 'value' => '12345']]]))->assertUnprocessable()->assertJsonValidationErrors('contacts.0.value');
    $this->postJson('/api/v1/clients', clienteValido(['contacts' => [['type' => 'email', 'value' => 'no-es-correo']]]))->assertUnprocessable()->assertJsonValidationErrors('contacts.0.value');
    $this->postJson('/api/v1/clients', clienteValido(['addresses' => [['line' => 'Calle 1', 'ubigeo_code' => '990101']]]))->assertUnprocessable()->assertJsonValidationErrors('addresses.0.ubigeo_code');
    expect(DB::table('clients')->count())->toBe(0);
});

it('un documento repetido se rechaza con el nombre de quien ya lo tiene, pero otra clínica puede registrarlo', function (): void {
    $alfa = clinicaDeClientes();
    $beta = clinicaDeClientes('20987654321', 'beta');
    $this->actingAs($alfa['recepcion']);
    $this->postJson('/api/v1/clients', clienteValido())->assertCreated();

    $this->postJson('/api/v1/clients', clienteValido(['full_name' => 'Otra Persona', 'contacts' => []]))->assertUnprocessable()
        ->assertJsonPath('errors.document_number.0', 'Ya existe un cliente con ese documento: José Pérez Quispe.');

    $this->actingAs($beta['recepcion']);
    $this->postJson('/api/v1/clients', clienteValido())->assertCreated();
});

it('avisa de posibles duplicados por teléfono o por nombre con otro orden, y deja continuar si se confirma', function (): void {
    $clinica = clinicaDeClientes();
    $this->actingAs($clinica['recepcion']);
    $existente = $this->postJson('/api/v1/clients', clienteValido())->assertCreated()->json('data.id');

    $mismoTelefono = clienteValido(['full_name' => 'Marta Ríos', 'document_number' => '11112222', 'contacts' => [['type' => 'phone', 'value' => '+51 987-654-321']], 'addresses' => []]);
    $respuesta = $this->postJson('/api/v1/clients', $mismoTelefono)->assertStatus(409)->assertJsonPath('code', 'possible_duplicates');
    expect($respuesta->json('candidates.0'))->toMatchArray(['id' => $existente, 'reasons' => ['contact']]);

    $otroOrden = clienteValido(['full_name' => 'Quispe Pérez, José', 'document_number' => '33334444', 'contacts' => [], 'addresses' => []]);
    $this->postJson('/api/v1/clients', $otroOrden)->assertStatus(409)->assertJsonPath('candidates.0.reasons', ['name']);

    $this->postJson('/api/v1/clients', [...$mismoTelefono, 'acknowledge_duplicates' => true])->assertCreated();
    expect(DB::table('clients')->count())->toBe(2);
});

it('la comprobación previa devuelve las coincidencias con su motivo', function (): void {
    $clinica = clinicaDeClientes();
    $this->actingAs($clinica['recepcion']);
    $existente = $this->postJson('/api/v1/clients', clienteValido())->assertCreated()->json('data.id');

    $this->postJson('/api/v1/clients/duplicate-check', ['full_name' => 'Jose Perez Quispe', 'document_type' => 'dni', 'document_number' => '45678912', 'contacts' => [['type' => 'email', 'value' => 'JOSE.PEREZ@correo.test']]])
        ->assertOk()->assertJsonPath('data.0.id', $existente)->assertJsonPath('data.0.reasons', ['document', 'contact', 'name']);
    $this->postJson('/api/v1/clients/duplicate-check', ['full_name' => 'Ana Torres'])->assertOk()->assertJsonCount(0, 'data');
    $this->postJson('/api/v1/clients/duplicate-check', ['full_name' => 'Jose Perez Quispe', 'ignore_id' => $existente])->assertOk()->assertJsonCount(0, 'data');
});

it('lista por orden alfabético, con paginación, y separa activos de inactivos', function (): void {
    $clinica = clinicaDeClientes();
    $this->actingAs($clinica['recepcion']);
    foreach (['Zoila Mamani', 'Ana Torres', 'Carlos Díaz'] as $i => $nombre) {
        $this->postJson('/api/v1/clients', clienteValido(['full_name' => $nombre, 'document_number' => '4000000'.$i, 'contacts' => [], 'addresses' => []]))->assertCreated();
    }
    $id = DB::table('clients')->where('full_name', 'Ana Torres')->value('id');
    $version = DB::table('clients')->where('id', $id)->value('lock_version');
    $this->putJson("/api/v1/clients/{$id}", ['lock_version' => $version, 'status' => 'inactive'])->assertOk()->assertJsonPath('data.status', 'inactive');

    expect(collect($this->getJson('/api/v1/clients')->json('data'))->pluck('full_name')->all())->toBe(['Carlos Díaz', 'Zoila Mamani']);
    expect(collect($this->getJson('/api/v1/clients?status=inactive')->json('data'))->pluck('full_name')->all())->toBe(['Ana Torres']);
    expect($this->getJson('/api/v1/clients?status=all&per_page=2')->assertOk()->json('data'))->toHaveCount(2);
});

it('edita un cliente y la búsqueda sigue la edición; un conflicto de versión avisa', function (): void {
    $clinica = clinicaDeClientes();
    $this->actingAs($clinica['recepcion']);
    $id = $this->postJson('/api/v1/clients', clienteValido())->assertCreated()->json('data.id');

    $this->putJson("/api/v1/clients/{$id}", [
        'lock_version' => 0, 'full_name' => 'José Pérez Quispe Jr.', 'contacts' => [['type' => 'phone', 'value' => '955 111 222']], 'preferred_channel' => 'whatsapp',
    ])->assertOk()->assertJsonPath('data.full_name', 'José Pérez Quispe Jr.')->assertJsonPath('data.lock_version', 1)
        ->assertJsonPath('data.preferred_channel', 'whatsapp')->assertJsonCount(1, 'data.contacts');

    expect(collect($this->getJson('/api/v1/clients?q=955111222')->json('data'))->pluck('id')->all())->toBe([$id]);
    expect($this->getJson('/api/v1/clients?q=987654321')->json('data'))->toBe([]);

    $this->putJson("/api/v1/clients/{$id}", ['lock_version' => 0, 'full_name' => 'Otro nombre'])->assertConflict()->assertJsonPath('code', 'stale_record');
    expect(DB::table('audit_logs')->where('action', 'client.contacts_changed')->exists())->toBeTrue();
});

it('un cliente no puede quedarse con el documento de otro', function (): void {
    $clinica = clinicaDeClientes();
    $this->actingAs($clinica['recepcion']);
    $this->postJson('/api/v1/clients', clienteValido())->assertCreated();
    $otro = $this->postJson('/api/v1/clients', clienteValido(['full_name' => 'Marta Ríos', 'document_number' => '70001234', 'contacts' => [], 'addresses' => []]))->assertCreated()->json('data.id');

    $this->putJson("/api/v1/clients/{$otro}", ['lock_version' => 0, 'document_number' => '45678912'])->assertUnprocessable()->assertJsonValidationErrors('document_number');
});

it('el consentimiento de marketing es aparte del operativo y registra cuándo se dio', function (): void {
    $clinica = clinicaDeClientes();
    $this->actingAs($clinica['recepcion']);
    $creado = $this->postJson('/api/v1/clients', clienteValido(['marketing_opt_in' => true, 'operational_opt_in' => false, 'preferred_schedule' => 'Tardes']))->assertCreated()
        ->assertJsonPath('data.marketing_opt_in', true)->assertJsonPath('data.operational_opt_in', false)->assertJsonPath('data.preferred_schedule', 'Tardes');
    expect($creado->json('data.marketing_opt_in_at'))->not->toBeNull();

    $quitado = $this->putJson('/api/v1/clients/'.$creado->json('data.id'), ['lock_version' => 0, 'marketing_opt_in' => false])->assertOk();
    expect($quitado->json('data.marketing_opt_in'))->toBeFalse()->and($quitado->json('data.marketing_opt_in_at'))->toBeNull()->and($quitado->json('data.operational_opt_in'))->toBeFalse();
});

it('consultar la ficha de un cliente queda en el registro de accesos', function (): void {
    $clinica = clinicaDeClientes();
    $this->actingAs($clinica['recepcion']);
    $id = $this->postJson('/api/v1/clients', clienteValido())->assertCreated()->json('data.id');

    $this->getJson("/api/v1/clients/{$id}")->assertOk()->assertJsonPath('data.document_number', '45678912');

    expect(DB::table('access_logs')->where('resource_type', 'client')->where('resource_id', $id)->where('action', 'view')->count())->toBe(1);
});

it('quien solo consulta no crea ni edita, y sin permiso no ve nada', function (): void {
    $clinica = clinicaDeClientes();
    $this->actingAs($clinica['recepcion']);
    $id = $this->postJson('/api/v1/clients', clienteValido())->assertCreated()->json('data.id');

    $this->actingAs($clinica['tecnico']);
    $this->getJson('/api/v1/clients')->assertOk();
    $this->getJson("/api/v1/clients/{$id}")->assertOk();
    $this->postJson('/api/v1/clients', clienteValido(['document_number' => '70001234']))->assertForbidden();
    $this->postJson('/api/v1/clients/duplicate-check', ['full_name' => 'Jose'])->assertForbidden();
    $this->putJson("/api/v1/clients/{$id}", ['lock_version' => 0, 'full_name' => 'Otro'])->assertForbidden();

    $sinRol = User::query()->create(['name' => 'Sin rol', 'email' => 'sin@alfa.test', 'password' => 'secreto-123', 'status' => User::STATUS_ACTIVE, 'organization_id' => $clinica['organization']->id]);
    $this->actingAs($sinRol);
    $this->getJson('/api/v1/clients')->assertForbidden();
});

it('un cliente de otra clínica no se ve, no se busca y no se edita', function (): void {
    $alfa = clinicaDeClientes();
    $beta = clinicaDeClientes('20987654321', 'beta');
    $this->actingAs($alfa['recepcion']);
    $id = $this->postJson('/api/v1/clients', clienteValido())->assertCreated()->json('data.id');

    $this->actingAs($beta['recepcion']);
    $this->getJson("/api/v1/clients/{$id}")->assertNotFound();
    $this->putJson("/api/v1/clients/{$id}", ['lock_version' => 0, 'full_name' => 'Hackeado'])->assertNotFound();
    $this->postJson('/api/v1/clients/duplicate-check', ['full_name' => 'Jose Perez Quispe', 'document_type' => 'dni', 'document_number' => '45678912'])->assertOk()->assertJsonCount(0, 'data');
});
