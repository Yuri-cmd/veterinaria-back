# VMS – Backend (Laravel)

API del Sistema Integral de Gestión Veterinaria. Monolito modular en `app/Modules/*`, API versionada en `/api/v1`, errores en formato RFC 9457.

## Requisitos
- PHP 8.5 con `pdo_mysql`, `intl`, `gd` y `sodium` (en Laragon: `C:\laragon\bin\php\php-8.5.x...`).
- Composer 2, MySQL 8.0 y Redis (ambos incluidos en Laragon).
- Mailpit (incluido en Laragon) para ver los correos en local.

> En Windows el `php` del PATH puede ser otra versión. Usa la ruta completa del PHP 8.5 o ponlo primero en el PATH.

## Levantar en local
```bash
composer install --ignore-platform-req=ext-pcntl --ignore-platform-req=ext-posix
cp .env.example .env
php artisan key:generate
```
Crea las bases `vms` y `vms_test` en MySQL (utf8mb4, collation `utf8mb4_0900_ai_ci`) y luego:
```bash
php artisan migrate --seed   # --seed crea el usuario de desarrollo (solo en APP_ENV=local)
php artisan serve        # http://127.0.0.1:8000
```
Los flags `--ignore-platform-req` solo hacen falta en Windows: Horizon necesita `pcntl` y `posix`, que existen solo en Linux. En local las colas se procesan con `php artisan queue:work`; Horizon corre en el servidor.

Servicios locales: Redis en `127.0.0.1:6379` (cliente Predis) y Mailpit con SMTP en `1025` y panel en http://127.0.0.1:8025.

## Acceso en local
Usuario de desarrollo (solo se crea con APP_ENV=local): `dev@vms.test` / `secreto-123`.
La autenticación es por cookie (Sanctum SPA): primero `GET /sanctum/csrf-cookie` y luego `POST /api/v1/auth/login`. Tras 5 intentos fallidos el acceso se bloquea de forma progresiva (1 min, 5 min, 15 min, 1 h).

### Recuperación de contraseña y MFA
- Los correos de desarrollo llegan a Mailpit (http://127.0.0.1:8025). El enlace apunta a `FRONTEND_URL` (por defecto `http://127.0.0.1:5173`) en `/restablecer-contrasena`.
- `APP_LOCALE=es` deja los correos y los errores de validación en español.
- MFA con TOTP (`pragmarx/google2fa`). `AUTH_MFA_ENFORCED=false` por defecto; con `true`, los roles de `auth.mfa_required_roles` (administrador de clínica y director médico) solo pueden usar `/auth/*` hasta activar MFA. No la actives hasta tener la pantalla de alta en el frontend.
- Sesiones y bloqueo (R13): `AUTH_IDLE_LOCK_MINUTES` (15 por defecto; cada organización lo ajusta con `PUT /api/v1/organization/security`, 0 = nunca). Con la sesión bloqueada la API responde 423 `session_locked` salvo `auth/me`, `unlock`, `logout` y las rutas de acceso. `GET /api/v1/auth/me` no cuenta como actividad. El comando `vms:sessions:prune` (diario, 03:00) limpia el registro de sesiones vencidas.
- Cada ruta sensible tiene su propio límite de peticiones (`login`, `mfa-challenge`, `password-forgot`, `password-reset`, `mfa-manage`, `mfa-confirm`), definidos en `AppServiceProvider`.

## Datos de ejemplo de la bandeja
En `local`, `php artisan db:seed` crea con `DemoInboxSeeder` 4 tareas y 3 alertas marcadas "(ejemplo)" en la clínica demo. Es idempotente.

## Ubigeo completo
Las migraciones cargan los 25 departamentos. Para provincias y distritos, descarga el CSV oficial del INEI (columnas `ubigeo, departamento, provincia, distrito`) y ejecuta `php artisan vms:ubigeo:import ruta/al/archivo.csv`. Se puede repetir sin duplicar.

## Comprobar que funciona
- Salud del sistema: http://127.0.0.1:8000/api/v1/health (200 si base de datos, caché y almacenamiento responden; 503 si alguno falla).
- Documentación de la API (solo fuera de producción): http://127.0.0.1:8000/docs/api

## Calidad
```bash
vendor/bin/pint                      # formato
vendor/bin/phpstan analyse           # análisis estático (Larastan, nivel 6)
php artisan test                     # Pest (usa la base vms_test)
php artisan scramble:export --path=storage/api/openapi.json   # contrato OpenAPI para el frontend
```

## Arquitectura y convenciones
Ver `docs/09-arquitectura-backend.md` y `docs/05-convenciones.md` en el repositorio de documentación del proyecto.