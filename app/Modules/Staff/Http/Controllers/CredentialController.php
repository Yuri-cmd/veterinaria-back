<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Staff\Application\Actions\ManageCredentials;
use App\Modules\Staff\Http\Requests\StoreCredentialRequest;
use App\Modules\Staff\Http\Requests\VerifyCredentialRequest;
use App\Modules\Staff\Http\Resources\CredentialResource;
use Illuminate\Http\JsonResponse;

class CredentialController extends Controller
{
    public function store(StoreCredentialRequest $request, string $staff, ManageCredentials $credentials): JsonResponse
    {
        $staff = StaffController::find($staff);
        $expires = $request->input('expires_at');
        $credential = $credentials->add($staff, $request->string('number')->trim()->toString(), is_string($expires) ? $expires : null);

        return (new CredentialResource($credential->refresh()))->response()->setStatusCode(201);
    }

    public function verify(VerifyCredentialRequest $request, string $staff, string $credential, ManageCredentials $credentials): CredentialResource
    {
        $credential = StaffController::find($staff)->credentials()->whereKey($credential)->firstOrFail();
        /** @var User $verifier */
        $verifier = $request->user();
        $note = $request->input('note');

        return new CredentialResource($credentials->verify($credential, $verifier->id, $request->input('decision') === 'verified', is_string($note) ? $note : null));
    }
}
