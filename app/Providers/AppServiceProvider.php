<?php

namespace App\Providers;

use App\Core\Audit\Console\VerifyAuditChainCommand;
use App\Core\Tenancy\TenantContext;
use App\Modules\Auth\Infrastructure\Listeners\RecordAuthorizationChange;
use App\Modules\Organization\Http\Commands\OnboardOrganizationCommand;
use Illuminate\Auth\AuthManager;
use Illuminate\Auth\SessionGuard;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->registerBlueprintMacros();
        $this->limitRememberDuration();
        $this->registerPlatformGate();
        $this->registerAuthorizationAudit();

        if ($this->app->runningInConsole()) {
            $this->commands([OnboardOrganizationCommand::class, VerifyAuditChainCommand::class]);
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
    }
}
