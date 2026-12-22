<?php

use App\Core\Concurrency\StaleRecord;
use App\Core\Http\ApiProblem;
use App\Core\Http\ProblemDetails;
use App\Core\Reasons\ReasonCategory;
use App\Core\Reasons\ReasonCode;
use App\Core\Reasons\ReasonCodes;
use App\Core\Reasons\ValidReasonCode;
use App\Core\Records\Addenda;
use App\Core\Records\Addendum;
use App\Core\Sequences\Sequences;
use App\Core\States\StateChanged;
use App\Core\States\StateMachine;
use App\Core\Tenancy\Exceptions\TenantViolation;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Organization;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\Support\TestDocument;
use Tests\Support\TestDocumentStatus;

/** Organización mínima para probar el Core, activa en el contexto de tenant. */
function nucleoOrganizacion(string $ruc = '20100000001', bool $activar = true): Organization
{
    $organization = Organization::query()->create(['legal_name' => "Clínica {$ruc} S.A.C.", 'ruc' => $ruc]);
    if ($activar) {
        app(TenantContext::class)->set($organization->id);
    }

    return $organization;
}

function nucleoUsuario(Organization $organization, string $email = 'autora@clinica.test'): User
{
    return User::query()->create([
        'name' => 'Dra. Autora', 'email' => $email, 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'organization_id' => $organization->id,
    ]);
}

function nucleoDocumento(string $titulo = 'Informe'): TestDocument
{
    return TestDocument::query()->create(['title' => $titulo, 'status' => TestDocumentStatus::Draft]);
}

/** @return array<string, mixed> */
function cuerpoDelProblema(Throwable $error): array
{
    return ProblemDetails::fromException($error, Request::create('/api/v1/prueba'))->getData(true);
}

/** @return list<object> */
function bitacoraDe(TestDocument $document): array
{
    return DB::table('audit_logs')->where('auditable_id', $document->id)->orderBy('seq')->get()->all();
}

afterEach(fn () => app(TenantContext::class)->clear());

// ───────────────────────── Correlativos (R8) ─────────────────────────

describe('correlativos', function (): void {
    it('numera en orden y con formato legible', function (): void {
        nucleoOrganizacion();
        $sequences = app(Sequences::class);

        $first = $sequences->next('RX');
        $second = $sequences->next('RX');

        expect([$first->value, $second->value])->toBe([1, 2])
            ->and($second->formatted())->toBe('RX-'.now()->year.'-000002')
            ->and($second->formatted('REC', 4))->toBe('REC-'.now()->year.'-0002');
    });

    it('lleva series separadas por tipo, por sede y por organización', function (): void {
        $alfa = nucleoOrganizacion('20100000001');
        $branch = Branch::query()->create(['name' => 'Norte', 'code' => 'NORTE']);
        $sequences = app(Sequences::class);

        $sequences->next('RX');
        expect($sequences->next('RX')->value)->toBe(2)
            ->and($sequences->next('CERT')->value)->toBe(1)
            ->and($sequences->next('RX', $branch->id)->value)->toBe(1);

        nucleoOrganizacion('20100000002');
        expect($sequences->next('RX')->value)->toBe(1);

        app(TenantContext::class)->set($alfa->id);
        expect($sequences->next('RX')->value)->toBe(3);
    });

    it('las series anuales se reinician con el año y las continuas no', function (): void {
        nucleoOrganizacion();
        $sequences = app(Sequences::class);
        $sequences->next('RX');
        $sequences->next('APT', yearly: false);

        $this->travelTo(now()->addYear()->startOfYear()->addDay());

        expect($sequences->next('RX')->value)->toBe(1)
            ->and($sequences->next('APT', yearly: false)->value)->toBe(2)
            ->and($sequences->next('APT', yearly: false)->formatted())->toBe('APT-000003');
    });

    it('si el documento no se guarda, el número no se consume (sin huecos)', function (): void {
        nucleoOrganizacion();
        $sequences = app(Sequences::class);
        $sequences->next('RX');

        try {
            DB::transaction(function () use ($sequences): void {
                $sequences->next('RX');
                throw new RuntimeException('falló al guardar el documento');
            });
        } catch (RuntimeException) {
        }

        expect($sequences->next('RX')->value)->toBe(2);
    });

    it('bloquea la fila del numerador mientras asigna el número', function (): void {
        nucleoOrganizacion();
        DB::enableQueryLog();

        app(Sequences::class)->next('RX');

        $locking = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'from `sequences`') && str_contains($sql, 'for update'));
        expect($locking)->toHaveCount(1);
    });

    it('sin organización activa no entrega números', function (): void {
        app(Sequences::class)->next('RX');
    })->throws(TenantViolation::class);
});

