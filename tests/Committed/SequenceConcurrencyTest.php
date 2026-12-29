<?php

use App\Modules\Documents\Models\Document;
use App\Modules\Pharmacy\Models\Prescription;
use Illuminate\Support\Facades\DB;

// C16: dos emisiones simultáneas no pueden recibir el mismo correlativo. El numerador se bloquea (FOR UPDATE); aquí
// otra conexión sostiene ese candado, como lo haría una emisión en curso, y se comprueba que la segunda no avanza.

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Otra conexión con la fila del numerador bloqueada. */
function candadoDelNumerador(string $tipo): PDO
{
    /** @var array<string, mixed> $db */
    $db = config('database.connections.'.config('database.default'));
    $otra = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['database']}", (string) $db['username'], (string) $db['password']);
    $otra->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $otra->beginTransaction();
    $otra->prepare('select id from sequences where type = ? for update')->execute([$tipo]);

    return $otra;
}

function numeroDe(string $codigo): int
{
    return (int) substr($codigo, (int) strrpos($codigo, '-') + 1);
}

it('una receta espera el numerador y no repite ni salta el correlativo (C16)', function (): void {
    [, $paciente, , $primera] = recetaEmitida($this);
    $borrador = $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated()->json('data');

    $otra = candadoDelNumerador('prescription');
    DB::statement('set session innodb_lock_wait_timeout = 1');
    $this->postJson("/api/v1/pharmacy/prescriptions/{$borrador['id']}/issue", ['lock_version' => $borrador['lock_version']])->assertStatus(500);
    expect(Prescription::query()->withoutGlobalScopes()->whereKey($borrador['id'])->value('code'))->toBeNull();

    $otra->rollBack();
    DB::statement('set session innodb_lock_wait_timeout = 50');
    $segunda = $this->postJson("/api/v1/pharmacy/prescriptions/{$borrador['id']}/issue", ['lock_version' => $borrador['lock_version']])->assertOk()->json('data');

    expect(numeroDe($segunda['code']))->toBe(numeroDe($primera['code']) + 1);
});

it('un documento espera el numerador y no repite ni salta el correlativo (C16)', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $plantilla = collect($this->getJson('/api/v1/documents/templates')->assertOk()->json('data'))->firstWhere('name', 'Constancia de atención')['id'];
    $crear = fn (): array => $this->postJson('/api/v1/documents/records', ['template_id' => $plantilla, 'patient_id' => $paciente])->assertCreated()->json('data');
    $emitir = fn (array $doc) => $this->postJson("/api/v1/documents/records/{$doc['id']}/issue", ['lock_version' => $doc['lock_version']]);

    $primero = $emitir($crear())->assertOk()->json('data');
    $borrador = $crear();

    $otra = candadoDelNumerador('document');
    DB::statement('set session innodb_lock_wait_timeout = 1');
    $emitir($borrador)->assertStatus(500);
    expect(Document::query()->withoutGlobalScopes()->whereKey($borrador['id'])->value('code'))->toBeNull();

    $otra->rollBack();
    DB::statement('set session innodb_lock_wait_timeout = 50');
    $segundo = $emitir($borrador)->assertOk()->json('data');

    expect(numeroDe($segundo['code']))->toBe(numeroDe($primero['code']) + 1);
});
