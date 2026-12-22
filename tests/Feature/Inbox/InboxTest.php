<?php

use App\Core\Tasks\Alert;
use App\Core\Tasks\Alerts;
use App\Core\Tasks\AlertSeverity;
use App\Core\Tasks\Assignee;
use App\Core\Tasks\Task;
use App\Core\Tasks\TaskPriority;
use App\Core\Tasks\Tasks;
use App\Core\Tasks\TaskStatus;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Auth\Domain\PermissionCatalog;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use App\Modules\Organization\Models\Branch;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Clínica con administración, una veterinaria y recepción. */
function clinicaConBandeja(string $ruc = '20123456786', string $prefijo = 'alfa'): array
{
    $clinica = app(OnboardOrganization::class)->handle([
        'legal_name' => "Clínica {$prefijo} S.A.C.", 'ruc' => $ruc,
        'branch_name' => 'Sede principal', 'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador', 'admin_email' => "admin@{$prefijo}.test", 'admin_password' => 'secreto-123',
    ]);
    $organizationId = $clinica['organization']->id;
    app(PermissionRegistrar::class)->setPermissionsTeamId($organizationId);

    $persona = function (string $email, string $rol) use ($organizationId): User {
        $user = User::query()->create([
            'name' => ucfirst($rol), 'email' => $email, 'password' => 'secreto-123',
            'status' => User::STATUS_ACTIVE, 'organization_id' => $organizationId,
        ]);
        $user->assignRole($rol);

        return $user;
    };

    return [...$clinica, 'vet' => $persona("vet@{$prefijo}.test", 'veterinarian'), 'recepcion' => $persona("recepcion@{$prefijo}.test", 'receptionist')];
}

