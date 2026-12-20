<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Modules\Auth\Http\Resources\AuthUserResource;
use Illuminate\Http\Request;

final class MeController
{
    /**
     * Usuario con sesión activa. Responde 401 si no hay sesión.
     */
    public function __invoke(Request $request): AuthUserResource
    {
        return new AuthUserResource($request->user());
    }
}
