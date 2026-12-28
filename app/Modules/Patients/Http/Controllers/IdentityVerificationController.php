<?php

namespace App\Modules\Patients\Http\Controllers;

use App\Modules\Patients\Application\Actions\RecordIdentityVerification;
use App\Modules\Patients\Domain\GuardianScope;
use App\Modules\Patients\Http\Requests\IdentityVerificationRequest;
use App\Modules\Patients\Models\IdentityVerification;
use Illuminate\Http\JsonResponse;

class IdentityVerificationController
{
    public function index(string $patient): JsonResponse
    {
        $items = IdentityVerification::query()->where('patient_id', PatientController::find($patient)->id)->with(['client:id,full_name', 'verifier:id,name'])
            ->latest('created_at')->latest('id')->limit(30)->get();

        return response()->json(['data' => $items->map(fn (IdentityVerification $item): array => self::shape($item))->all()]);
    }

    public function store(IdentityVerificationRequest $request, string $patient, RecordIdentityVerification $record): JsonResponse
    {
        return response()->json(['data' => self::shape($record->handle(PatientController::find($patient), $request->validated()))], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private static function shape(IdentityVerification $item): array
    {
        return [
            'id' => $item->id,
            'person' => $item->client_id === null ? null : ['client_id' => $item->client_id, 'name' => $item->client?->full_name],
            'scope' => $item->scope,
            'scope_label' => GuardianScope::from($item->scope)->label(),
            'channel' => $item->channel,
            'method' => $item->method,
            'outcome' => $item->outcome,
            'authorized' => $item->outcome === IdentityVerification::OUTCOME_VERIFIED,
            'reason' => $item->reason,
            // Solo los últimos 3 dígitos: sirve para reconocer la llamada sin exponer el número completo.
            'caller_phone' => $item->caller_phone === null ? null : '***'.substr($item->caller_phone, -3),
            'phone_matches' => $item->phone_matches,
            'note' => $item->note,
            'verified_by' => $item->verifier === null ? null : ['id' => $item->verifier->id, 'name' => $item->verifier->name],
            'created_at' => $item->created_at->toIso8601ZuluString('microsecond'),
        ];
    }
}
