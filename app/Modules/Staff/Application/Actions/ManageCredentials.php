<?php

namespace App\Modules\Staff\Application\Actions;

use App\Core\Http\ApiProblem;
use App\Modules\Staff\Models\Credential;
use App\Modules\Staff\Models\Staff;

/** Registro y verificación de credenciales profesionales. Quien verifica no puede ser el titular. */
final class ManageCredentials
{
    public function add(Staff $staff, string $number, ?string $expiresAt): Credential
    {
        return $staff->credentials()->create([
            'type' => Credential::TYPE_CMVP,
            'number' => $number,
            'expires_at' => $expiresAt,
        ]);
    }

    public function verify(Credential $credential, string $verifierId, bool $approved, ?string $note): Credential
    {
        if ($credential->staff->user_id === $verifierId) {
            throw new ApiProblem(403, 'No puedes verificar tu propia credencial.', 'self_verification', 'Acción no permitida');
        }

        $credential->status = $approved ? Credential::STATUS_VERIFIED : Credential::STATUS_REJECTED;
        $credential->verified_at = now()->toImmutable();
        $credential->verified_by = $verifierId;
        $credential->verification_note = $note;
        $credential->auditNextChangeAs($approved ? 'credential.verified' : 'credential.rejected', $note);
        $credential->save();

        return $credential;
    }
}
