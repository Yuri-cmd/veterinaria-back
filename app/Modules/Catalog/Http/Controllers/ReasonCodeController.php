<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Core\Reasons\ReasonCategory;
use App\Core\Reasons\ReasonCode;
use App\Core\Reasons\ReasonCodes;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Motivos que ofrecen los formularios que los exigen (cancelar, inasistencia…): los del sistema más los de la clínica. */
class ReasonCodeController extends Controller
{
    public function index(Request $request, ReasonCodes $reasons): JsonResponse
    {
        $category = (string) $request->validate([
            'category' => ['required', Rule::in([ReasonCategory::APPOINTMENT_CANCELLATION, ReasonCategory::APPOINTMENT_NO_SHOW, ReasonCategory::ADMISSION_CANCELLATION])],
        ])['category'];

        return response()->json(['data' => $reasons->available($category)->map(fn (ReasonCode $reason): array => [
            'code' => $reason->code, 'label' => $reason->label, 'requires_note' => $reason->requires_note,
        ])->values()->all()]);
    }
}
