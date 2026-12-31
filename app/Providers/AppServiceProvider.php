<?php

namespace App\Providers;

use App\Core\Audit\Console\VerifyAuditChainCommand;
use App\Core\Catalogs\CatalogReferences;
use App\Core\Catalogs\Console\ImportUbigeoCommand;
use App\Core\Features\Features;
use App\Core\Files\BasicScanner;
use App\Core\Files\ClamAvScanner;
use App\Core\Files\FileScanner;
use App\Core\Messaging\Models\OutboundMessage;
use App\Core\Messaging\Outbox;
use App\Core\Support\SupportAccess;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Auth\Application\Listeners\ResetSessionLockOnLogin;
use App\Modules\Auth\Console\PruneSessionsCommand;
use App\Modules\Auth\Infrastructure\Listeners\RecordAuthorizationChange;
use App\Modules\FollowUps\Application\FollowUpMessages;
use App\Modules\Organization\Http\Commands\OnboardOrganizationCommand;
use App\Modules\Patients\Application\Events\PatientDeceased;
use App\Modules\Preventive\Application\PreventiveReminders;
use App\Modules\Preventive\Console\RunPreventiveRemindersCommand;
use App\Modules\Scheduling\Application\CancelAppointmentsOfDeceasedPatient;
use App\Modules\Scheduling\Application\Events\ResourceBlocked;
use App\Modules\Scheduling\Application\FlagAppointmentsOfAbsentStaff;
use App\Modules\Scheduling\Application\FlagAppointmentsOfBlockedResource;
use App\Modules\Scheduling\Application\Reminders\AppointmentReminders;
use App\Modules\Scheduling\Console\RunRemindersCommand;
use App\Modules\Staff\Application\Events\StaffAbsenceRegistered;
use App\Modules\Staff\Console\CheckCredentialsCommand;
use Illuminate\Auth\AuthManager;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\SessionGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // "scoped": se reinicia en cada petición y en cada job, así el contexto de una clínica no se filtra a otra.
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(Features::class);
        $this->app->scoped(SupportAccess::class);
        // Registro global: cada módulo declara al arrancar qué columnas usan cada catálogo.
        $this->app->singleton(CatalogReferences::class);
        $this->app->bind(FileScanner::class, fn () => config('files.scanner') === 'clamav' ? new ClamAvScanner : new BasicScanner);
        // La bandeja de salida pregunta, antes de cada intento, si el recordatorio sigue teniendo sentido.
        $this->app->resolving(Outbox::class, fn (Outbox $outbox) => $outbox->guard(
            AppointmentReminders::TEMPLATE,
            fn (OutboundMessage $message): ?string => $this->app->make(AppointmentReminders::class)->guard($message),
        ));
        $this->app->resolving(Outbox::class, fn (Outbox $outbox) => $outbox->guard(
            PreventiveReminders::TEMPLATE,
            fn (OutboundMessage $message): ?string => $this->app->make(PreventiveReminders::class)->guard($message),
        ));
        $this->app->resolving(Outbox::class, fn (Outbox $outbox) => $outbox->guard(
            FollowUpMessages::TEMPLATE,
            fn (OutboundMessage $message): ?string => $this->app->make(FollowUpMessages::class)->guard($message),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Columnas que usan catálogos: un elemento referenciado no se puede eliminar (§29).
        $references = $this->app->make(CatalogReferences::class);
        $references->register('document_type', 'staff', 'document_type');
        $references->register('specialty', 'staff_specialties', 'specialty_code');

        // Tablas de apoyo que solo existen en las pruebas (piezas del Core sin módulo de negocio).
        if ($this->app->environment('testing')) {
            $this->loadMigrationsFrom(base_path('tests/Support/migrations'));
        }

        $this->registerBlueprintMacros();
        $this->limitRememberDuration();
        $this->registerPlatformGate();
        $this->registerAuthorizationAudit();
        $this->registerRateLimiters();
        Event::listen(Login::class, [ResetSessionLockOnLogin::class, 'handle']);
        Event::listen(PatientDeceased::class, [CancelAppointmentsOfDeceasedPatient::class, 'handle']);
        Event::listen(StaffAbsenceRegistered::class, [FlagAppointmentsOfAbsentStaff::class, 'handle']);
        Event::listen(ResourceBlocked::class, [FlagAppointmentsOfBlockedResource::class, 'handle']);

        if ($this->app->runningInConsole()) {
            $this->commands([OnboardOrganizationCommand::class, VerifyAuditChainCommand::class, PruneSessionsCommand::class, ImportUbigeoCommand::class, CheckCredentialsCommand::class, RunRemindersCommand::class, RunPreventiveRemindersCommand::class]);
        }
    }

    /**
     * Cambios de roles y permisos (eventos de Spatie) a la bitácora y a los eventos de seguridad.
     */
    private function registerAuthorizationAudit(): void
    {
        foreach ([RoleAttachedEvent::class, RoleDetachedEvent::class, PermissionAttachedEvent::class, PermissionDetachedEvent::class] as $event) {
            Event::listen($event, [RecordAuthorizationChange::class, 'handle']);
        }
    }

    /**
     * Los permisos "platform.*" son solo del personal de la plataforma (users.is_platform_admin), nunca de un rol de clínica.
     * El resto de permisos no se decide aquí: el super_admin no tiene acceso clínico (§34).
     */
    private function registerPlatformGate(): void
    {
        Gate::before(function ($user, string $ability): ?bool {
            if (str_starts_with($ability, 'platform.')) {
                return (bool) ($user->is_platform_admin ?? false);
            }

            // Acceso de emergencia (R6): con un permiso vigente, solo lectura; nada que modifique.
            if (($user->is_platform_admin ?? false) && str_ends_with($ability, '.view') && $user instanceof User
                && app(SupportAccess::class)->activeFor($user) !== null) {
                return true;
            }

            return null;
        });
    }

    /**
     * "Mantener sesión iniciada" dura lo que indique auth.remember_minutes (14 días por defecto),
     * no los 400 días que trae Laravel.
     */
    private function limitRememberDuration(): void
    {
        $this->app->afterResolving('auth', function (AuthManager $auth): void {
            $guard = $auth->guard('web');

            if ($guard instanceof SessionGuard) {
                $guard->setRememberDuration((int) config('auth.remember_minutes'));
            }
        });
    }

    /**
     * Convención del proyecto (ADR-0005): fechas en UTC con DATETIME(6), nunca TIMESTAMP
     * (TIMESTAMP deja de funcionar en 2038 y aplica conversiones de zona horaria implícitas).
     */
    private function registerBlueprintMacros(): void
    {
        Blueprint::macro('timestampsUtc', function (): void {
            /** @var Blueprint $this */
            $this->dateTime('created_at', 6)->nullable();
            $this->dateTime('updated_at', 6)->nullable();
        });

        // Bloqueo optimista (R2): ver App\Core\Concurrency\HasLockVersion.
        Blueprint::macro('lockVersion', function (): void {
            /** @var Blueprint $this */
            $this->unsignedInteger('lock_version')->default(0);
        });
    }

    /**
     * Límites de las rutas de autenticación. Cada uno es independiente: con `throttle:N,1` Laravel comparte un solo
     * contador por IP entre todas las rutas que lo usan, y iniciar sesión varias veces bloquearía la recuperación.
     */
    private function registerRateLimiters(): void
    {
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->ip()));
        RateLimiter::for('mfa-challenge', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));
        RateLimiter::for('password-reset', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));

        // Por IP y, además, por correo: así no se puede llenar de correos la bandeja de una persona desde varias IP.
        // El límite por correo no depende de que la cuenta exista, así que tampoco revela qué correos hay.
        RateLimiter::for('password-forgot', fn (Request $request): array => [
            Limit::perMinute(5)->by((string) $request->ip()),
            Limit::perHour(10)->by('email:'.sha1(mb_strtolower(trim((string) $request->input('email'))))),
        ]);

        // Gestión de MFA (ya autenticado): por usuario.
        RateLimiter::for('mfa-manage', fn (Request $request): Limit => Limit::perMinute(5)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('mfa-confirm', fn (Request $request): Limit => Limit::perMinute(10)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Sesiones y PIN (ya autenticado): por usuario.
        RateLimiter::for('session-manage', fn (Request $request): Limit => Limit::perMinute(10)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('session-unlock', fn (Request $request): Limit => Limit::perMinute(10)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('pin-manage', fn (Request $request): Limit => Limit::perMinute(5)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
