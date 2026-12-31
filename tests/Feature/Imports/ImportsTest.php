<?php

use App\Core\Tenancy\TenantContext;
use App\Modules\Clients\Models\Client;
use App\Modules\Imports\Models\ImportBatch;
use App\Modules\Patients\Models\Patient;
use App\Modules\Preventive\Models\PreventiveApplication;
use App\Modules\Preventive\Models\PreventiveProduct;
use App\Modules\Preventive\Models\PreventiveSchedule;
use App\Modules\Scheduling\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/** @param list<string> $filas */
function subirCsv(TestCase $test, string $tipo, array $filas, string $ruta = 'imports'): TestResponse
{
    return $test->post("/api/v1/{$ruta}", [
        'type' => $tipo,
        'file' => UploadedFile::fake()->createWithContent("{$tipo}.csv", implode("\r\n", $filas)),
    ], ['Accept' => 'application/json']);
}

/** @return array<string, mixed> */
function clinicaQueImporta(TestCase $test): array
{
    $clinica = clinicaDeClientes();
    $admin = personaConRol($clinica, 'migracion@alfa.test', 'clinic_admin');
    $test->actingAs($admin);
    $test->withHeader('X-Branch-Id', $clinica['branch']->id);

    return $clinica;
}

/** @return list<mixed> */
function enLaClinica(array $clinica, Closure $consulta): mixed
{
    return app(TenantContext::class)->runAs($clinica['organization']->id, $consulta);
}

const CLIENTES = [
    'tipo_documento;numero_documento;nombre;celular;correo',
    'DNI;45678912;José Pérez Quispe;987654321;jose@correo.test',
    'dni;123;Documento Corto;;',
    'DNI;45678912;José Pérez Repetido;;',
];

it('la simulación informa fila por fila y no guarda nada', function () {
    $clinica = clinicaQueImporta($this);

    subirCsv($this, 'clients', CLIENTES, 'imports/preview')->assertOk()
        ->assertJsonPath('data.ready', 1)->assertJsonPath('data.errors', 1)->assertJsonPath('data.skipped', 1)
        ->assertJsonPath('data.rows.0.row', 2)->assertJsonPath('data.rows.1.status', 'error')->assertJsonPath('data.rows.2.status', 'skipped');

    expect(enLaClinica($clinica, fn () => [Client::query()->count(), ImportBatch::query()->count()]))->toBe([0, 0]);
});

it('importa lo válido, no duplica al repetir y deshace el lote', function () {
    $clinica = clinicaQueImporta($this);

    $lote = subirCsv($this, 'clients', CLIENTES)->assertCreated()->assertJsonPath('data.batch.imported', 1)->json('data.batch.id');
    subirCsv($this, 'clients', CLIENTES)->assertStatus(422)->assertJsonPath('code', 'nothing_to_import');

    $this->postJson("/api/v1/imports/{$lote}/revert")->assertOk()->assertJsonPath('data.removed', 1)->assertJsonPath('data.kept', []);
    expect(enLaClinica($clinica, fn () => Client::query()->count()))->toBe(0);
    $this->getJson('/api/v1/imports')->assertOk()->assertJsonPath('data.0.status', 'reverted');
    $this->postJson("/api/v1/imports/{$lote}/revert")->assertStatus(409);
});

it('lee el CSV que guarda Excel en español aunque no esté en UTF-8', function () {
    $clinica = clinicaQueImporta($this);
    $fila = mb_convert_encoding('DNI;45678912;María Ñahui', 'Windows-1252', 'UTF-8');

    subirCsv($this, 'clients', ['tipo_documento;numero_documento;nombre', $fila])->assertCreated();

    expect(enLaClinica($clinica, fn () => Client::query()->value('full_name')))->toBe('María Ñahui');
});

it('rechaza un archivo sin las columnas de la plantilla', function () {
    clinicaQueImporta($this);

    subirCsv($this, 'patients', ['nombre;especie', 'Max;Perro'], 'imports/preview')->assertStatus(422)->assertJsonPath('code', 'invalid_file');
});