// ───────────────────────── Bloqueo optimista (R2) ─────────────────────────

describe('bloqueo optimista', function (): void {
    it('cada guardado sube la versión', function (): void {
        nucleoOrganizacion();
        $document = nucleoDocumento();
        expect($document->lockVersion())->toBe(0);

        $document->title = 'Informe corregido';
        $document->saveWithVersion(0);

        expect($document->fresh()->lockVersion())->toBe(1);
    });

    it('si otra persona guardó antes, rechaza con 409 y muestra lo que cambió', function (): void {
        nucleoOrganizacion();
        $document = nucleoDocumento();

        // Ana y Luis abren el mismo registro (versión 0). Ana guarda primero.
        $ana = TestDocument::query()->findOrFail($document->id);
        $luis = TestDocument::query()->findOrFail($document->id);
        $ana->notes = 'Paciente estable';
        $ana->saveWithVersion(0);

        $luis->notes = 'Paciente con fiebre';
        try {
            $luis->saveWithVersion(0, ['notes' => 'Paciente con fiebre', 'title' => 'Informe']);
            $this->fail('Debió rechazar el guardado');
        } catch (ApiProblem $conflict) {
            $body = cuerpoDelProblema($conflict);
        }

        expect($body['status'])->toBe(409)
            ->and($body['code'])->toBe('stale_record')
            ->and($body['current_version'])->toBe(1)
            ->and($body['your_version'])->toBe(0)
            ->and($body['conflicts'])->toBe(['notes' => ['yours' => 'Paciente con fiebre', 'current' => 'Paciente estable']])
            ->and(TestDocument::query()->findOrFail($document->id)->notes)->toBe('Paciente estable');
    });

    it('no muestra en el conflicto campos ocultos ni de control', function (): void {
        nucleoOrganizacion();
        $document = nucleoDocumento();
        $document->title = 'Otro';
        $document->save();

        $problem = StaleRecord::for($document->fresh(), 0, ['lock_version' => 0, 'organization_id' => 'x', 'id' => 'y', 'no_existe' => 1]);

        expect($problem->extensions['conflicts'])->toBe([]);
    });

    it('bloquea la fila mientras compara la versión', function (): void {
        nucleoOrganizacion();
        $document = nucleoDocumento();
        DB::enableQueryLog();

        $document->title = 'Cambio';
        $document->saveWithVersion(0);

        $locking = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'from `test_documents`') && str_contains($sql, 'for update'));
        expect($locking)->toHaveCount(1);
    });
});

// ───────────────────────── Estados ─────────────────────────

