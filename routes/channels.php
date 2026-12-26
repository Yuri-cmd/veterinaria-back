<?php

use App\Modules\Admission\Application\AdmissionQueueChannel;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('admission.queue.{organizationId}.{branchId}', function ($user, string $organizationId, string $branchId) {
    return app(AdmissionQueueChannel::class)->authorize($user, $organizationId, $branchId);
});
