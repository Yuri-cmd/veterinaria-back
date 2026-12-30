<?php

namespace App\Modules\Preventive\Application;

use App\Core\Http\ApiProblem;
use App\Core\Tenancy\TenantContext;
use App\Modules\Patients\Models\Patient;
use App\Modules\Preventive\Models\PreventiveApplication;
use App\Modules\Preventive\Models\PreventiveProduct;
use App\Modules\Preventive\Models\PreventiveProtocol;
use App\Modules\Preventive\Models\PreventiveReaction;
use App\Modules\Preventive\Models\PreventiveSchedule;
use App\Modules\Scheduling\Application\ClinicTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Aplicaciones y refuerzos. Nunca hay dos refuerzos pendientes del mismo producto para un paciente. */
final class PreventiveFlow
{
    public function __construct(private readonly ClinicTime $clock, private readonly TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>  $data  validado por ApplicationRequest
     */
    public function apply(array $data, string $userId): PreventiveApplication
    {
        return DB::transaction(function () use ($data, $userId): PreventiveApplication {
            $patient = $this->lockAlive((string) $data['patient_id']);
            $product = PreventiveProduct::query()->findOrFail($data['product_id']);
            $appliedOn = CarbonImmutable::parse((string) $data['applied_on']);
            $external = (bool) ($data['is_external'] ?? false);
            if (! $product->is_active && ! $external) {
                throw new ApiProblem(422, 'El producto está desactivado.', 'product_inactive');
            }
            if ($product->species !== [] && ! in_array($patient->species, $product->species, true)) {
                throw new ApiProblem(422, 'El producto no está indicado para esta especie.', 'wrong_species');
            }
            $protocol = null;
            if (isset($data['protocol_id'])) {
                $protocol = PreventiveProtocol::query()->where('product_id', $product->id)->where('species', $patient->species)->findOrFail($data['protocol_id']);
            }
            $expires = isset($data['expires_on']) ? CarbonImmutable::parse((string) $data['expires_on']) : null;
            if (! $external && $expires !== null && $expires->lessThan($appliedOn)) {
                throw new ApiProblem(422, 'El lote estaba vencido en la fecha de aplicación.', 'lot_expired');
            }

            $previous = PreventiveApplication::query()->where('patient_id', $patient->id)->where('product_id', $product->id)->whereNull('voided_at')->get();
            if ($previous->contains(fn (PreventiveApplication $row): bool => $row->applied_on->isSameDay($appliedOn))) {
                throw new ApiProblem(409, 'Ya hay una aplicación de este producto registrada en esa fecha.', 'already_applied');
            }
            if (! $external && ! ($data['acknowledge_reaction'] ?? false) && $this->hasReaction($patient->id, $product->id)) {
                throw new ApiProblem(409, 'Este paciente ya tuvo una reacción a este producto. Confirma que lo revisaste.', 'previous_reaction');
            }

            $application = PreventiveApplication::query()->create([
                'branch_id' => $this->branchId(), 'patient_id' => $patient->id, 'product_id' => $product->id, 'protocol_id' => $protocol?->id,
                'product_name' => $product->name, 'kind' => $product->kind, 'applied_on' => $appliedOn->toDateString(),
                'dose_number' => $data['dose_number'] ?? $previous->count() + 1, 'dose' => $data['dose'] ?? null,
                'route' => $data['route'] ?? $product->route, 'site' => $data['site'] ?? null, 'lot' => $data['lot'] ?? null,
                'expires_on' => $expires?->toDateString(), 'weight_kg' => $data['weight_kg'] ?? null, 'is_external' => $external,
                'applied_by' => $external ? null : $userId, 'notes' => $data['notes'] ?? null,
            ]);

            // Un antecedente anterior a lo ya registrado completa el carné, pero no mueve el calendario.
            if ($previous->contains(fn (PreventiveApplication $row): bool => $row->applied_on->greaterThan($appliedOn))) {
                return $application;
            }
            $this->pending($patient->id, $product->id)->update(['status' => 'done', 'closed_by_application_id' => $application->id, 'updated_by' => $userId]);
            $due = isset($data['next_due_on']) ? (string) $data['next_due_on'] : $this->suggest($protocol, $application)?->toDateString();
            if ($due !== null) {
                PreventiveSchedule::query()->create([
                    'branch_id' => $application->branch_id, 'patient_id' => $patient->id, 'product_id' => $product->id,
                    'due_on' => $due, 'source_application_id' => $application->id, 'updated_by' => $userId,
                ]);
            }

            return $application;
        });
    }

    /** Anula una aplicación anotada por error y deja el calendario como estaba antes. */
    public function void(PreventiveApplication $application, string $reason, string $userId): void
    {
        DB::transaction(function () use ($application, $reason, $userId): void {
            Patient::query()->whereKey($application->patient_id)->lockForUpdate()->first();
            $row = PreventiveApplication::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            if ($row->voided_at !== null) {
                throw new ApiProblem(409, 'La aplicación ya estaba anulada.', 'already_void');
            }
            $row->update(['voided_at' => CarbonImmutable::now('UTC'), 'voided_by' => $userId, 'void_reason' => $reason]);
            PreventiveSchedule::query()->where('source_application_id', $row->id)->where('status', 'pending')
                ->update(['status' => 'cancelled', 'reason' => 'Se anuló la aplicación que lo generó.', 'updated_by' => $userId]);
            $closed = PreventiveSchedule::query()->where('closed_by_application_id', $row->id)->where('status', 'done')->latest('due_on')->first();
            if ($closed !== null && ! $this->pending($row->patient_id, $row->product_id)->exists()) {
                $closed->update(['status' => 'pending', 'closed_by_application_id' => null, 'updated_by' => $userId]);
            }
        });
    }

    /** Confirma la fecha sugerida o la reprograma (con motivo). */
    public function confirm(PreventiveSchedule $schedule, string $dueOn, ?string $reason, string $userId): PreventiveSchedule
    {
        return DB::transaction(function () use ($schedule, $dueOn, $reason, $userId): PreventiveSchedule {
            $this->lockAlive($schedule->patient_id);
            $row = $this->lockPending($schedule);
            $moved = $row->due_on->toDateString() !== $dueOn;
            if ($moved && ($reason === null || trim($reason) === '')) {
                throw new ApiProblem(422, 'Indica por qué se cambia la fecha.', 'reason_required');
            }
            $row->update(['due_on' => $dueOn, 'confirmed_at' => CarbonImmutable::now('UTC'), 'reason' => $moved ? trim((string) $reason) : $row->reason, 'updated_by' => $userId]);

            return $row;
        });
    }

    public function cancel(PreventiveSchedule $schedule, string $reason, string $userId): void
    {
        DB::transaction(function () use ($schedule, $reason, $userId): void {
            $this->lockPending($schedule)->update(['status' => 'cancelled', 'reason' => $reason, 'updated_by' => $userId]);
        });
    }

    private function suggest(?PreventiveProtocol $protocol, PreventiveApplication $application): ?CarbonImmutable
    {
        if ($protocol === null) {
            return null;
        }
        $days = $application->dose_number < $protocol->series_doses ? $protocol->dose_interval_days : $protocol->booster_interval_days;

        return $days === null ? null : $application->applied_on->addDays($days);
    }

    private function hasReaction(string $patientId, string $productId): bool
    {
        return PreventiveReaction::query()->where('patient_id', $patientId)
            ->whereHas('application', fn ($query) => $query->where('product_id', $productId)->whereNull('voided_at'))->exists();
    }

    /**
     * @return Builder<PreventiveSchedule>
     */
    private function pending(string $patientId, string $productId)
    {
        return PreventiveSchedule::query()->where('patient_id', $patientId)->where('product_id', $productId)->where('status', 'pending');
    }

    private function lockPending(PreventiveSchedule $schedule): PreventiveSchedule
    {
        $row = PreventiveSchedule::query()->whereKey($schedule->id)->lockForUpdate()->firstOrFail();
        if ($row->status !== 'pending') {
            throw new ApiProblem(409, 'Ese refuerzo ya no está pendiente.', 'schedule_closed');
        }

        return $row;
    }

    private function lockAlive(string $patientId): Patient
    {
        $patient = Patient::query()->whereKey($patientId)->lockForUpdate()->firstOrFail();
        if ($patient->isDeceased()) {
            throw new ApiProblem(409, 'El paciente figura como fallecido.', 'patient_deceased');
        }

        return $patient;
    }

    private function branchId(): string
    {
        return $this->tenant->branchId() ?? throw new ApiProblem(422, 'Elige una sede para registrar la aplicación.', 'branch_required');
    }

    public function today(): CarbonImmutable
    {
        return $this->clock->today();
    }
}