describe('máquina de estados', function (): void {
    it('cambia de estado, deja una sola entrada con el motivo y emite el evento', function (): void {
        nucleoOrganizacion();
        $document = nucleoDocumento();
        Event::fake([StateChanged::class]);

        app(StateMachine::class)->transition($document, 'status', TestDocumentStatus::Signed, 'Revisado por la directora');

        expect($document->fresh()->status)->toBe(TestDocumentStatus::Signed);
        $entries = array_values(array_filter(bitacoraDe($document), fn (object $row): bool => $row->action !== 'created'));
        expect($entries)->toHaveCount(1)
            ->and($entries[0]->action)->toBe('status.changed')
            ->and($entries[0]->reason)->toBe('Revisado por la directora')
            ->and(json_decode($entries[0]->old_values, true))->toMatchArray(['status' => 'draft'])
            ->and(json_decode($entries[0]->new_values, true))->toMatchArray(['status' => 'signed']);
        Event::assertDispatched(StateChanged::class, fn (StateChanged $event): bool => $event->from === TestDocumentStatus::Draft && $event->to === TestDocumentStatus::Signed && $event->reason === 'Revisado por la directora');
    });

    it('rechaza una transición no permitida con 409 y las permitidas', function (): void {
        nucleoOrganizacion();
        $document = nucleoDocumento();
        app(StateMachine::class)->transition($document, 'status', TestDocumentStatus::Annulled, 'Duplicado');

        try {
            app(StateMachine::class)->transition($document->fresh(), 'status', TestDocumentStatus::Signed);
            $this->fail('Debió rechazar la transición');
        } catch (ApiProblem $problem) {
            $body = cuerpoDelProblema($problem);
        }

        expect($body['status'])->toBe(409)
            ->and($body['code'])->toBe('invalid_transition')
            ->and($body['detail'])->toBe('No se puede pasar de «Anulado» a «Firmado».')
            ->and($body['allowed'])->toBe([])
            ->and($document->fresh()->status)->toBe(TestDocumentStatus::Annulled);
    });

    it('no permite "cambiar" al mismo estado', function (): void {
        nucleoOrganizacion();
        app(StateMachine::class)->transition(nucleoDocumento(), 'status', TestDocumentStatus::Draft);
    })->throws(ApiProblem::class, 'No se puede pasar de «Borrador» a «Borrador».');

    it('respeta el bloqueo optimista si se indica la versión vista', function (): void {
        nucleoOrganizacion();
        $document = nucleoDocumento();
        $other = TestDocument::query()->findOrFail($document->id);
        $other->title = 'Editado por otra persona';
        $other->save();

        expect(fn () => app(StateMachine::class)->transition($document, 'status', TestDocumentStatus::Signed, expectedVersion: 0))
            ->toThrow(ApiProblem::class, 'Otra persona modificó este registro');
        expect(TestDocument::query()->findOrFail($document->id)->status)->toBe(TestDocumentStatus::Draft);
    });

    it('exige que el atributo sea un estado con transiciones', function (): void {
        nucleoOrganizacion();
        app(StateMachine::class)->transition(nucleoDocumento(), 'title', TestDocumentStatus::Signed);
    })->throws(LogicException::class);
});

// ───────────────────────── Motivos (R15) ─────────────────────────

describe('motivos de catálogo', function (): void {
    it('trae los motivos del sistema de cada categoría, en orden', function (): void {
        nucleoOrganizacion();

        $codes = app(ReasonCodes::class)->available(ReasonCategory::APPOINTMENT_CANCELLATION)->pluck('code')->all();

        expect($codes)->toContain('client_request', 'patient_deceased', 'other')
            ->and($codes[0])->toBe('client_request')
            ->and(end($codes))->toBe('other');
    });

    it('una organización agrega los suyos y desactiva uno del sistema, sin afectar a otras', function (): void {
        $alfa = nucleoOrganizacion('20100000001');
        ReasonCode::query()->create(['category' => ReasonCategory::APPOINTMENT_CANCELLATION, 'code' => 'weather', 'label' => 'Clima', 'sort_order' => 15]);
        ReasonCode::query()->create(['category' => ReasonCategory::APPOINTMENT_CANCELLATION, 'code' => 'duplicate', 'label' => 'Cita duplicada', 'is_active' => false]);

        $alfaCodes = app(ReasonCodes::class)->available(ReasonCategory::APPOINTMENT_CANCELLATION)->pluck('code');
        expect($alfaCodes)->toContain('weather')->not->toContain('duplicate');

        nucleoOrganizacion('20100000002');
        $betaCodes = app(ReasonCodes::class)->available(ReasonCategory::APPOINTMENT_CANCELLATION)->pluck('code');
        expect($betaCodes)->toContain('duplicate')->not->toContain('weather');

        app(TenantContext::class)->set($alfa->id);
    });

    it('valida el código y exige el detalle cuando el motivo lo pide', function (): void {
        nucleoOrganizacion();
        $reasons = app(ReasonCodes::class);

        expect($reasons->resolve(ReasonCategory::DOCUMENT_ANNULMENT, 'data_error')->label)->toBe('Error en los datos');
        expect(fn () => $reasons->resolve(ReasonCategory::DOCUMENT_ANNULMENT, 'me_dio_la_gana'))->toThrow(ValidationException::class);
        expect(fn () => $reasons->resolve(ReasonCategory::DOCUMENT_ANNULMENT, 'other', '  '))->toThrow(ValidationException::class);
        expect($reasons->resolve(ReasonCategory::DOCUMENT_ANNULMENT, 'other', 'El tutor pidió otro formato')->code)->toBe('other');
    });

    it('la regla de validación acepta solo códigos activos de la categoría', function (): void {
        nucleoOrganizacion();
        $rule = ['reason_code' => ['required', new ValidReasonCode(ReasonCategory::LATE_ENTRY)]];

        expect(Validator::make(['reason_code' => 'connectivity_outage'], $rule)->passes())->toBeTrue()
            ->and(Validator::make(['reason_code' => 'client_request'], $rule)->passes())->toBeFalse()
            ->and(Validator::make(['reason_code' => ['x']], $rule)->passes())->toBeFalse();
    });

    it('desde la aplicación no se crean motivos del sistema ni de otra organización', function (): void {
        expect(fn () => ReasonCode::query()->create(['category' => 'x', 'code' => 'y', 'label' => 'z']))->toThrow(TenantViolation::class);

        $beta = nucleoOrganizacion('20100000002', activar: false);
        nucleoOrganizacion('20100000001');
        expect(fn () => ReasonCode::query()->create(['organization_id' => $beta->id, 'category' => 'x', 'code' => 'y', 'label' => 'z']))->toThrow(TenantViolation::class);
    });
});

