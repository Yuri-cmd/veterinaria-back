<?php

namespace App\Modules\Scheduling\Http\Controllers;

use App\Core\Http\ApiProblem;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Organization\Models\Resource;
use App\Modules\Scheduling\Application\Availability;
use App\Modules\Scheduling\Models\AppointmentService;
use App\Modules\Staff\Models\Staff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Lo que la agenda necesita para ofrecer horas: horas libres, profesionales y recursos de la sede activa. */
class AvailabilityController extends Controller
{
    public function slots(Request $request, Availability $availability, TenantContext $tenant): JsonResponse
    {
        $request->validate([
            'date' => ['required', 'date_format:Y-m-d'], 'service_id' => ['required', 'string', 'size:26'],
            'staff_id' => ['nullable', 'string', 'size:26'], 'resource_id' => ['nullable', 'string', 'size:26'],
        ]);
        $branchId = $tenant->branchId() ?? throw new ApiProblem(422, 'Elige la sede activa antes de consultar horarios.', 'branch_required');
        $service = AppointmentService::query()->whereKey((string) $request->query('service_id'))->firstOrFail();

        return response()->json(['data' => $availability->day($branchId, (string) $request->query('date'), $service, $request->filled('staff_id') ? (string) $request->query('staff_id') : null, $request->filled('resource_id') ? (string) $request->query('resource_id') : null)]);
    }

    /** Personal activo que puede atender (nombre y cargo; el resto de la ficha requiere permisos de personal). */
    public function professionals(): JsonResponse
    {
        $items = Staff::query()->where('status', Staff::STATUS_ACTIVE)->orderBy('full_name')->get(['id', 'full_name', 'job_title']);

        return response()->json(['data' => $items->map(fn (Staff $staff): array => ['id' => $staff->id, 'name' => $staff->full_name, 'job_title' => $staff->job_title])->all()]);
    }

    /** Recursos activos de la sede activa. */
    public function resources(TenantContext $tenant): JsonResponse
    {
        $branchId = $tenant->branchId() ?? throw new ApiProblem(422, 'Elige la sede activa.', 'branch_required');
        $items = Resource::query()->where('branch_id', $branchId)->where('is_active', true)->orderBy('name')->get();

        return response()->json(['data' => $items->map(fn (Resource $resource): array => ['id' => $resource->id, 'name' => $resource->name, 'type' => $resource->type->value, 'type_label' => $resource->type->label()])->all()]);
    }
}
