<?php

use App\Core\Catalogs\Catalogs;
use App\Core\Support\SupportAccess;
use App\Core\Tasks\Alerts;
use App\Core\Tasks\AlertSeverity;
use App\Core\Tasks\Assignee;
use App\Core\Tasks\Tasks;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Admission\Models\Admission;
use App\Modules\Admission\Models\VitalSign;
use App\Modules\Clients\Application\Actions\SaveClient;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Merging\Models\MergeLog;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Holiday;
use App\Modules\Organization\Models\Resource;
use App\Modules\Patients\Application\Actions\SavePatient;
use App\Modules\Patients\Application\Actions\SavePatientAlert;
use App\Modules\Patients\Application\Actions\SavePatientBackground;
use App\Modules\Privacy\Application\Actions\SavePrivacyRequest;
use App\Modules\Scheduling\Models\Appointment;
use App\Modules\Scheduling\Models\AppointmentService;
use App\Modules\Scheduling\Models\ResourceBlock;
use App\Modules\Scheduling\Models\WaitingListEntry;
use App\Modules\Staff\Application\Actions\ManageCredentials;
use App\Modules\Staff\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/*
 * C01: una clínica nunca ve ni toca los datos de otra, en NINGÚN endpoint de /api/v1.
 *
 * La prueba tiene cuatro partes y un guardián:
 *  1. Endpoints con identificadores de la otra clínica: deben responder como si no existieran.
 *  2. Listados: la respuesta no contiene nada de la otra clínica.
 *  3. Escrituras sobre la propia clínica: no cambian ni una fila de la otra.
 *  4. Guardián: cada ruta de /api/v1 debe estar en alguna de las tablas de abajo, o declarada exenta con su razón.
 *     Si agregas un endpoint y no lo cubres aquí, esta prueba falla.
 */

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Crea la clínica alfa (la que actúa) y la clínica zeta (la ajena, con datos de todo tipo). */
function dosClinicas(): array
{
    $crear = fn (string $ruc, string $prefijo): array => app(OnboardOrganization::class)->handle([
        'legal_name' => "Clínica {$prefijo} S.A.C.", 'ruc' => $ruc,
        'branch_name' => "Sede {$prefijo}", 'branch_code' => strtoupper($prefijo),
        'admin_name' => "Administrador {$prefijo}", 'admin_email' => "admin@{$prefijo}.test", 'admin_password' => 'secreto-123',
    ]);
    $alfa = $crear('20123456786', 'alfa');
    $zeta = $crear('20987654321', 'zeta');
    $orgZeta = $zeta['organization']->id;

    app(PermissionRegistrar::class)->setPermissionsTeamId($orgZeta);
    $vetZeta = User::query()->create([
        'name' => 'Veterinaria Zeta', 'email' => 'vet@zeta.test', 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'organization_id' => $orgZeta,
    ]);
    $vetZeta->assignRole('veterinarian');

    $soporte = User::query()->create(['name' => 'Soporte', 'email' => 'soporte@vms.test', 'password' => 'secreto-123']);
    $soporte->forceFill(['is_platform_admin' => true])->save();

    $dentroDeZeta = fn (Closure $callback): mixed => app(TenantContext::class)->runAs($orgZeta, $callback);
    $area = $dentroDeZeta(fn (): Area => Area::query()->create(['branch_id' => $zeta['branch']->id, 'name' => 'Zona Zeta', 'code' => 'ZZ', 'kind' => 'consultation']));
    $recurso = $dentroDeZeta(fn (): Resource => Resource::query()->create([
        'branch_id' => $zeta['branch']->id, 'name' => 'Sala Zeta', 'code' => 'ZR', 'type' => 'consulting_room', 'capacity' => 1, 'is_exclusive' => true,
    ]));
    $feriado = $dentroDeZeta(fn (): Holiday => Holiday::query()->create(['date' => '2026-12-30', 'name' => 'Feriado Zeta']));
    $ficha = $dentroDeZeta(fn (): Staff => Staff::query()->create(['full_name' => 'Persona Zeta', 'document_type' => 'dni', 'document_number' => '70000001']));
    $credencial = $dentroDeZeta(fn () => app(ManageCredentials::class)->add($ficha, 'ZETA-1', '2027-12-31'));
    $cliente = $dentroDeZeta(fn () => app(SaveClient::class)->create(['kind' => 'person', 'full_name' => 'Cliente Zeta', 'document_type' => 'dni', 'document_number' => '70000009', 'contacts' => [['type' => 'phone', 'value' => '955000111']]], true));
    $paciente = $dentroDeZeta(fn () => app(SavePatient::class)->create(['name' => 'Paciente Zeta', 'species' => 'dog', 'microchip' => '900000000000099', 'owners' => [['client_id' => $cliente->id]]]));
    $antecedente = $dentroDeZeta(fn () => app(SavePatientBackground::class)->addHistory($paciente, ['kind' => 'medical', 'title' => 'Antecedente Zeta', 'source' => 'owner'], false));
    $alergia = $dentroDeZeta(fn () => app(SavePatientBackground::class)->addAllergy($paciente, ['category' => 'drug', 'substance' => 'Alergia Zeta', 'severity' => 'mild', 'source' => 'owner'], false));
    $aviso = $dentroDeZeta(fn () => app(SavePatientAlert::class)->add($paciente, ['kind' => 'handling_risk', 'severity' => 'warning', 'title' => 'Aviso Zeta']));
    $servicio = $dentroDeZeta(fn (): AppointmentService => AppointmentService::query()->create(['name' => 'Servicio Zeta', 'duration_minutes' => 20, 'buffer_minutes' => 0, 'is_active' => true]));
    $cita = app(TenantContext::class)->runAs($orgZeta, function () use ($zeta, $paciente, $cliente, $servicio): Appointment {
        $cita = new Appointment([
            'code' => 'CIT-ZETA-1', 'patient_id' => $paciente->id, 'client_id' => $cliente->id, 'service_id' => $servicio->id,
            'starts_at' => '2027-02-03 15:00:00', 'ends_at' => '2027-02-03 15:20:00', 'blocks_until' => '2027-02-03 15:20:00',
            'status' => 'pending', 'visit_reason' => 'Cita Zeta',
        ]);
        $cita->branch_id = $zeta['branch']->id;
        $cita->save();

        return $cita;
    }, $zeta['branch']->id);
    $admision = app(TenantContext::class)->runAs($orgZeta, function () use ($zeta, $paciente, $cliente): Admission {
        $admision = new Admission(['code' => 'ADM-ZETA-1', 'patient_id' => $paciente->id, 'client_id' => $cliente->id, 'status' => 'waiting', 'priority' => 'priority', 'visit_reason' => 'Admision Zeta', 'Consulta Zeta', 'CON-ZETA-1', 'Fusion Zeta', 'Fusionado Zeta', 'arrived_at' => now()]);
        $admision->branch_id = $zeta['branch']->id;
        $admision->save();
        VitalSign::query()->create(['patient_id' => $paciente->id, 'admission_id' => $admision->id, 'measured_at' => now(), 'heart_rate' => 99]);

        return $admision;
    }, $zeta['branch']->id);
    $espera = app(TenantContext::class)->runAs($orgZeta, function () use ($zeta, $paciente, $cliente, $servicio): WaitingListEntry {
        $entrada = new WaitingListEntry(['patient_id' => $paciente->id, 'client_id' => $cliente->id, 'service_id' => $servicio->id, 'preferred_from' => '2027-02-03', 'notes' => 'Espera Zeta', 'status' => 'waiting']);
        $entrada->branch_id = $zeta['branch']->id;
        $entrada->save();

        return $entrada;
    });
    $privacidad = $dentroDeZeta(fn () => app(SavePrivacyRequest::class)->create(['client_id' => $cliente->id, 'type' => 'access', 'channel' => 'in_person', 'received_on' => now('America/Lima')->toDateString(), 'detail' => 'Solicitud Zeta de acceso', 'identity_check' => 'document_seen'], null));
    $consulta = app(TenantContext::class)->runAs($orgZeta, function () use ($zeta, $paciente, $cliente, $ficha): Encounter {
        $consulta = new Encounter([
            'code' => 'CON-ZETA-1', 'patient_id' => $paciente->id, 'client_id' => $cliente->id, 'staff_id' => $ficha->id, 'kind' => 'general', 'status' => 'draft',
            'occurred_at' => now(), 'recorded_at' => now(), 'reason' => 'Consulta Zeta',
        ]);
        $consulta->branch_id = $zeta['branch']->id;
        $consulta->save();

        return $consulta;
    }, $zeta['branch']->id);
    $bloqueo = $dentroDeZeta(function () use ($zeta, $recurso): ResourceBlock {
        $bloqueo = new ResourceBlock(['resource_id' => $recurso->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'reason' => 'Bloqueo Zeta', 'status' => 'active']);
        $bloqueo->branch_id = $zeta['branch']->id;
        $bloqueo->save();

        return $bloqueo;
    });
    $fusion = $dentroDeZeta(fn () => MergeLog::query()->create([
        'entity' => 'client', 'survivor_id' => $cliente->id, 'merged_id' => (string) Str::ulid(), 'reason' => 'Fusion Zeta',
        'moved_json' => ['moved' => [], 'adjusted' => []], 'removed_json' => [], 'merged_snapshot_json' => ['status' => 'active', 'full_name' => 'Fusionado Zeta'],
    ]));
    $tarea = $dentroDeZeta(fn () => app(Tasks::class)->open('demo.task', 'Tarea Zeta', Assignee::role('clinic_admin')));
    $alerta = $dentroDeZeta(fn () => app(Alerts::class)->raise('demo.alert', 'pruebas', AlertSeverity::Warning, 'Alerta Zeta', Assignee::role('clinic_admin')));
    $dentroDeZeta(fn () => app(Catalogs::class)->create('species', ['code' => 'zeta_especie', 'name' => 'Especie Zeta']));
    $acceso = app(SupportAccess::class)->grant($soporte, $orgZeta, 'Ticket 4821: la clínica no puede cerrar la caja.');
    $sesion = (string) Str::ulid();
    DB::table('user_sessions')->insert([
        'id' => $sesion, 'user_id' => $zeta['admin']->id, 'session_hash' => hash('sha256', 'zeta'), 'session_token' => 'zeta',
        'created_at' => now(), 'last_seen_at' => now(),
    ]);

    return [
        'alfa' => $alfa,
        'zeta' => $zeta,
        // Todo lo que identifica a zeta: ninguna respuesta a alfa puede contener alguno de estos textos.
        'ids' => [
            'org' => $orgZeta, 'branch' => $zeta['branch']->id, 'admin' => $zeta['admin']->id, 'user' => $vetZeta->id,
            'area' => $area->id, 'resource' => $recurso->id, 'holiday' => $feriado->id, 'staff' => $ficha->id,
            'credential' => $credencial->id, 'client' => $cliente->id, 'privacyRequest' => $privacidad->id, 'patient' => $paciente->id, 'history' => $antecedente->id, 'patient_alert' => $aviso->id, 'service' => $servicio->id, 'appointment' => $cita->id, 'waiting' => $espera->id, 'block' => $bloqueo->id, 'admission' => $admision->id, 'encounter' => $consulta->id, 'merge' => $fusion->id, 'allergy' => $alergia->id, 'task' => $tarea->id, 'alert' => $alerta->id, 'grant' => $acceso->id, 'session' => $sesion,
        ],
        'marcas' => ['Zona Zeta', 'Sala Zeta', 'Feriado Zeta', 'Persona Zeta', 'Cliente Zeta', '70000009', '955000111', 'Paciente Zeta', 'Antecedente Zeta', 'Alergia Zeta', 'Aviso Zeta', 'Servicio Zeta', 'Cita Zeta', 'CIT-ZETA-1', 'Admision Zeta', 'Fusion Zeta', 'Fusionado Zeta', 'ADM-ZETA-1', '900000000000099', 'ZETA-1', 'Tarea Zeta', 'Solicitud Zeta', 'Alerta Zeta', 'Especie Zeta', 'zeta_especie', 'vet@zeta.test', 'admin@zeta.test', 'Veterinaria Zeta', 'Sede zeta', 'Clínica zeta'],
    ];
}