// ───────────────────────── Adendas ─────────────────────────

describe('adendas', function (): void {
    it('agrega una adenda con autor, motivo y fecha del servidor, y la registra sin el texto', function (): void {
        $organization = nucleoOrganizacion();
        $author = nucleoUsuario($organization);
        $document = nucleoDocumento();

        $addendum = app(Addenda::class)->add($document, 'Se recibió el hemograma: sin alteraciones.', $author->id, 'result_received');

        expect($document->addenda()->count())->toBe(1)
            ->and($addendum->author_id)->toBe($author->id)
            ->and($addendum->reason?->code)->toBe('result_received');
        $entry = collect(bitacoraDe($document))->firstWhere('action', 'addendum.added');
        expect($entry)->not->toBeNull()
            ->and($entry->reason)->toBe('Resultado recibido después del cierre')
            ->and((string) $entry->new_values)->not->toContain('hemograma');
    });

    it('exige texto y un motivo de la lista', function (): void {
        $organization = nucleoOrganizacion();
        $author = nucleoUsuario($organization);
        $document = nucleoDocumento();

        expect(fn () => app(Addenda::class)->add($document, '   ', $author->id, 'correction'))->toThrow(ValidationException::class);
        expect(fn () => app(Addenda::class)->add($document, 'Texto', $author->id, 'inventado'))->toThrow(ValidationException::class);
        expect(Addendum::query()->count())->toBe(0);
    });

    it('una adenda no se modifica ni se borra, ni por la aplicación ni en la base de datos', function (): void {
        $organization = nucleoOrganizacion();
        $addendum = app(Addenda::class)->add(nucleoDocumento(), 'Corrige el peso: 12,4 kg.', nucleoUsuario($organization)->id, 'correction');

        expect(fn () => $addendum->update(['body' => 'otro']))->toThrow(LogicException::class);
        expect(fn () => $addendum->delete())->toThrow(LogicException::class);
        expect(fn () => DB::table('addenda')->where('id', $addendum->id)->update(['body' => 'otro']))->toThrow(QueryException::class);
        expect(fn () => DB::table('addenda')->where('id', $addendum->id)->delete())->toThrow(QueryException::class);
    });

    it('otra organización no ve las adendas', function (): void {
        $organization = nucleoOrganizacion('20100000001');
        app(Addenda::class)->add(nucleoDocumento(), 'Dato adicional', nucleoUsuario($organization)->id, 'additional_finding');

        nucleoOrganizacion('20100000002');

        expect(Addendum::query()->count())->toBe(0);
    });
});
