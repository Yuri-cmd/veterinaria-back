<?php

namespace App\Modules\Inbox\Http\Controllers;

use App\Core\Tasks\Alerts;
use App\Core\Tasks\Inbox;
use App\Modules\Inbox\Http\Controllers\Concerns\ResolvesInboxUser;
use App\Modules\Inbox\Http\Resources\AlertResource;
use Illuminate\Http\Request;

final class InboxAlertController
{
    use ResolvesInboxUser;

    public function __construct(
        private readonly Inbox $inbox,
        private readonly Alerts $alerts,
    ) {}

    /** Acuse de recibo de una alerta propia o de uno de sus roles. Confirmarla dos veces no cambia nada. */
    public function acknowledge(Request $request, string $alert): AlertResource
    {
        $model = $this->inbox->alerts($this->user($request))->whereKey($alert)->firstOrFail();
        $this->alerts->acknowledge($model, $this->user($request)->id);

        return new AlertResource($model->refresh());
    }
}