/**
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function enClinica(array $clinica, Closure $callback): mixed
{
    return app(TenantContext::class)->runAs($clinica['organization']->id, $callback);
}

function tarea(array $clinica, Assignee $para, string $titulo, array $extra = []): Task
{
    return enClinica($clinica, fn (): Task => app(Tasks::class)->open('demo.task', $titulo, $para, ...$extra));
}

function alerta(array $clinica, Assignee $para, string $titulo, array $extra = []): Alert
{
    return enClinica($clinica, fn (): Alert => app(Alerts::class)->raise('demo.alert', 'pruebas', $extra['severity'] ?? AlertSeverity::Warning, $titulo, $para, ...array_diff_key($extra, ['severity' => 1])));
}

// ───────────────────────── Ver la bandeja ─────────────────────────

it('cada persona ve sus tareas y las de su rol, y nada de otros roles ni de otra clínica', function (): void {
    $a = clinicaConBandeja();
    $b = clinicaConBandeja('20100070970', 'beta');
    tarea($a, Assignee::user($a['vet']->id), 'Revisar resultado de Max');
    tarea($a, Assignee::role('veterinarian'), 'Firmar consentimiento pendiente');
    tarea($a, Assignee::role('receptionist'), 'Confirmar citas de mañana');
    tarea($b, Assignee::role('veterinarian'), 'Tarea de otra clínica');

    $titulos = collect($this->actingAs($a['vet'])->getJson('/api/v1/inbox/tasks')->assertOk()->json('data'))->pluck('title');

    expect($titulos->all())->toEqualCanonicalizing(['Revisar resultado de Max', 'Firmar consentimiento pendiente']);
});

it('muestra lo de la sede activa más lo que es de toda la organización', function (): void {
    $a = clinicaConBandeja();
    $norte = enClinica($a, fn () => Branch::query()->create(['name' => 'Norte', 'code' => 'NORTE']));
    tarea($a, Assignee::user($a['admin']->id), 'De la sede principal', ['branchId' => $a['branch']->id]);
    tarea($a, Assignee::user($a['admin']->id), 'De la sede norte', ['branchId' => $norte->id]);
    tarea($a, Assignee::user($a['admin']->id), 'De toda la clínica');

    $titulos = collect($this->actingAs($a['admin'])->withHeader('X-Branch-Id', $norte->id)->getJson('/api/v1/inbox/tasks')->assertOk()->json('data'))->pluck('title');

    expect($titulos->all())->toEqualCanonicalizing(['De la sede norte', 'De toda la clínica']);
});

it('ordena urgentes y vencidas primero', function (): void {
    $a = clinicaConBandeja();
    $vet = Assignee::user($a['vet']->id);
    tarea($a, $vet, 'Normal sin fecha');
    tarea($a, $vet, 'Normal vencida', ['dueAt' => now()->subDay()]);
    tarea($a, $vet, 'Urgente', ['priority' => TaskPriority::Urgent]);
    tarea($a, $vet, 'Baja', ['priority' => TaskPriority::Low]);

    $data = $this->actingAs($a['vet'])->getJson('/api/v1/inbox/tasks')->assertOk()->json('data');

    expect(array_column($data, 'title'))->toBe(['Urgente', 'Normal vencida', 'Normal sin fecha', 'Baja'])
        ->and($data[1]['overdue'])->toBeTrue()
        ->and($data[2]['overdue'])->toBeFalse();
});

it('el resumen cuenta pendientes, vencidas y alertas sin confirmar', function (): void {
    $a = clinicaConBandeja();
    tarea($a, Assignee::user($a['vet']->id), 'Pendiente');
    tarea($a, Assignee::role('veterinarian'), 'Vencida', ['dueAt' => now()->subHour()]);
    alerta($a, Assignee::role('veterinarian'), 'Resultado crítico');
    alerta($a, Assignee::user($a['vet']->id), 'Solo informativa', ['severity' => AlertSeverity::Info, 'requiresAck' => false]);

    $this->actingAs($a['vet'])->getJson('/api/v1/inbox/summary')->assertOk()
        ->assertExactJson(['data' => ['pending_tasks' => 2, 'overdue_tasks' => 1, 'unacknowledged_alerts' => 1]]);
});

// ───────────────────────── Avanzar tareas ─────────────────────────

it('tomar y completar una tarea deja quién y cuándo, con una entrada por cambio en la bitácora', function (): void {
    $a = clinicaConBandeja();
    $task = tarea($a, Assignee::role('veterinarian'), 'Revisar placa');

    $this->actingAs($a['vet'])->postJson("/api/v1/inbox/tasks/{$task->id}/start", ['lock_version' => 0])->assertOk()->assertJsonPath('data.status', 'in_progress');
    $this->actingAs($a['vet'])->postJson("/api/v1/inbox/tasks/{$task->id}/complete", ['lock_version' => 1])->assertOk()
        ->assertJsonPath('data.status', 'done');

    $fresh = enClinica($a, fn () => Task::query()->findOrFail($task->id));
    expect($fresh->completed_by)->toBe($a['vet']->id)
        ->and($fresh->completed_at)->not->toBeNull();
    $acciones = DB::table('audit_logs')->where('auditable_id', $task->id)->orderBy('seq')->pluck('action')->all();
    expect($acciones)->toBe(['created', 'status.changed', 'status.changed']);

    // Cerrada ya no está entre las pendientes, sí entre las cerradas.
    expect($this->actingAs($a['vet'])->getJson('/api/v1/inbox/tasks')->json('data'))->toBe([]);
    expect($this->actingAs($a['vet'])->getJson('/api/v1/inbox/tasks?status=closed')->json('data.0.title'))->toBe('Revisar placa');
});

it('si otra persona del rol ya la tomó, responde 409 en lugar de pisarla', function (): void {
    $a = clinicaConBandeja();
    $otraVet = User::query()->create(['name' => 'Otra vet', 'email' => 'otra@alfa.test', 'password' => 'secreto-123', 'status' => User::STATUS_ACTIVE, 'organization_id' => $a['organization']->id]);
    $otraVet->assignRole('veterinarian');
    $task = tarea($a, Assignee::role('veterinarian'), 'Llamar al tutor de Luna');

    $this->actingAs($otraVet)->postJson("/api/v1/inbox/tasks/{$task->id}/start", ['lock_version' => 0])->assertOk();

    $this->actingAs($a['vet'])->postJson("/api/v1/inbox/tasks/{$task->id}/complete", ['lock_version' => 0])
        ->assertStatus(409)->assertJsonPath('code', 'stale_record');
});

it('no deja tocar tareas ajenas ni pasos imposibles', function (): void {
    $a = clinicaConBandeja();
    $deRecepcion = tarea($a, Assignee::role('receptionist'), 'Confirmar citas');
    $mia = tarea($a, Assignee::user($a['vet']->id), 'Mía');
    $this->actingAs($a['vet'])->postJson("/api/v1/inbox/tasks/{$mia->id}/complete", ['lock_version' => 0])->assertOk();

    $this->actingAs($a['vet'])->postJson("/api/v1/inbox/tasks/{$deRecepcion->id}/complete", ['lock_version' => 0])->assertNotFound();
    $this->actingAs($a['vet'])->postJson("/api/v1/inbox/tasks/{$mia->id}/start", ['lock_version' => 1])
        ->assertStatus(409)->assertJsonPath('code', 'invalid_transition');
    $this->actingAs($a['vet'])->postJson("/api/v1/inbox/tasks/{$mia->id}/start", [])->assertUnprocessable()->assertJsonValidationErrors('lock_version');
});

it('cancelar exige el motivo y lo guarda en la bitácora', function (): void {
    $a = clinicaConBandeja();
    $task = tarea($a, Assignee::user($a['vet']->id), 'Control de herida');

    $this->actingAs($a['vet'])->postJson("/api/v1/inbox/tasks/{$task->id}/cancel", ['lock_version' => 0])->assertUnprocessable()->assertJsonValidationErrors('note');
    $this->actingAs($a['vet'])->postJson("/api/v1/inbox/tasks/{$task->id}/cancel", ['lock_version' => 0, 'note' => 'El paciente fue derivado'])
        ->assertOk()->assertJsonPath('data.status', 'cancelled');

    expect(DB::table('audit_logs')->where('auditable_id', $task->id)->where('action', 'status.changed')->value('reason'))->toBe('El paciente fue derivado');
});

it('con una clave no duplica la tarea pendiente, y la resuelve cuando el motivo desaparece', function (): void {
    $a = clinicaConBandeja();
    $tasks = app(Tasks::class);
    $vet = Assignee::user($a['vet']->id);

    enClinica($a, function () use ($tasks, $vet): void {
        $first = $tasks->open('credential.expiring', 'Renovar colegiatura', $vet, dedupeKey: 'credential:1:expiring');
        $again = $tasks->open('credential.expiring', 'Renovar colegiatura', $vet, dedupeKey: 'credential:1:expiring');
        expect($again->id)->toBe($first->id);

        $tasks->resolveByKey('credential:1:expiring');
        expect(Task::query()->findOrFail($first->id)->status)->toBe(TaskStatus::Done);

        $next = $tasks->open('credential.expiring', 'Renovar colegiatura', $vet, dedupeKey: 'credential:1:expiring');
        expect($next->id)->not->toBe($first->id);
    });
});

// ───────────────────────── Alertas ─────────────────────────

it('una alerta de rol la confirma una persona y queda registrado quién', function (): void {
    $a = clinicaConBandeja();
    $alert = alerta($a, Assignee::role('veterinarian'), 'Resultado crítico de Rocky', ['severity' => AlertSeverity::Critical]);

    $lista = $this->actingAs($a['vet'])->getJson('/api/v1/inbox/alerts')->assertOk()->json('data');
    expect($lista[0])->toMatchArray(['title' => 'Resultado crítico de Rocky', 'severity' => 'critical', 'acknowledged' => false]);

    $this->actingAs($a['vet'])->postJson("/api/v1/inbox/alerts/{$alert->id}/acknowledge")->assertOk()->assertJsonPath('data.acknowledged', true);
    $this->actingAs($a['vet'])->postJson("/api/v1/inbox/alerts/{$alert->id}/acknowledge")->assertOk();

    $fresh = enClinica($a, fn () => Alert::query()->findOrFail($alert->id));
    expect($fresh->acknowledged_by)->toBe($a['vet']->id)
        ->and(DB::table('audit_logs')->where('auditable_id', $alert->id)->where('action', 'alert.acknowledged')->count())->toBe(1);
    $this->actingAs($a['vet'])->getJson('/api/v1/inbox/summary')->assertJsonPath('data.unacknowledged_alerts', 0);
});

it('no se confirma una alerta ajena, y las vencidas no se muestran', function (): void {
    $a = clinicaConBandeja();
    $deRecepcion = alerta($a, Assignee::role('receptionist'), 'Para recepción');
    alerta($a, Assignee::user($a['vet']->id), 'Ya vencida', ['expiresAt' => now()->subMinute()]);

    $this->actingAs($a['vet'])->postJson("/api/v1/inbox/alerts/{$deRecepcion->id}/acknowledge")->assertNotFound();
    expect($this->actingAs($a['vet'])->getJson('/api/v1/inbox/alerts')->json('data'))->toBe([]);
});

it('con una clave no repite una alerta sin confirmar', function (): void {
    $a = clinicaConBandeja();
    $vet = Assignee::user($a['vet']->id);

    $first = alerta($a, $vet, 'Stock bajo de vacuna', ['dedupeKey' => 'stock:vac:low']);
    $again = alerta($a, $vet, 'Stock bajo de vacuna', ['dedupeKey' => 'stock:vac:low']);

    expect($again->id)->toBe($first->id);
});

// ───────────────────────── Acceso ─────────────────────────

it('todos los roles base tienen bandeja y la ruta exige sesión', function (): void {
    foreach (PermissionCatalog::roleNames() as $role) {
        expect(PermissionCatalog::permissionsFor($role))->toContain(PermissionCatalog::INBOX);
    }

    $this->getJson('/api/v1/inbox/tasks')->assertUnauthorized();
});

it('sin el permiso de bandeja responde 403', function (): void {
    $a = clinicaConBandeja();
    $sinRol = User::query()->create(['name' => 'Sin rol', 'email' => 'sinrol@alfa.test', 'password' => 'secreto-123', 'status' => User::STATUS_ACTIVE, 'organization_id' => $a['organization']->id]);

    $this->actingAs($sinRol)->getJson('/api/v1/inbox/tasks')->assertForbidden();
});
