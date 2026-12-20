<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Core\Audit\SecurityEventLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

final class LogoutController
{
    /**
     * Cierra la sesión y la invalida en el servidor.
     */
    public function __invoke(Request $request, SecurityEventLogger $security): Response
    {
        $user = $request->user();
        $security->record('logout', userId: $user?->id, organizationId: $user?->organization_id);

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
