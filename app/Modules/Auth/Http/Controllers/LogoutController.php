<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Core\Audit\SecurityEventLogger;
use App\Modules\Auth\Application\Sessions\SessionRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

final class LogoutController
{
    /**
     * Cierra la sesión y la invalida en el servidor.
     */
    public function __invoke(Request $request, SecurityEventLogger $security, SessionRegistry $registry): Response
    {
        $user = $request->user();
        $security->record('logout', userId: $user?->id, organizationId: $user?->organization_id);

        $registry->forgetCurrent($request);
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
