<?php

namespace App\Modules\Patients\Http\Controllers;

use App\Modules\Patients\Application\Actions\SaveGuardian;
use App\Modules\Patients\Http\Requests\GuardianRequest;
use App\Modules\Patients\Http\Resources\PatientResource;
use Illuminate\Http\JsonResponse;

class PatientGuardianController
{
    public function store(GuardianRequest $request, string $patient, SaveGuardian $save): JsonResponse
    {
        $link = $save->add(PatientController::find($patient), $request->validated());

        return response()->json(['data' => PatientResource::ownerShape($link)], 201);
    }

    public function update(GuardianRequest $request, string $patient, string $client, SaveGuardian $save): JsonResponse
    {
        return response()->json(['data' => PatientResource::ownerShape($save->update(PatientController::find($patient), $client, $request->validated()))]);
    }

    public function end(string $patient, string $client, SaveGuardian $save): JsonResponse
    {
        return response()->json(['data' => PatientResource::ownerShape($save->end(PatientController::find($patient), $client))]);
    }
}