it('migra pacientes, vacunas y citas, y no borra al paciente que ya se usó', function () {
    $clinica = clinicaQueImporta($this);
    subirCsv($this, 'clients', ['tipo_documento;numero_documento;nombre', 'DNI;45678912;José Pérez'])->assertCreated();

    $pacientes = subirCsv($this, 'patients', [
        'documento_titular;nombre;especie;sexo;fecha_nacimiento',
        '45678912;Max;Perro;Macho;05/03/2022',
        '45678912;Luna;gato;;',
        '99999999;Sin Titular;Perro;;',
    ])->assertCreated()->assertJsonPath('data.report.ready', 2)->assertJsonPath('data.report.errors', 1)->json('data.batch.id');

    enLaClinica($clinica, fn () => PreventiveProduct::query()->create(['name' => 'Antirrábica', 'kind' => 'vaccine', 'species' => ['dog'], 'is_active' => true]));
    $vacunas = subirCsv($this, 'vaccinations', [
        'documento_titular;paciente;producto;fecha_aplicacion;proxima_fecha',
        '45678912;MAX;antirrabica;10/01/2025;10/01/2027',
        '45678912;Max;Inventada;10/01/2025;',
    ])->assertCreated()->assertJsonPath('data.report.ready', 1)->assertJsonPath('data.report.errors', 1)->json('data.batch.id');

    foreach (range(0, 6) as $dia) {
        DB::table('branch_hours')->insert(['id' => (string) Str::ulid(), 'organization_id' => $clinica['organization']->id, 'branch_id' => $clinica['branch']->id, 'weekday' => $dia, 'opens_at' => '09:00', 'closes_at' => '18:00']);
    }
    $manana = CarbonImmutable::now('America/Lima')->addDays(7)->next('Monday')->format('d/m/Y');
    $this->postJson('/api/v1/scheduling/services', ['name' => 'Consulta', 'duration_minutes' => 30])->assertCreated();
    subirCsv($this, 'appointments', ['documento_titular;paciente;servicio;fecha;hora', "45678912;Max;consulta;{$manana};10:00"], 'imports/preview')
        ->assertJsonPath('data.rows.0.message', null);
    $citas = subirCsv($this, 'appointments', [
        'documento_titular;paciente;servicio;fecha;hora',
        "45678912;Max;consulta;{$manana};10:00",
        '45678912;Max;Consulta;01/01/2020;10:00',
    ])->assertCreated()->assertJsonPath('data.report.ready', 1)->assertJsonPath('data.report.errors', 1)->json('data.batch.id');

    // Con vacunas y cita, los pacientes no se pueden borrar; Luna, que no se usó, sí.
    $this->postJson("/api/v1/imports/{$pacientes}/revert")->assertOk()->assertJsonPath('data.removed', 1)->assertJsonCount(1, 'data.kept');
    expect(enLaClinica($clinica, fn () => Patient::query()->pluck('name')->all()))->toBe(['Max']);

    $this->postJson("/api/v1/imports/{$citas}/revert")->assertOk()->assertJsonPath('data.removed', 1);
    $this->postJson("/api/v1/imports/{$vacunas}/revert")->assertOk()->assertJsonPath('data.removed', 1);
    expect(enLaClinica($clinica, fn () => [Appointment::query()->count(), PreventiveApplication::query()->count(), PreventiveSchedule::query()->count()]))->toBe([0, 0, 0]);
    $this->postJson("/api/v1/imports/{$pacientes}/revert")->assertOk()->assertJsonPath('data.removed', 1)->assertJsonPath('data.kept', []);
});

it('solo la administración de la clínica importa', function () {
    $clinica = clinicaDeClientes();
    $this->actingAs($clinica['recepcion']);

    subirCsv($this, 'clients', CLIENTES, 'imports/preview')->assertForbidden();
    $this->getJson('/api/v1/imports')->assertForbidden();
});

/** @param array<string, list<list<mixed>>> $hojas */
function subirExcel(TestCase $test, string $tipo, array $hojas, string $ruta = 'imports'): TestResponse
{
    $path = (string) tempnam(sys_get_temp_dir(), 'imp');
    $writer = new Writer;
    $writer->openToFile($path);
    $primera = true;
    foreach ($hojas as $nombre => $filas) {
        $hoja = $primera ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
        $hoja->setName($nombre);
        $primera = false;
        $writer->addRows(array_map(fn (array $fila): Row => new Row(array_map(fn (mixed $valor): Cell => $valor instanceof Cell ? $valor : Cell::fromValue($valor), $fila)), $filas));
    }
    $writer->close();

    return $test->post("/api/v1/{$ruta}", [
        'type' => $tipo, 'file' => new UploadedFile($path, 'clinica.xlsx', null, null, true),
    ], ['Accept' => 'application/json']);
}

it('lee un Excel con los nombres de columna y los valores que usa una clínica', function () {
    $clinica = clinicaQueImporta($this);
    $libro = [
        'Clientes' => [
            ['DNI', 'Nombres', 'Apellidos', 'Celular', 'Email'],
            [45678912, 'Rosa', 'Quispe Mamani', 987654321, 'rosa@correo.test'],
        ],
        'Pacientes' => [
            ['DNI Propietario', 'Mascota', 'Especie', 'Raza', 'Sexo', 'F. Nacimiento'],
            [45678912, 'Firulais', 'Canino', 'Poodle', 'M', Cell::fromValue(new DateTimeImmutable('2022-03-05'), (new Style)->withFormat('dd/mm/yyyy'))],
            [45678912, 'Michi', 'Felino', 'Atigrado', 'H', 44625],
        ],
    ];

    subirExcel($this, 'clients', $libro)->assertCreated()->assertJsonPath('data.report.ready', 1);
    subirExcel($this, 'patients', $libro)->assertCreated()->assertJsonPath('data.report.ready', 2)
        ->assertJsonPath('data.report.rows.0.message', null)
        ->assertJsonPath('data.report.rows.1.message', 'La raza «Atigrado» no está en el catálogo; quedó anotada en las notas.');

    [$perro, $gato] = enLaClinica($clinica, fn () => Patient::query()->orderBy('code')->get()->all());
    expect([$perro->species, $perro->breed, $perro->sex, $perro->birth_date?->toDateString()])->toBe(['dog', 'dog_caniche', 'male', '2022-03-05'])
        ->and([$gato->species, $gato->breed, $gato->notes, $gato->birth_date?->toDateString()])->toBe(['cat', null, 'Raza en el sistema anterior: Atigrado', '2022-03-05']);
    expect(enLaClinica($clinica, fn () => Client::query()->value('full_name')))->toBe('Rosa Quispe Mamani');
});

it('explica qué hacer con un Excel antiguo', function () {
    clinicaQueImporta($this);

    subirCsv($this, 'clients', ["\xD0\xCF\x11\xE0 contenido"], 'imports/preview')->assertStatus(422)->assertJsonPath('code', 'invalid_file');
});
