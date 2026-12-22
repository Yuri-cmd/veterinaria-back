<?php

namespace App\Core\Features;

use App\Core\Http\ApiProblem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `feature:laboratory` en las rutas de un módulo contratable (C18). Bloquea en la API aunque el frontend no muestre
 * el módulo. Si se contrató y luego se desactivó, permite leer (GET) pero no modificar. Va después de `tenant`.
 */
final class RequireFeature
{
    public function __construct(private readonly Features $features) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $status = $this->features->status($feature);
        $label = FeatureCatalog::FEATURES[$feature] ?? $feature;

        if ($status === Features::NONE) {
            throw new ApiProblem(403, "El módulo {$label} no está incluido en el plan de tu clínica.", 'feature_not_contracted', 'Módulo no contratado', ['feature' => $feature]);
        }
        if ($status === Features::READ_ONLY && ! $request->isMethodSafe()) {
            throw new ApiProblem(403, "El módulo {$label} está desactivado: puedes consultar sus datos, pero no registrar ni modificar.", 'feature_read_only', 'Módulo en solo lectura', ['feature' => $feature]);
        }

        return $next($request);
    }
}
