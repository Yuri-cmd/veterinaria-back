<?php

namespace App\Modules\Organization\Http\Commands;

use App\Core\Rules\ValidRuc;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;

/**
 * Alta de una clínica desde la terminal (soporte SaaS). La contraseña del administrador no se pasa por
 * argumento para que no quede en el historial del shell: se pide de forma interactiva o por --password-env.
 */
final class OnboardOrganizationCommand extends Command
{
    protected $signature = 'vms:onboard
        {--legal-name= : Razón social}
        {--trade-name= : Nombre comercial}
        {--ruc= : RUC (11 dígitos)}
        {--branch-name=Sede principal : Nombre de la primera sede}
        {--branch-code=PRINCIPAL : Código de la primera sede}
        {--admin-name= : Nombre del administrador}
        {--admin-email= : Correo del administrador}
        {--password-env= : Nombre de la variable de entorno que contiene la contraseña}';

    protected $description = 'Crea una organización con su primera sede, su administrador y los roles base';

    public function handle(OnboardOrganization $onboard): int
    {
        $envName = $this->option('password-env');
        $secret = is_string($envName) && $envName !== '' ? getenv($envName) : null;
        $secret = $secret ?: password('Contraseña del administrador (mínimo 12 caracteres)');

        $data = [
            'legal_name' => (string) $this->option('legal-name'),
            'trade_name' => $this->option('trade-name') ?: null,
            'ruc' => (string) $this->option('ruc'),
            'branch_name' => (string) $this->option('branch-name'),
            'branch_code' => (string) $this->option('branch-code'),
            'admin_name' => (string) $this->option('admin-name'),
            'admin_email' => (string) $this->option('admin-email'),
            'admin_password' => (string) $secret,
        ];

        $validator = Validator::make($data, [
            'legal_name' => ['required', 'string', 'max:200'],
            'ruc' => ['required', new ValidRuc, 'unique:organizations,ruc'],
            'branch_name' => ['required', 'string', 'max:150'],
            'branch_code' => ['required', 'string', 'max:20'],
            'admin_name' => ['required', 'string', 'max:150'],
            'admin_email' => ['required', 'email:rfc', 'unique:users,email'],
            'admin_password' => ['required', 'string', 'min:12'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $result = $onboard->handle($data);

        $this->info("Organización creada: {$result['organization']->legal_name} ({$result['organization']->id})");
        $this->info("Sede: {$result['branch']->name} · Administrador: {$result['admin']->email}");

        return self::SUCCESS;
    }
}