/** Mismo formato que `route:list`: "MÉTODO ruta/{param}" sin el prefijo /api/v1. */
function rutasDeLaApi(): array
{
    $rutas = [];
    foreach (Route::getRoutes()->getRoutes() as $ruta) {
        if (! str_starts_with($ruta->uri(), 'api/v1/')) {
            continue;
        }
        foreach (array_diff($ruta->methods(), ['HEAD']) as $metodo) {
            $rutas[] = $metodo.' '.substr($ruta->uri(), strlen('api/v1/'));
        }
    }
    sort($rutas);

    return $rutas;
}

/**
 * 1. Endpoints que reciben un identificador de la otra clínica. Cada fila: [método, URL, cuerpo, estados aceptables].
 *
 * @param  array<string, string>  $z  identificadores de la clínica ajena (vacío para el guardián)
 * @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: list<int>}>
 */
function filasAjenas(array $z = []): array
{
    $id = fn (string $clave): string => $z[$clave] ?? 'X';
    $areaNueva = ['name' => 'Intrusa', 'code' => 'INT', 'kind' => 'consultation'];
    $recursoNuevo = ['name' => 'Intruso', 'code' => 'INT', 'type' => 'consulting_room', 'capacity' => 1, 'is_exclusive' => true];

    return [
        'PUT branches/{branch}' => ['PUT', "branches/{$id('branch')}", ['name' => 'Hackeada', 'lock_version' => 0], [404]],
        'PUT areas/{area}' => ['PUT', "areas/{$id('area')}", ['name' => 'Hackeada', 'lock_version' => 0], [404]],
        'PUT resources/{resource}' => ['PUT', "resources/{$id('resource')}", ['name' => 'Hackeado', 'lock_version' => 0], [404]],
        'GET branches/{branch}/areas' => ['GET', "branches/{$id('branch')}/areas", [], [404]],
        'POST branches/{branch}/areas' => ['POST', "branches/{$id('branch')}/areas", $areaNueva, [404]],
        'GET branches/{branch}/resources' => ['GET', "branches/{$id('branch')}/resources", [], [404]],
        'POST branches/{branch}/resources' => ['POST', "branches/{$id('branch')}/resources", $recursoNuevo, [404]],
        'GET branches/{branch}/hours' => ['GET', "branches/{$id('branch')}/hours", [], [404]],
        'PUT branches/{branch}/hours' => ['PUT', "branches/{$id('branch')}/hours", ['ranges' => []], [404]],
        'GET branches/{branch}/calendar' => ['GET', "branches/{$id('branch')}/calendar?date=2026-12-24", [], [404]],
        'DELETE holidays/{holiday}' => ['DELETE', "holidays/{$id('holiday')}", [], [404]],
        'GET privacy-requests/{privacyRequest}' => ['GET', "privacy-requests/{$id('privacyRequest')}", [], [404]],
        'POST privacy-requests' => ['POST', 'privacy-requests', ['client_id' => $id('client'), 'type' => 'access', 'channel' => 'in_person', 'received_on' => '2027-01-04', 'detail' => 'Quiere saber qué datos tenemos', 'identity_check' => 'document_seen'], [422]],
        'POST privacy-requests/{privacyRequest}/status' => ['POST', "privacy-requests/{$id('privacyRequest')}/status", ['to' => 'in_review', 'lock_version' => 0], [404]],
        'GET clients/{client}/history' => ['GET', "clients/{$id('client')}/history", [], [404]],
        'GET clients/{client}' => ['GET', "clients/{$id('client')}", [], [404]],
        'PUT clients/{client}' => ['PUT', "clients/{$id('client')}", ['full_name' => 'Hackeado Zeta', 'lock_version' => 0], [404]],
        'POST clients/{client}/merge' => ['POST', "clients/{$id('client')}/merge", ['source_id' => str_repeat('0', 26), 'reason' => 'Prueba de aislamiento'], [404]],
        'POST patients/{patient}/merge' => ['POST', "patients/{$id('patient')}/merge", ['source_id' => str_repeat('0', 26), 'reason' => 'Prueba de aislamiento'], [404]],
        'POST merges/{merge}/undo' => ['POST', "merges/{$id('merge')}/undo", [], [404]],
        'GET patients/{patient}' => ['GET', "patients/{$id('patient')}", [], [404]],
        'PUT patients/{patient}' => ['PUT', "patients/{$id('patient')}", ['name' => 'Hackeado Zeta', 'lock_version' => 0], [404]],
        'POST patients/{patient}/weights' => ['POST', "patients/{$id('patient')}/weights", ['weight_kg' => 10], [404]],
        'POST patients/{patient}/death' => ['POST', "patients/{$id('patient')}/death", ['lock_version' => 0, 'deceased_at' => '2026-12-01', 'death_type' => 'natural'], [404]],
        // Alertas manuales: recepción no las administra (403); aun con permiso, la ajena responde 404 (ver PatientAlertsTest).
        'POST patients/{patient}/verifications' => ['POST', "patients/{$id('patient')}/verifications", ['client_id' => $id('client'), 'scope' => 'receive_info', 'channel' => 'phone', 'method' => 'document_and_pet'], [404]],
        'GET patients/{patient}/verifications' => ['GET', "patients/{$id('patient')}/verifications", [], [404]],
        'POST patients/{patient}/guardians' => ['POST', "patients/{$id('patient')}/guardians", ['client_id' => $id('client'), 'relationship' => 'family', 'can_pick_up' => true, 'evidence' => 'Prueba de aislamiento'], [404]],
        'PUT patients/{patient}/guardians/{client}' => ['PUT', "patients/{$id('patient')}/guardians/{$id('client')}", ['relationship' => 'family', 'can_pick_up' => true, 'evidence' => 'Prueba de aislamiento'], [404]],
        'POST patients/{patient}/guardians/{client}/end' => ['POST', "patients/{$id('patient')}/guardians/{$id('client')}/end", [], [404]],
        'GET scheduling/appointments/{appointment}' => ['GET', "scheduling/appointments/{$id('appointment')}", [], [404]],
        'POST scheduling/appointments/{appointment}/transition' => ['POST', "scheduling/appointments/{$id('appointment')}/transition", ['to' => 'confirmed', 'lock_version' => 0], [404]],
        'POST scheduling/appointments/{appointment}/reschedule' => ['POST', "scheduling/appointments/{$id('appointment')}/reschedule", ['date' => '2027-03-03', 'start_time' => '09:00', 'reason_code' => 'client_request', 'lock_version' => 0], [404]],
        'POST scheduling/waiting-list' => ['POST', 'scheduling/waiting-list', ['patient_id' => $id('patient'), 'service_id' => $id('service'), 'preferred_from' => '2027-03-03'], [422]],
        'POST scheduling/waiting-list/{entry}/book' => ['POST', "scheduling/waiting-list/{$id('waiting')}/book", ['date' => '2027-03-03', 'start_time' => '09:00', 'lock_version' => 0], [404]],
        'POST scheduling/resource-blocks' => ['POST', 'scheduling/resource-blocks', ['resource_id' => $id('resource'), 'starts_on' => '2027-03-03', 'starts_time' => '09:00', 'ends_on' => '2027-03-03', 'ends_time' => '12:00', 'reason' => 'Intento ajeno'], [403, 422]],
        'POST scheduling/resource-blocks/{block}/remove' => ['POST', "scheduling/resource-blocks/{$id('block')}/remove", ['lock_version' => 0], [403, 404]],
        'POST scheduling/waiting-list/{entry}/cancel' => ['POST', "scheduling/waiting-list/{$id('waiting')}/cancel", ['lock_version' => 0], [404]],
        'GET scheduling/appointments/{appointment}/freed-slot' => ['GET', "scheduling/appointments/{$id('appointment')}/freed-slot", [], [404]],
        'POST scheduling/appointments/{appointment}/series/cancel' => ['POST', "scheduling/appointments/{$id('appointment')}/series/cancel", ['reason_code' => 'client_request', 'lock_version' => 0], [404]],
        'POST scheduling/appointments/{appointment}/series/reschedule' => ['POST', "scheduling/appointments/{$id('appointment')}/series/reschedule", ['date' => '2027-03-03', 'start_time' => '09:00', 'reason_code' => 'client_request', 'lock_version' => 0], [404]],
        'GET scheduling/appointments/{appointment}/reminders' => ['GET', "scheduling/appointments/{$id('appointment')}/reminders", [], [404]],
        'POST scheduling/appointments/{appointment}/reminders' => ['POST', "scheduling/appointments/{$id('appointment')}/reminders", [], [404]],
        'GET clinical/encounters/{encounter}' => ['GET', "clinical/encounters/{$id('encounter')}", [], [403, 404]],
        'PATCH clinical/encounters/{encounter}' => ['PATCH', "clinical/encounters/{$id('encounter')}", ['lock_version' => 0, 'reason' => 'Intento'], [403, 404]],
        'POST clinical/encounters/{encounter}/all-normal' => ['POST', "clinical/encounters/{$id('encounter')}/all-normal", ['lock_version' => 0], [403, 404]],
        'POST clinical/encounters/{encounter}/close' => ['POST', "clinical/encounters/{$id('encounter')}/close", ['lock_version' => 0, 'closing_summary' => 'Resumen de la atención'], [403, 404]],
        'POST clinical/encounters/{encounter}/addenda' => ['POST', "clinical/encounters/{$id('encounter')}/addenda", ['reason' => 'Un motivo válido', 'body' => 'Un texto suficientemente largo.'], [403, 404]],
        'POST clinical/encounters' => ['POST', 'clinical/encounters', ['admission_id' => $id('admission')], [403, 404, 422]],
        'POST clinical/encounters/{encounter}/vitals' => ['POST', "clinical/encounters/{$id('encounter')}/vitals", ['heart_rate' => 100], [403, 404]],
        'POST clinical/encounters/{encounter}/diagnoses' => ['POST', "clinical/encounters/{$id('encounter')}/diagnoses", ['diagnosis_id' => $id('encounter'), 'type' => 'presumptive'], [403, 404]],
        'PATCH clinical/encounters/{encounter}/diagnoses/{row}' => ['PATCH', "clinical/encounters/{$id('encounter')}/diagnoses/{$id('encounter')}", ['type' => 'presumptive'], [403, 404]],
        'DELETE clinical/encounters/{encounter}/diagnoses/{row}' => ['DELETE', "clinical/encounters/{$id('encounter')}/diagnoses/{$id('encounter')}", [], [403, 404]],
        'POST clinical/patients/{patient}/history/export' => ['POST', "clinical/patients/{$id('patient')}/history/export", ['reason' => 'Revisión de la historia'], [403, 404]],
        'GET clinical/patients/{patient}/history' => ['GET', "clinical/patients/{$id('patient')}/history", [], [403, 404]],
        'GET clinical/patients/{patient}/problems' => ['GET', "clinical/patients/{$id('patient')}/problems", [], [403, 404]],
        'POST clinical/problems/{problem}/resolve' => ['POST', "clinical/problems/{$id('encounter')}/resolve", [], [403, 404]],
        'POST clinical/problems/{problem}/reopen' => ['POST', "clinical/problems/{$id('encounter')}/reopen", [], [403, 404]],
        'PATCH clinical/diagnoses/{diagnosis}' => ['PATCH', "clinical/diagnoses/{$id('encounter')}", ['is_active' => false], [403, 404]],
        'GET documents/attachments' => ['GET', "documents/attachments?patient_id={$id('patient')}", [], [403, 404]],
        'POST documents/attachments' => ['POST', 'documents/attachments', ['patient_id' => $id('patient'), 'category' => 'photo'], [403, 404]],
        'GET documents/attachments/{attachment}/download' => ['GET', "documents/attachments/{$id('encounter')}/download", [], [403, 404]],
        'POST documents/attachments/{attachment}/void' => ['POST', "documents/attachments/{$id('encounter')}/void", ['reason' => 'Un motivo válido'], [403, 404]],
        'POST clinical/encounters/{encounter}/copy-previous' => ['POST', "clinical/encounters/{$id('encounter')}/copy-previous", ['lock_version' => 0], [403, 404]],
        'DELETE clinical/templates/{template}' => ['DELETE', "clinical/templates/{$id('encounter')}", [], [403, 404]],
        'GET documents/records' => ['GET', "documents/records?patient_id={$id('patient')}", [], [404]],
        'POST documents/records' => ['POST', 'documents/records', ['patient_id' => $id('patient'), 'template_id' => str_repeat('0', 26)], [404]],
        'PUT documents/templates/{template}/branches/{branch}' => ['PUT', "documents/templates/{$id('encounter')}/branches/{$id('branch')}", ['body' => 'Texto'], [403, 404]],
        'DELETE documents/templates/{template}/branches/{branch}' => ['DELETE', "documents/templates/{$id('encounter')}/branches/{$id('branch')}", [], [403, 404]],
        'PATCH documents/templates/{template}' => ['PATCH', "documents/templates/{$id('encounter')}", ['is_active' => false], [403, 404]],
        'GET documents/records/{document}' => ['GET', "documents/records/{$id('encounter')}", [], [403, 404]],
        'GET preventive/patients/{patient}' => ['GET', "preventive/patients/{$id('patient')}", [], [403, 404]],
        'GET preventive/patients/{patient}/card' => ['GET', "preventive/patients/{$id('patient')}/card", [], [403, 404]],
        'PATCH preventive/products/{product}' => ['PATCH', "preventive/products/{$id('encounter')}", ['name' => 'Ajeno'], [403, 404]],
        'PATCH preventive/protocols/{protocol}' => ['PATCH', "preventive/protocols/{$id('encounter')}", ['name' => 'Ajeno'], [403, 404]],
        'POST preventive/applications/{application}/void' => ['POST', "preventive/applications/{$id('encounter')}/void", ['reason' => 'Intento ajeno'], [403, 404]],
        'POST preventive/applications/{application}/reactions' => ['POST', "preventive/applications/{$id('encounter')}/reactions", [], [403, 404]],
        'POST preventive/schedules/{schedule}/confirm' => ['POST', "preventive/schedules/{$id('encounter')}/confirm", ['due_on' => '2030-01-01'], [403, 404]],
        'POST preventive/schedules/{schedule}/cancel' => ['POST', "preventive/schedules/{$id('encounter')}/cancel", ['reason' => 'Intento ajeno'], [403, 404]],
        'GET follow-ups/{followUp}' => ['GET', "follow-ups/{$id('encounter')}", [], [403, 404]],
        'POST imports/{batch}/revert' => ['POST', "imports/{$id('encounter')}/revert", [], [403, 404]],
        'POST follow-ups/{followUp}/message' => ['POST', "follow-ups/{$id('encounter')}/message", ['message' => 'Mensaje ajeno de prueba'], [403, 404]],
        'POST follow-ups/{followUp}/events' => ['POST', "follow-ups/{$id('encounter')}/events", ['kind' => 'note', 'note' => 'Ajeno'], [403, 404]],
        'POST follow-ups/{followUp}/reschedule' => ['POST', "follow-ups/{$id('encounter')}/reschedule", ['due_on' => '2030-01-01', 'reason' => 'Intento ajeno'], [403, 404]],
        'POST follow-ups/{followUp}/close' => ['POST', "follow-ups/{$id('encounter')}/close", ['result' => 'cancelled', 'note' => 'Intento ajeno'], [403, 404]],
        'GET documents/records/{document}/pdf' => ['GET', "documents/records/{$id('encounter')}/pdf", [], [403, 404]],
        'PATCH documents/records/{document}' => ['PATCH', "documents/records/{$id('encounter')}", ['body' => 'Intruso', 'lock_version' => 0], [403, 404]],
        'DELETE documents/records/{document}' => ['DELETE', "documents/records/{$id('encounter')}", [], [403, 404]],
        'POST documents/records/{document}/issue' => ['POST', "documents/records/{$id('encounter')}/issue", ['lock_version' => 0], [403, 404]],
        'POST documents/records/{document}/sign' => ['POST', "documents/records/{$id('encounter')}/sign", ['client_id' => $id('encounter'), 'image' => 'data:image/png;base64,AAAA'], [403, 404]],
        'POST documents/records/{document}/void' => ['POST', "documents/records/{$id('encounter')}/void", ['reason' => 'Un motivo válido'], [403, 404]],
        'POST documents/records/{document}/replace' => ['POST', "documents/records/{$id('encounter')}/replace", [], [403, 404]],
        'GET pharmacy/treatment-plans' => ['GET', "pharmacy/treatment-plans?patient_id={$id('patient')}", [], [403, 404]],
        'POST pharmacy/treatment-plans' => ['POST', 'pharmacy/treatment-plans', ['patient_id' => $id('patient'), 'title' => 'Plan ajeno', 'starts_on' => '2026-01-01'], [403, 404]],
        'PATCH pharmacy/treatment-plans/{plan}' => ['PATCH', "pharmacy/treatment-plans/{$id('encounter')}", ['title' => 'Otro nombre', 'starts_on' => '2026-01-01', 'lock_version' => 0], [403, 404]],
        'POST pharmacy/treatment-plans/{plan}/status' => ['POST', "pharmacy/treatment-plans/{$id('encounter')}/status", ['status' => 'finished', 'lock_version' => 0], [403, 404]],
        'POST pharmacy/treatment-plans/{plan}/follow-ups' => ['POST', "pharmacy/treatment-plans/{$id('encounter')}/follow-ups", ['note' => 'Va mejorando'], [403, 404]],
        'GET pharmacy/reactions' => ['GET', "pharmacy/reactions?patient_id={$id('patient')}", [], [403, 404]],
        'POST pharmacy/reactions' => ['POST', 'pharmacy/reactions', ['patient_id' => $id('patient'), 'medication_id' => $id('encounter'), 'severity' => 'mild', 'description' => 'Vómitos tras la toma', 'occurred_on' => '2026-01-01'], [403, 404]],
        'POST pharmacy/reactions/{reaction}/void' => ['POST', "pharmacy/reactions/{$id('encounter')}/void", ['reason' => 'Registro equivocado'], [403, 404]],
        'GET pharmacy/dose-context' => ['GET', "pharmacy/dose-context?patient_id={$id('patient')}", [], [403, 404]],
        'PATCH clinical/forms/{form}' => ['PATCH', "clinical/forms/{$id('encounter')}", ['name' => 'Ajeno', 'species' => [], 'kinds' => [], 'fields' => [['label' => 'Dato', 'type' => 'text']]], [403, 404]],
        'PATCH pharmacy/contraindications/{contraindication}' => ['PATCH', "pharmacy/contraindications/{$id('encounter')}", ['active_ingredient' => 'Meloxicam', 'condition' => 'Insuficiencia renal'], [403, 404]],
        'DELETE pharmacy/contraindications/{contraindication}' => ['DELETE', "pharmacy/contraindications/{$id('encounter')}", [], [403, 404]],
        'PUT pharmacy/medications/{medication}/dose-limits' => ['PUT', "pharmacy/medications/{$id('encounter')}/dose-limits", ['limits' => []], [403, 404]],
        'PATCH pharmacy/medications/{medication}' => ['PATCH', "pharmacy/medications/{$id('encounter')}", ['is_active' => false], [403, 404]],
        'GET pharmacy/prescriptions/{prescription}' => ['GET', "pharmacy/prescriptions/{$id('encounter')}", [], [403, 404]],
        'PATCH pharmacy/prescriptions/{prescription}' => ['PATCH', "pharmacy/prescriptions/{$id('encounter')}", ['lock_version' => 0], [403, 404]],
        'DELETE pharmacy/prescriptions/{prescription}' => ['DELETE', "pharmacy/prescriptions/{$id('encounter')}", [], [403, 404]],
        'POST pharmacy/prescriptions/{prescription}/issue' => ['POST', "pharmacy/prescriptions/{$id('encounter')}/issue", ['lock_version' => 0], [403, 404]],
        'POST pharmacy/prescriptions/{prescription}/revise' => ['POST', "pharmacy/prescriptions/{$id('encounter')}/revise", [], [403, 404]],
        'POST pharmacy/prescriptions/{prescription}/void' => ['POST', "pharmacy/prescriptions/{$id('encounter')}/void", ['reason' => 'Un motivo válido'], [403, 404]],
        'GET pharmacy/prescriptions/{prescription}/treatment' => ['GET', "pharmacy/prescriptions/{$id('encounter')}/treatment", [], [403, 404]],
        'POST pharmacy/prescriptions/{prescription}/dispensations' => ['POST', "pharmacy/prescriptions/{$id('encounter')}/dispensations", ['prescription_item_id' => $id('encounter'), 'quantity' => 1, 'quantity_unit' => 'tablet'], [403, 404]],
        'POST pharmacy/prescriptions/{prescription}/administrations' => ['POST', "pharmacy/prescriptions/{$id('encounter')}/administrations", ['prescription_item_id' => $id('encounter'), 'status' => 'omitted', 'reason' => 'Un motivo válido'], [403, 404]],
        'POST pharmacy/dispensations/{dispensation}/void' => ['POST', "pharmacy/dispensations/{$id('encounter')}/void", ['reason' => 'Un motivo válido'], [403, 404]],
        'POST pharmacy/administrations/{administration}/void' => ['POST', "pharmacy/administrations/{$id('encounter')}/void", ['reason' => 'Un motivo válido'], [403, 404]],
        'POST pharmacy/prescriptions' => ['POST', 'pharmacy/prescriptions', ['patient_id' => $id('patient'), 'items' => [['medication_id' => $id('encounter'), 'dose_amount' => 1, 'dose_unit' => 'mg', 'route' => 'oral']]], [403, 404, 422]],
        'GET admission/admissions/{admission}' => ['GET', "admission/admissions/{$id('admission')}", [], [404]],
        'POST admission/admissions' => ['POST', 'admission/admissions', ['patient_id' => $id('patient')], [403, 422]],
        'POST admission/admissions/{admission}/triage' => ['POST', "admission/admissions/{$id('admission')}/triage", ['pain' => 5], [403, 404]],
        'POST admission/admissions/{admission}/vitals' => ['POST', "admission/admissions/{$id('admission')}/vitals", ['heart_rate' => 80], [403, 404]],
        'POST admission/admissions/{admission}/priority' => ['POST', "admission/admissions/{$id('admission')}/priority", ['priority' => 'critical'], [403, 404]],
        'POST admission/admissions/{admission}/destination' => ['POST', "admission/admissions/{$id('admission')}/destination", ['destination' => 'consult'], [403, 404]],
        'POST admission/admissions/{admission}/transition' => ['POST', "admission/admissions/{$id('admission')}/transition", ['to' => 'in_care', 'lock_version' => 0], [403, 404]],
        'PUT scheduling/services/{service}' => ['PUT', "scheduling/services/{$id('service')}", ['name' => 'Intruso', 'duration_minutes' => 20, 'lock_version' => 0], [404]],
        'POST scheduling/appointments' => ['POST', 'scheduling/appointments', ['patient_id' => $id('patient'), 'service_id' => $id('service'), 'date' => '2027-03-03', 'start_time' => '09:00'], [422]],
        'GET scheduling/availability' => ['GET', "scheduling/availability?date=2027-03-03&service_id={$id('service')}", [], [404]],
        'GET patients/{patient}/alerts' => ['GET', "patients/{$id('patient')}/alerts", [], [404]],
        'GET patients/{patient}/emergency-summary' => ['GET', "patients/{$id('patient')}/emergency-summary", [], [404]],
        'GET patients/{patient}/alerts/manage' => ['GET', "patients/{$id('patient')}/alerts/manage", [], [403, 404]],
        'POST patients/{patient}/alerts' => ['POST', "patients/{$id('patient')}/alerts", ['kind' => 'handling_risk', 'severity' => 'info', 'title' => 'Intruso'], [403, 404]],
        'PUT patients/{patient}/alerts/{alert}' => ['PUT', "patients/{$id('patient')}/alerts/{$id('patient_alert')}", ['kind' => 'handling_risk', 'severity' => 'info', 'title' => 'Intruso', 'lock_version' => 0], [403, 404]],
        // Antecedentes y alergias son clínicos: quien consulta aquí es administración (403) y, aun con permiso, la ajena responde 404 (ver PatientBackgroundTest).
        'GET patients/{patient}/background' => ['GET', "patients/{$id('patient')}/background", [], [403, 404]],
        'POST patients/{patient}/history' => ['POST', "patients/{$id('patient')}/history", ['kind' => 'other', 'title' => 'Intruso', 'source' => 'owner'], [403, 404]],
        'PUT patients/{patient}/history/{item}' => ['PUT', "patients/{$id('patient')}/history/{$id('history')}", ['kind' => 'other', 'title' => 'Intruso', 'source' => 'owner', 'lock_version' => 0], [403, 404]],
        'POST patients/{patient}/history/{item}/confirm' => ['POST', "patients/{$id('patient')}/history/{$id('history')}/confirm", ['lock_version' => 0], [403, 404]],
        'POST patients/{patient}/allergies' => ['POST', "patients/{$id('patient')}/allergies", ['category' => 'drug', 'substance' => 'Intruso', 'severity' => 'mild', 'source' => 'owner'], [403, 404]],
        'PUT patients/{patient}/allergies/{allergy}' => ['PUT', "patients/{$id('patient')}/allergies/{$id('allergy')}", ['category' => 'drug', 'substance' => 'Intruso', 'severity' => 'mild', 'source' => 'owner', 'lock_version' => 0], [403, 404]],
        'POST patients/{patient}/allergies/{allergy}/confirm' => ['POST', "patients/{$id('patient')}/allergies/{$id('allergy')}/confirm", ['lock_version' => 0], [403, 404]],
        'POST patients/{patient}/reverse-death' => ['POST', "patients/{$id('patient')}/reverse-death", ['lock_version' => 0, 'reason' => 'Error de registro del caso'], [403, 404]],
        'GET staff/{staff}' => ['GET', "staff/{$id('staff')}", [], [404]],
        'PUT staff/{staff}' => ['PUT', "staff/{$id('staff')}", ['full_name' => 'Hackeada Zeta', 'lock_version' => 0], [404]],
        'POST staff/{staff}/credentials' => ['POST', "staff/{$id('staff')}/credentials", ['number' => 'HACK-1'], [404]],
        'POST staff/{staff}/credentials/{credential}/verify' => ['POST', "staff/{$id('staff')}/credentials/{$id('credential')}/verify", ['decision' => 'verified'], [404]],
        'POST staff/{staff}/offboard' => ['POST', "staff/{$id('staff')}/offboard", ['note' => 'Intento ajeno'], [404]],
        'GET staff/{staff}/schedule' => ['GET', "staff/{$id('staff')}/schedule", [], [404]],
        'PUT staff/{staff}/schedule/{branch}' => ['PUT', "staff/{$id('staff')}/schedule/{$id('branch')}", ['ranges' => []], [404]],
        'POST staff/{staff}/absences' => ['POST', "staff/{$id('staff')}/absences", ['kind' => 'vacation', 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-02'], [404]],
        'POST staff/{staff}/absences/{absence}/cancel' => ['POST', "staff/{$id('staff')}/absences/{$id('staff')}/cancel", [], [404]],
        'POST staff/{staff}/on-call' => ['POST', "staff/{$id('staff')}/on-call", ['branch_id' => $id('branch'), 'on_date' => '2027-03-01', 'starts_time' => '20:00', 'ends_time' => '23:00'], [404]],
        'POST staff/{staff}/on-call/{onCall}/cancel' => ['POST', "staff/{$id('staff')}/on-call/{$id('staff')}/cancel", [], [404]],
        // Datos propios que apuntan a la otra clínica: se rechazan con un error de validación, no se aceptan.
        'POST staff' => ['POST', 'staff', ['full_name' => 'Ficha Intrusa', 'document_type' => 'dni', 'document_number' => '70000002', 'user_id' => $id('user')], [422]],
        'POST holidays' => ['POST', 'holidays', ['date' => '2026-12-24', 'name' => 'Feriado Intruso', 'branch_id' => $id('branch')], [404]],
        'POST users' => ['POST', 'users', ['name' => 'Usuaria Intrusa', 'email' => 'intrusa@alfa.test', 'roles' => ['receptionist'], 'branch_ids' => [$id('branch')]], [422]],
        'PUT users/{user}' => ['PUT', "users/{$id('user')}", ['name' => 'Hackeada'], [404]],
        'POST users/{user}/suspend' => ['POST', "users/{$id('user')}/suspend", ['note' => 'Intento ajeno'], [404]],
        'POST users/{user}/activate' => ['POST', "users/{$id('user')}/activate", [], [404]],
        // Los roles se buscan por nombre dentro de la clínica activa: uno que solo existe fuera no se encuentra.
        'PUT roles/{role}' => ['PUT', 'roles/rol_de_zeta', ['permissions' => []], [404]],
        'DELETE roles/{role}' => ['DELETE', 'roles/rol_de_zeta', [], [404]],
        'POST inbox/tasks/{task}/start' => ['POST', "inbox/tasks/{$id('task')}/start", ['lock_version' => 0], [404]],
        'POST inbox/tasks/{task}/complete' => ['POST', "inbox/tasks/{$id('task')}/complete", ['lock_version' => 0], [404]],
        'POST inbox/tasks/{task}/cancel' => ['POST', "inbox/tasks/{$id('task')}/cancel", ['lock_version' => 0, 'note' => 'Intento ajeno'], [404]],
        'POST inbox/alerts/{alert}/acknowledge' => ['POST', "inbox/alerts/{$id('alert')}/acknowledge", [], [404]],
        'POST support-access/{grant}/revoke' => ['POST', "support-access/{$id('grant')}/revoke", [], [404]],
        // Un elemento de catálogo propio de la otra clínica no existe para esta.
        'PUT catalogs/{catalog}/{code}' => ['PUT', 'catalogs/species/zeta_especie', ['name' => 'Hackeada', 'lock_version' => 0], [404]],
        'DELETE catalogs/{catalog}/{code}' => ['DELETE', 'catalogs/species/zeta_especie', [], [404]],
        'POST catalogs/{catalog}/{code}/activate' => ['POST', 'catalogs/species/zeta_especie/activate', [], [404]],
        'POST catalogs/{catalog}/{code}/deactivate' => ['POST', 'catalogs/species/zeta_especie/deactivate', [], [404]],
        // Las sesiones son de cada usuario: la de otra persona (de otra clínica) no se puede cerrar.
        'POST auth/sessions/{session}/revoke' => ['POST', "auth/sessions/{$id('session')}/revoke", ['password' => 'secreto-123'], [404]],
        // Operaciones de la plataforma: una clínica no tiene el permiso ni siquiera sobre sí misma.
        'GET platform/organizations' => ['GET', 'platform/organizations', [], [403]],
        'POST platform/organizations' => ['POST', 'platform/organizations', ['legal_name' => 'Clínica Intrusa', 'ruc' => '20100070970', 'branch_name' => 'Sede', 'admin_name' => 'Intruso', 'admin_email' => 'intruso@alfa.test', 'plan' => 'complete'], [403]],
        'GET platform/plans' => ['GET', 'platform/plans', [], [403]],
        'GET platform/organizations/{organization}/plan' => ['GET', "platform/organizations/{$id('org')}/plan", [], [403]],
        'PUT platform/organizations/{organization}/plan' => ['PUT', "platform/organizations/{$id('org')}/plan", ['plan' => 'essential'], [403]],
        'PUT platform/organizations/{organization}/features' => ['PUT', "platform/organizations/{$id('org')}/features", ['feature' => 'x', 'enabled' => false], [403]],
        'GET platform/support-access' => ['GET', 'platform/support-access', [], [403]],
        'POST platform/support-access' => ['POST', 'platform/support-access', ['organization_id' => $id('org'), 'reason' => 'Ticket 9999: intento desde la clínica.'], [403]],
        'DELETE platform/support-access/{grant}' => ['DELETE', "platform/support-access/{$id('grant')}", [], [403]],
    ];
}

/**
 * 2. Listados y consultas de la clínica activa: lo que devuelven no puede contener nada de la ajena.
 *
 * @return array<string, string> ruta => URL a consultar con datos propios
 */
function listadosPropios(string $sedeAlfa): array
{
    return [
        'GET users' => 'users',
        'GET users/options' => 'users/options',
        'GET privacy-requests' => 'privacy-requests?state=all',
        'GET privacy-requests/types' => 'privacy-requests/types',
        'GET roles' => 'roles',
        'GET staff' => 'staff?status=active',
        'GET staff/linkable-users' => 'staff/linkable-users',
        'GET branches' => 'branches',
        'GET holidays' => 'holidays?year=2026',
        'GET support-access' => 'support-access',
        'GET organization/plan' => 'organization/plan',
        'GET audit/logs' => 'audit/logs?per_page=100',
        'GET audit/security-events' => 'audit/security-events?per_page=100',
        'GET audit/actors' => 'audit/actors',
        'GET inbox/tasks' => 'inbox/tasks?status=pending',
        'GET inbox/alerts' => 'inbox/alerts',
        'GET inbox/summary' => 'inbox/summary',
        // Por dígitos (LIKE): el FULLTEXT no ve filas sin confirmar; ese camino se prueba en tests/Committed.
        'GET clients' => 'clients?q=700000&status=all',
        'GET patients' => 'patients?q=9000000&status=all',
        'GET scheduling/appointments' => 'scheduling/appointments?from=2027-02-01&to=2027-02-28',
        'GET scheduling/services' => 'scheduling/services?all=1',
        'GET scheduling/waiting-list' => 'scheduling/waiting-list',
        'GET scheduling/resource-blocks' => 'scheduling/resource-blocks?history=1',
        'GET admission/admissions' => 'admission/admissions',
        'GET admission/scales' => 'admission/scales',
        'GET merges' => 'merges?entity=client',
        'GET scheduling/professionals' => 'scheduling/professionals',
        'GET reasons' => 'reasons?category=appointment_cancellation',
        'GET scheduling/resources' => 'scheduling/resources',
        'GET catalogs/{catalog}' => 'catalogs/species?include_inactive=1',
        // Con una sede propia, las consultas por sede solo muestran lo de esa sede.
        'GET_PROPIA branches/{branch}/areas' => "branches/{$sedeAlfa}/areas?include_inactive=1",
        'GET_PROPIA branches/{branch}/resources' => "branches/{$sedeAlfa}/resources?include_inactive=1",
        'GET_PROPIA branches/{branch}/hours' => "branches/{$sedeAlfa}/hours",
        'GET_PROPIA branches/{branch}/calendar' => "branches/{$sedeAlfa}/calendar?date=2026-12-30",
    ];
}

/** 3. Escrituras sobre la propia clínica: [método, URL, cuerpo]. No deben cambiar nada en la ajena. */
function escriturasPropias(string $sedeAlfa, string $clienteAlfa = 'X'): array
{
    return [
        'POST branches/{branch}/areas' => ['POST', "branches/{$sedeAlfa}/areas", ['name' => 'Zona Alfa', 'code' => 'ZA', 'kind' => 'consultation']],
        'POST branches' => ['POST', 'branches', ['name' => 'Sede Alfa Norte', 'code' => 'ALFA-NORTE']],
        'POST holidays' => ['POST', 'holidays', ['date' => '2026-12-24', 'name' => 'Nochebuena Alfa']],
        'POST staff' => ['POST', 'staff', ['full_name' => 'Persona Alfa', 'document_type' => 'dni', 'document_number' => '70000003']],
        'POST catalogs/{catalog}' => ['POST', 'catalogs/species', ['code' => 'alfa_especie', 'name' => 'Especie Alfa']],
        'PUT organization/security' => ['PUT', 'organization/security', ['idle_lock_minutes' => 10]],
        'POST roles' => ['POST', 'roles', ['name' => 'Perfil Alfa']],
        'POST scheduling/services' => ['POST', 'scheduling/services', ['name' => 'Servicio Alfa', 'duration_minutes' => 25]],
        'POST clients' => ['POST', 'clients', ['kind' => 'person', 'full_name' => 'Cliente Alfa', 'document_type' => 'dni', 'document_number' => '70000010']],
        'POST patients/provisional' => ['POST', 'patients/provisional', ['species' => 'dog', 'color' => 'Marrón']],
        'POST patients' => ['POST', 'patients', ['name' => 'Paciente Alfa', 'species' => 'dog', 'owners' => [['client_id' => $clienteAlfa]]]],
        'POST clients/duplicate-check' => ['POST', 'clients/duplicate-check', ['full_name' => 'Cliente Zeta', 'document_type' => 'dni', 'document_number' => '70000009', 'contacts' => [['type' => 'phone', 'value' => '955000111']]]],
    ];
}

/**
 * Rutas sin datos de ninguna clínica o que solo operan sobre la sesión de quien consulta. Cada una dice por qué.
 *
 * @return array<string, string>
 */
function rutasExentas(): array
{
    $propia = 'opera solo sobre la cuenta y la sesión de quien consulta (cubierto en tests/Feature/Auth)';
    $global = 'datos globales del sistema, iguales para todas las clínicas';

    return [
        'GET imports/types' => $global,
        'GET imports' => 'lotes de la propia clínica; el modelo tiene el ámbito de organización',
        'POST imports/preview' => 'las filas solo encuentran datos de la propia clínica; ver tests/Feature/Imports/ImportsTest.php',
        'POST imports' => 'las filas solo encuentran datos de la propia clínica; ver tests/Feature/Imports/ImportsTest.php',
        'GET health' => 'estado del servicio, sin datos de clínicas',
        'GET broadcasting/auth' => 'autoriza canales en tiempo real; cada canal valida clínica, sede y permiso (tests/Feature/Admission/AdmissionRealtimeTest.php)',
        'POST broadcasting/auth' => 'autoriza canales en tiempo real; cada canal valida clínica, sede y permiso (tests/Feature/Admission/AdmissionRealtimeTest.php)',
        'GET clinical/encounters' => 'exige acceso clínico, que el administrador no tiene; el aislamiento se prueba con veterinarios de dos clínicas (tests/Feature/Clinical/EncountersTest.php)',
        'GET documents/templates' => 'devuelve solo las plantillas de la propia clínica (alcance global por organización)',
        'POST documents/templates' => 'crea una plantilla en la propia clínica; no recibe identificadores ajenos',
        'GET clinical/templates' => 'exige acceso clínico; las plantillas son por clínica (tests/Feature/Clinical/EncounterTemplatesTest.php)',
        'POST clinical/templates' => 'exige acceso clínico y crea en la propia clínica; no recibe identificadores ajenos',
        'GET clinical/diagnoses' => 'exige acceso clínico, que el administrador no tiene; el catálogo es por clínica y su aislamiento se prueba en tests/Feature/Clinical/DiagnosesTest.php',
        'GET clinical/diagnosis-options' => 'opciones fijas (clasificaciones y tipos), iguales para todas las clínicas',
        'GET preventive/products' => 'catálogo de la propia clínica; el aislamiento se prueba en tests/Feature/Preventive/PreventiveTest.php',
        'POST preventive/products' => 'alta en el catálogo propio; no recibe ids ajenos; el aislamiento se prueba en tests/Feature/Preventive/PreventiveTest.php',
        'POST preventive/protocols' => 'el producto se busca dentro de la clínica; el aislamiento se prueba en tests/Feature/Preventive/PreventiveTest.php',
        'POST preventive/applications' => 'el paciente y el producto se buscan dentro de la clínica; el aislamiento se prueba en tests/Feature/Preventive/PreventiveTest.php',
        'GET preventive/due' => 'lista de la propia sede; el aislamiento se prueba en tests/Feature/Preventive/PreventiveTest.php',
        'GET follow-ups' => 'lista de la propia clínica; el aislamiento se prueba en tests/Feature/FollowUps/FollowUpsTest.php',
        'POST follow-ups' => 'el paciente y el origen se buscan dentro de la clínica; el aislamiento se prueba en tests/Feature/FollowUps/FollowUpsTest.php',
        'GET pharmacy/medications' => 'exige acceso clínico, que el administrador no tiene; el catálogo es por clínica y su aislamiento se prueba en tests/Feature/Pharmacy/PrescriptionsTest.php',
        'POST pharmacy/medications' => 'alta de un medicamento del catálogo de la propia clínica; no recibe ids ajenos',
        'GET clinical/forms' => 'exige dirección médica; los formularios son por clínica y su aislamiento se prueba en tests/Feature/Clinical/ClinicalFormsTest.php',
        'POST clinical/forms' => 'alta de un formulario de la propia clínica; no recibe ids ajenos',
        'GET pharmacy/contraindications' => 'exige dirección médica; las reglas son por clínica y su aislamiento se prueba en tests/Feature/Pharmacy/ContraindicationsTest.php',
        'POST pharmacy/contraindications' => 'alta de una regla de la propia clínica; no recibe ids ajenos',
        'GET pharmacy/dosage-options' => 'unidades de dosis fijas, iguales para todas las clínicas',
        'GET pharmacy/prescriptions' => 'exige acceso clínico, que el administrador no tiene; lista las recetas de un paciente de la propia clínica (tests/Feature/Pharmacy/PrescriptionsTest.php)',
        'POST clinical/diagnoses' => 'alta de un diagnóstico del catálogo de la propia clínica; no recibe ids ajenos',
        'GET clinical/encounter-form' => 'definición del formulario, igual para todas las clínicas',
        'GET facility-types' => $global,
        'GET ubigeo' => $global,
        'GET catalogs' => $global.' (definiciones de catálogos)',
        'GET auth/me' => $propia, 'GET auth/mfa' => $propia, 'GET auth/pin' => $propia, 'GET auth/sessions' => $propia,
        'POST auth/forgot-password' => $propia, 'POST auth/lock' => $propia, 'POST auth/login' => $propia, 'POST auth/logout' => $propia,
        'POST auth/mfa/challenge' => $propia, 'POST auth/mfa/confirm' => $propia, 'POST auth/mfa/disable' => $propia,
        'POST auth/mfa/recovery-codes' => $propia, 'POST auth/mfa/setup' => $propia, 'POST auth/pin' => $propia,
        'POST auth/pin/remove' => $propia, 'POST auth/reset-password' => $propia, 'POST auth/sessions/revoke-others' => $propia,
        'POST auth/unlock' => $propia,
    ];
}

/** Resumen de lo que hay en la clínica ajena: si algo cambia, una operación de alfa la tocó. */
function huellaDe(string $organizationId): array
{
    $huella = [];
    foreach (['areas', 'resources', 'holidays', 'staff', 'credentials', 'tasks', 'alerts', 'support_access_grants', 'catalog_items', 'users', 'branches', 'organizations', 'audit_logs', 'security_events', 'access_logs', 'reason_codes', 'clients', 'patients', 'patient_history_items', 'patient_allergies', 'patient_alerts', 'appointment_services', 'appointments', 'patient_owners', 'patient_weights', 'admissions', 'vital_signs', 'triage_assessments', 'admission_priority_changes', 'staff_schedule_blocks', 'staff_absences', 'staff_on_call', 'merge_logs', 'resource_blocks'] as $tabla) {
        if (! Schema::hasTable($tabla)) {
            continue;
        }
        $columna = $tabla === 'organizations' ? 'id' : 'organization_id';
        if (! Schema::hasColumn($tabla, $columna)) {
            continue;
        }
        $filas = DB::table($tabla)->where($columna, $organizationId)->orderBy(Schema::hasColumn($tabla, 'id') ? 'id' : $columna)->get();
        $huella[$tabla] = md5($filas->toJson());
    }
    $huella['branch_hours'] = md5(DB::table('branch_hours')->whereIn('branch_id', DB::table('branches')->where('organization_id', $organizationId)->pluck('id'))->get()->toJson());
    $huella['user_sessions'] = md5(DB::table('user_sessions')->whereIn('user_id', DB::table('users')->where('organization_id', $organizationId)->pluck('id'))->get()->toJson());

    return $huella;
}

// ─────────────────────────────────────────────────────────────────────────

it('1. los endpoints con identificadores de otra clínica responden como si no existieran', function (): void {
    $c = dosClinicas();
    $this->actingAs($c['alfa']['admin']);
    $antes = huellaDe($c['ids']['org']);
    $fallos = [];

    foreach (filasAjenas($c['ids']) as $ruta => [$metodo, $url, $cuerpo, $aceptables]) {
        $estado = $this->json($metodo, "/api/v1/{$url}", $cuerpo)->status();
        if (! in_array($estado, $aceptables, true)) {
            $fallos[] = "{$ruta}: respondió {$estado} y se esperaba ".implode(' o ', $aceptables);
        }
    }

    expect($fallos)->toBe([], "Fugas de aislamiento:\n".implode("\n", $fallos));
    expect(huellaDe($c['ids']['org']))->toBe($antes, 'Un intento de alfa modificó datos de zeta');
});

it('2. los listados de la clínica activa no contienen nada de la otra', function (): void {
    $c = dosClinicas();
    $this->actingAs($c['alfa']['admin']);
    $sede = $c['alfa']['branch']->id;
    $fugas = [];
    $revisados = 0;

    foreach (listadosPropios($sede) as $ruta => $url) {
        $respuesta = $this->getJson("/api/v1/{$url}");
        expect($respuesta->status())->toBe(200, "{$ruta} no respondió 200");
        $texto = json_encode($respuesta->json(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $revisados++;

        foreach ([...array_values($c['ids']), ...$c['marcas']] as $marca) {
            if (str_contains((string) $texto, (string) $marca)) {
                $fugas[] = "{$ruta} contiene «{$marca}», que es de otra clínica";
            }
        }
    }

    expect($revisados)->toBeGreaterThan(15)->and($fugas)->toBe([], "Fugas en listados:\n".implode("\n", $fugas));
});

it('2b. los listados sí muestran lo propio (la prueba de fugas no pasa por estar vacía)', function (): void {
    $c = dosClinicas();
    $this->actingAs($c['alfa']['admin']);

    expect(json_encode($this->getJson('/api/v1/users')->json()))->toContain('admin@alfa.test');
    expect(json_encode($this->getJson('/api/v1/branches')->json()))->toContain($c['alfa']['branch']->id);
    expect(json_encode($this->getJson('/api/v1/audit/logs?per_page=100')->json()))->toContain($c['alfa']['organization']->id !== '' ? 'created' : '');
});

it('3. las escrituras sobre la propia clínica no tocan ni una fila de la otra', function (): void {
    $c = dosClinicas();
    $this->actingAs($c['alfa']['admin']);
    $antes = huellaDe($c['ids']['org']);
    $sede = $c['alfa']['branch']->id;

    $clienteAlfa = app(TenantContext::class)->runAs($c['alfa']['organization']->id, fn () => app(SaveClient::class)->create(['kind' => 'person', 'full_name' => 'Cliente Alfa Dos', 'document_type' => 'dni', 'document_number' => '70000011'], true));

    foreach (escriturasPropias($sede, $clienteAlfa->id) as $ruta => [$metodo, $url, $cuerpo]) {
        $estado = $this->json($metodo, "/api/v1/{$url}", $cuerpo)->status();
        expect($estado)->toBeIn([200, 201], "{$ruta} debía poder escribir en la propia clínica (respondió {$estado})");
    }

    expect(huellaDe($c['ids']['org']))->toBe($antes, 'Una escritura de alfa modificó datos de zeta');
});

it('4. guardián: todo endpoint de la API está cubierto por una de las tablas o declarado exento', function (): void {
    $cubiertas = array_keys(filasAjenas());
    foreach (array_keys(listadosPropios('X')) as $ruta) {
        $cubiertas[] = str_replace('GET_PROPIA ', 'GET ', $ruta);
    }
    foreach (array_keys(escriturasPropias('X')) as $ruta) {
        $cubiertas[] = $ruta;
    }
    $cubiertas = [...$cubiertas, ...array_keys(rutasExentas())];

    $reales = rutasDeLaApi();
    $sinCubrir = array_values(array_diff($reales, $cubiertas));
    $obsoletas = array_values(array_diff($cubiertas, $reales));

    expect($sinCubrir)->toBe([], "Endpoints sin prueba de aislamiento (agrégalos a tests/Feature/Tenancy/EndpointIsolationTest.php):\n".implode("\n", $sinCubrir));
    expect($obsoletas)->toBe([], "Filas de la prueba que ya no corresponden a ninguna ruta:\n".implode("\n", $obsoletas));
});

it('5. con un acceso de soporte abierto, solo se ve la clínica del acceso y en solo lectura', function (): void {
    $c = dosClinicas();
    // El acceso de soporte creado por dosClinicas() es sobre zeta: el personal de soporte ve zeta, nunca alfa.
    $soporte = User::query()->where('email', 'soporte@vms.test')->firstOrFail();
    $this->actingAs($soporte);

    $texto = json_encode($this->getJson('/api/v1/staff?status=active')->assertOk()->json(), JSON_UNESCAPED_UNICODE);
    expect($texto)->toContain('Persona Zeta')->not->toContain('Persona Alfa');
    $this->putJson('/api/v1/staff/'.$c['ids']['staff'], ['full_name' => 'Cambio desde soporte', 'lock_version' => 0])->assertForbidden();
    $this->getJson('/api/v1/users')->assertForbidden();
    $this->getJson('/api/v1/branches/'.$c['alfa']['branch']->id.'/areas')->assertNotFound();
});
