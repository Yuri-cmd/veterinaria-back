<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
    Storage::fake('local');
});

/** Un archivo de verdad: el falso de Laravel deduce el tipo por el nombre y no probaría nada. */
function archivo(string $nombre, string $contenido): UploadedFile
{
    $ruta = (string) tempnam(sys_get_temp_dir(), 'adj');
    file_put_contents($ruta, $contenido);

    return new UploadedFile($ruta, $nombre, null, null, true);
}

function fotoJpegConMetadatos(): string
{
    ob_start();
    imagejpeg(imagecreatetruecolor(20, 20));
    $jpeg = (string) ob_get_clean();
    $exif = "Exif\0\0SECRETO-GPS";

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
}

function subir(mixed $test, string $paciente, UploadedFile $file, array $extra = []): mixed
{
    return $test->post('/api/v1/documents/attachments', ['patient_id' => $paciente, 'category' => 'photo', 'file' => $file, ...$extra], ['Accept' => 'application/json']);
}

it('guarda una foto sin metadatos, en disco privado, y deja descargarla con constancia', function (): void {
    [, $paciente] = clinicaDeConsulta($this);

    $foto = subir($this, $paciente, archivo('herida.jpg', fotoJpegConMetadatos()))->assertCreated()->json('data');
    $fila = DB::table('attachments')->where('id', $foto['id'])->first();

    expect($foto['scan_status'])->toBe('clean')->and($foto['mime'])->toBe('image/jpeg')
        ->and(Storage::disk('local')->get($fila->path))->not->toContain('SECRETO-GPS')
        ->and($fila->sha256)->toBe(hash('sha256', Storage::disk('local')->get($fila->path)));
    $this->get("/api/v1/documents/attachments/{$foto['id']}/download")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect(DB::table('access_logs')->where('resource_type', 'attachment')->where('action', 'download')->count())->toBe(1)
        ->and(DB::table('audit_logs')->get()->toJson())->not->toContain('herida.jpg');
});

it('rechaza un tipo disfrazado aunque la extensión parezca buena (C21)', function (): void {
    [, $paciente] = clinicaDeConsulta($this);

    subir($this, $paciente, archivo('foto.jpg', '<?php system($_GET["c"]);'))->assertStatus(422)->assertJsonValidationErrors('file', 'errors');
    subir($this, $paciente, archivo('informe.pdf', '<html><script>alert(1)</script></html>'))->assertStatus(422);
    expect(DB::table('attachments')->count())->toBe(0)->and(Storage::disk('local')->allFiles('attachments'))->toBe([]);
});

it('rechaza lo que el antivirus marca y no lo deja en disco (C21)', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $eicar = 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-'.'ANTIVIRUS-TEST-FILE!$H+H*';

    subir($this, $paciente, archivo('resultado.pdf', "%PDF-1.4\n{$eicar}\n%%EOF"))->assertStatus(422)->assertJsonPath('code', 'file_infected');
    subir($this, $paciente, archivo('activo.pdf', "%PDF-1.4\n<< /S /JavaScript /JS (app.alert(1)) >>\n%%EOF"))->assertStatus(422);

    expect(Storage::disk('local')->allFiles('attachments'))->toBe([])
        ->and($this->getJson("/api/v1/documents/attachments?patient_id={$paciente}")->json('data'))->toBe([]);
});

it('sin antivirus disponible el archivo queda en revisión y no se descarga', function (): void {
    config(['files.scanner' => 'clamav', 'files.clamav.socket' => 'tcp://127.0.0.1:1', 'files.clamav.timeout' => 1]);
    [, $paciente] = clinicaDeConsulta($this);

    $adjunto = subir($this, $paciente, archivo('r.pdf', "%PDF-1.4\nhola\n%%EOF"))->assertCreated()->json('data');

    expect($adjunto['scan_status'])->toBe('pending');
    $this->getJson("/api/v1/documents/attachments/{$adjunto['id']}/download")->assertStatus(409);
});

it('se anula con motivo sin borrarse, y la recepción no accede', function (): void {
    [$clinica, $paciente] = clinicaDeConsulta($this);
    $adjunto = subir($this, $paciente, archivo('r.pdf', "%PDF-1.4\nhola\n%%EOF"))->assertCreated()->json('data');

    $this->postJson("/api/v1/documents/attachments/{$adjunto['id']}/void", ['reason' => 'Era de otro paciente'])->assertOk();
    $this->postJson("/api/v1/documents/attachments/{$adjunto['id']}/void", ['reason' => 'Otra vez aquí'])->assertStatus(409);
    expect($this->getJson("/api/v1/documents/attachments?patient_id={$paciente}")->json('data.0.void_reason'))->toBe('Era de otro paciente');

    $this->actingAs($clinica['recepcion']);
    $this->getJson("/api/v1/documents/attachments?patient_id={$paciente}")->assertForbidden();
});
