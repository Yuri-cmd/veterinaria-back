<?php

namespace App\Modules\Imports\Http\Controllers;

use App\Modules\Imports\Application\RevertImport;
use App\Modules\Imports\Application\RunImport;
use App\Modules\Imports\Domain\ImportType;
use App\Modules\Imports\Http\Requests\ImportFileRequest;
use App\Modules\Imports\Models\ImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

final class ImportController
{
    public function types(): JsonResponse
    {
        return response()->json(['data' => array_map(fn (ImportType $type): array => [
            'type' => $type->value,
            'label' => $type->label(),
            'needs_branch' => $type->needsBranch(),
            'columns' => $type->columns(),
        ], ImportType::cases())]);
    }

    public function index(): JsonResponse
    {
        $batches = ImportBatch::query()->with('creator')->latest('created_at')->latest('id')->limit(50)->get();

        return response()->json(['data' => $batches->map(fn (ImportBatch $batch): array => $this->shape($batch))->all()]);
    }

    public function preview(ImportFileRequest $request, RunImport $import): JsonResponse
    {
        $report = $import->preview($request->enum('type', ImportType::class), $request->file('file')->getRealPath(), (string) Auth::id());

        return response()->json(['data' => $report]);
    }

    public function store(ImportFileRequest $request, RunImport $import): JsonResponse
    {
        $file = $request->file('file');
        $result = $import->commit($request->enum('type', ImportType::class), $file->getRealPath(), $file->getClientOriginalName(), (string) Auth::id());

        return response()->json(['data' => ['batch' => $this->shape($result['batch']->load('creator')), 'report' => $result['report']]], 201);
    }

    public function revert(string $batch, RevertImport $revert): JsonResponse
    {
        return response()->json(['data' => $revert(ImportBatch::query()->findOrFail($batch))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(ImportBatch $batch): array
    {
        return [
            'id' => $batch->id,
            'type' => $batch->type->value,
            'type_label' => $batch->type->label(),
            'file_name' => $batch->file_name,
            'status' => $batch->status,
            'imported' => $batch->imported_count,
            'skipped' => $batch->skipped_count,
            'errors' => $batch->error_count,
            'created_by' => $batch->creator?->name,
            'created_at' => $batch->created_at->toIso8601String(),
        ];
    }
}
