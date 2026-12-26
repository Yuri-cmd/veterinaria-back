<?php

namespace App\Modules\Scheduling\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Scheduling\Application\Actions\SaveAppointmentService;
use App\Modules\Scheduling\Http\Requests\SaveServiceRequest;
use App\Modules\Scheduling\Models\AppointmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Servicios agendables de la clínica. Todos los que agendan los ven; solo quien administra los cambia. */
class AppointmentServiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $all = $request->boolean('all') && Auth::user()?->can('scheduling.service.manage') === true;
        $items = AppointmentService::query()->when(! $all, fn ($query) => $query->where('is_active', true))->orderBy('name')->get();

        return response()->json(['data' => $items->map(fn (AppointmentService $service): array => self::shape($service))->all()]);
    }

    public function store(SaveServiceRequest $request, SaveAppointmentService $save): JsonResponse
    {
        $this->assertUniqueName((string) $request->input('name'));

        return response()->json(['data' => self::shape($save->add($request->validated()))], 201);
    }

    public function update(SaveServiceRequest $request, string $service, SaveAppointmentService $save): JsonResponse
    {
        $model = AppointmentService::query()->whereKey($service)->firstOrFail();
        $this->assertUniqueName((string) $request->input('name'), $model->id);

        return response()->json(['data' => self::shape($save->update($model, $request->safe()->except('lock_version'), $request->integer('lock_version')))]);
    }

    private function assertUniqueName(string $name, ?string $exceptId = null): void
    {
        $exists = AppointmentService::query()->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])->when($exceptId !== null, fn ($query) => $query->where('id', '!=', $exceptId))->exists();
        if ($exists) {
            throw ValidationException::withMessages(['name' => ['Ya existe un servicio con ese nombre.']]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function shape(AppointmentService $service): array
    {
        return [
            'id' => $service->id,
            'name' => $service->name,
            'duration_minutes' => $service->duration_minutes,
            'buffer_minutes' => $service->buffer_minutes,
            'resource_type' => $service->resource_type?->value,
            'resource_type_label' => $service->resource_type?->label(),
            'is_active' => $service->is_active,
            'lock_version' => $service->lock_version,
        ];
    }
}
